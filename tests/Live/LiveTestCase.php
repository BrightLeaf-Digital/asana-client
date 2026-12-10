<?php

namespace BrightleafDigital\Tests\Live;

use BrightleafDigital\AsanaClient;
use BrightleafDigital\Config\AsanaClientConfig;
use BrightleafDigital\Exceptions\ApiException;
use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Base class of the opt-in live suite, which talks to the real Asana API.
 *
 * The connection is the one the examples use: examples/.env is loaded with Dotenv (ASANA_CLIENT_ID,
 * ASANA_CLIENT_SECRET, ASANA_REDIRECT_URI, SALT or PASSWORD) and the OAuth token is read from, and refreshed into,
 * examples/token.json through AsanaClient::OAuth(), exactly as the examples do. Sign in through examples/index.php
 * first. Without those files or a token, every live test is skipped.
 *
 * ASANA_LIVE_EXAMPLES_DIR points the suite at another directory holding .env and token.json.
 *
 * The workspace is ASANA_LIVE_WORKSPACE_GID (environment or examples/.env). If it is unset and the account has a
 * single workspace, that one is used; with several, the suite is skipped rather than guessing.
 *
 * Every object a test creates is named with the "asana-client live test" prefix and deleted in tearDown(), even when
 * the test fails. Nothing that existed before the run is modified or deleted. LiveCoverage records which operations
 * the run exercised and lists the ones the suite deliberately never sends.
 *
 * Run with `composer test:live`. It is not part of `composer test`, `composer check` or CI.
 */
abstract class LiveTestCase extends TestCase
{
    public const NAME_PREFIX = 'asana-client live test';

    private static ?AsanaClient $client = null;
    private static ?string $workspaceGid = null;
    private static ?string $userGid = null;
    private static ?bool $isOrganization = null;
    private static ?string $teamGid = null;
    private static ?string $skipReason = null;

    /**
     * Cleanups registered by the current test, run in reverse order in tearDown().
     * @var list<array{string, callable(): mixed}>
     */
    private array $cleanups = [];

    protected function setUp(): void
    {
        if (self::$client === null && self::$skipReason === null) {
            self::connect();
        }
        if (self::$skipReason !== null) {
            $this->markTestSkipped(self::$skipReason);
        }
    }

    protected function tearDown(): void
    {
        $errors = [];
        foreach (array_reverse($this->cleanups) as [$label, $cleanup]) {
            try {
                $cleanup();
            } catch (ApiException $e) {
                if ($e->getCode() !== 404) {
                    $errors[] = "$label: HTTP {$e->getCode()}";
                }
            } catch (Throwable $e) {
                $errors[] = "$label: " . get_class($e);
            }
        }
        $this->cleanups = [];
        if ($errors !== []) {
            fwrite(STDERR, 'Live test cleanup failed for: ' . implode('; ', $errors) . PHP_EOL);
        }
    }

    protected static function client(): AsanaClient
    {
        return self::$client;
    }

    protected static function workspaceGid(): string
    {
        return self::$workspaceGid;
    }

    /**
     * GID of the signed-in user.
     */
    protected static function userGid(): string
    {
        return self::$userGid;
    }

    /**
     * Whether the workspace is an organization (has teams).
     */
    protected static function isOrganization(): bool
    {
        return (bool) self::$isOrganization;
    }

    /**
     * A team the signed-in user belongs to, or null (always null outside an organization).
     */
    protected static function teamGid(): ?string
    {
        return self::$teamGid;
    }

    /**
     * A unique name for an object this run creates.
     */
    protected static function liveName(string $what): string
    {
        return sprintf('%s %s %s', self::NAME_PREFIX, $what, bin2hex(random_bytes(3)));
    }

    /**
     * Run $cleanup after the test, whatever its outcome.
     */
    protected function cleanup(string $label, callable $cleanup): void
    {
        $this->cleanups[] = [$label, $cleanup];
    }

    /**
     * Create a project for this test, in the workspace or (in an organization) the user's first team.
     *
     * @return array The created project.
     */
    protected function createProject(): array
    {
        $data = ['name' => self::liveName('project'), 'workspace' => self::$workspaceGid];
        if (self::$isOrganization) {
            if (self::$teamGid === null) {
                $this->markTestSkipped('The workspace is an organization and the user belongs to no team.');
            }
            $data['team'] = self::$teamGid;
        }
        $project = self::$client->projects()->createProject($data);
        $this->cleanup(
            'project ' . $project['gid'],
            fn () => self::$client->projects()->deleteProject($project['gid'])
        );
        return $project;
    }

    /**
     * Create a task for this test.
     *
     * @param array $data Extra task fields (projects, parent...).
     * @return array The created task.
     */
    protected function createTask(array $data = []): array
    {
        $task = self::$client->tasks()->createTask(
            $data + ['name' => self::liveName('task'), 'workspace' => self::$workspaceGid]
        );
        $this->cleanup('task ' . $task['gid'], fn () => self::$client->tasks()->deleteTask($task['gid']));
        return $task;
    }

    /**
     * Wait for an asynchronous job (duplication, instantiation...) to finish and return it.
     *
     * @param array $job The job as returned by the request that started it.
     * @return array The finished job, with new_task, new_project, new_project_template... filled in.
     */
    protected function waitForJob(array $job): array
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $job = self::$client->jobs()->getJob($job['gid']);
            if (in_array($job['status'] ?? null, ['succeeded', 'failed'], true)) {
                break;
            }
            sleep(2);
        }
        $this->assertSame('succeeded', $job['status'] ?? null, 'the job did not succeed within a minute');
        return $job;
    }

    /**
     * Skip the test when Asana refuses a feature for this workspace's plan or the token's scopes.
     *
     * @template T
     * @param callable(): T $call
     * @return T
     */
    protected function requireFeature(string $feature, callable $call): mixed
    {
        try {
            return $call();
        } catch (ApiException $e) {
            if (in_array($e->getCode(), [402, 403], true)) {
                $this->markTestSkipped("$feature is not available to this workspace or token (HTTP {$e->getCode()}).");
            }
            throw $e;
        }
    }

    private static function connect(): void
    {
        $examples = getenv('ASANA_LIVE_EXAMPLES_DIR') ?: dirname(__DIR__, 2) . '/examples';
        if (!is_file($examples . '/.env')) {
            self::$skipReason = 'No examples/.env: the live suite uses the examples\' connection.';
            return;
        }
        if (!is_file($examples . '/token.json')) {
            self::$skipReason = 'No examples/token.json: sign in through examples/index.php first.';
            return;
        }

        Dotenv::createImmutable($examples)->safeLoad();
        $clientId = $_ENV['ASANA_CLIENT_ID'] ?? null;
        $clientSecret = $_ENV['ASANA_CLIENT_SECRET'] ?? null;
        if (!is_string($clientId) || $clientId === '' || !is_string($clientSecret) || $clientSecret === '') {
            self::$skipReason = 'examples/.env has no ASANA_CLIENT_ID / ASANA_CLIENT_SECRET.';
            return;
        }
        $redirectUri = $_ENV['ASANA_REDIRECT_URI'] ?? null;
        $salt = $_ENV['SALT'] ?? ($_ENV['PASSWORD'] ?? null);

        try {
            $tokenFile = $examples . '/token.json';
            // The recording stack lets LiveCoverage report which operations the run really exercised.
            $config = new AsanaClientConfig(httpOptions: ['handler' => LiveCoverage::handlerStack()]);
            $client = AsanaClient::OAuth($clientId, $clientSecret, $redirectUri, $tokenFile, null, $salt, $config);
            if ($client->getAccessToken() === null) {
                self::$skipReason = 'examples/token.json holds no usable token: sign in through examples/index.php.';
                return;
            }
            $workspaces = $client->workspaces()->getWorkspaces(['opt_fields' => 'name,is_organization']);
            $me = $client->users()->getCurrentUser(['opt_fields' => 'gid']);
        } catch (Throwable $e) {
            // Only the exception class: messages could echo request details.
            self::$skipReason = 'Could not connect with the examples\' credentials (' . get_class($e) . ').';
            return;
        }

        $wanted = getenv('ASANA_LIVE_WORKSPACE_GID') ?: ($_ENV['ASANA_LIVE_WORKSPACE_GID'] ?? null);
        $workspace = null;
        if (is_string($wanted) && $wanted !== '') {
            foreach ($workspaces as $candidate) {
                if ($candidate['gid'] === $wanted) {
                    $workspace = $candidate;
                }
            }
            if ($workspace === null) {
                self::$skipReason = "ASANA_LIVE_WORKSPACE_GID $wanted is not one of the account's workspaces.";
                return;
            }
        } elseif (count($workspaces) === 1) {
            $workspace = $workspaces[0];
        } else {
            self::$skipReason = sprintf(
                'The account has %d workspaces (%s); set ASANA_LIVE_WORKSPACE_GID to the one the live suite may use.',
                count($workspaces),
                implode(', ', array_map(fn (array $w) => $w['gid'], $workspaces))
            );
            return;
        }

        self::$client = $client;
        self::$userGid = $me['gid'];
        self::$workspaceGid = $workspace['gid'];
        self::$isOrganization = (bool) ($workspace['is_organization'] ?? false);
        if (self::$isOrganization) {
            $teams = $client->teams()->getTeamsForUser('me', $workspace['gid'], ['limit' => 1]);
            self::$teamGid = $teams[0]['gid'] ?? null;
        }
    }
}
