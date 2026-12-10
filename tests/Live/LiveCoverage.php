<?php

namespace BrightleafDigital\Tests\Live;

use BrightleafDigital\Tests\Coverage\CoverageReport;
use BrightleafDigital\Tests\Coverage\SpecOperations;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Records which API operations a live run really exercised, and reports them against the spec.
 *
 * LiveTestCase puts {@see self::handlerStack()} under the client, so every request the suite sends is noted with
 * its HTTP method, its path and the status Asana answered. When the run ends, {@see self::report()} matches those
 * against tests/Coverage/asana-operations.json and sorts every implemented operation into one of:
 *
 * - exercised: Asana answered at least one request for it with a 2xx status;
 * - refused: it was sent but Asana only ever answered 402 or 403 (the workspace's plan or the token's scopes do
 *   not allow it);
 * - excluded: listed in {@see self::EXCLUDED}, because running it would touch something the suite did not create;
 * - not exercised: none of the above. These are the gaps to close.
 *
 * Only methods, path templates and status codes are recorded: no GIDs, headers, bodies or credentials.
 */
final class LiveCoverage
{
    private const OTHER_PEOPLE = 'Changes a real person\'s access, profile or work; the suite only acts on what it '
        . 'created and on the signed-in user\'s own throwaway objects.';
    private const NOT_DELETABLE = 'Creates something the API cannot delete again, so it would be left behind.';
    private const WORKSPACE_WIDE = 'Changes or exports data of the whole workspace, not an object the suite created.';
    private const EXISTING_DATA = 'Acts on data that exists independently of the suite and cannot be created by it.';
    private const OWN_ACCESS = 'Changes the signed-in user\'s own access to an object the suite created. Adding the '
        . 'user as a portfolio member reset them from admin to editor, and unfollowing an unassigned task hid it from '
        . 'them; either way the object could no longer be deleted.';
    private const PUBLIC_URL = 'Needs a publicly reachable HTTPS endpoint that completes the webhook handshake.';

    /**
     * Operations the live suite never sends, by operationId, with the reason.
     *
     * @var array<string, string>
     */
    public const EXCLUDED = [
        // Teams and workspace membership
        'createTeam' => self::NOT_DELETABLE,
        'updateTeam' => self::EXISTING_DATA,
        'addUserForTeam' => self::OTHER_PEOPLE,
        'removeUserForTeam' => self::OTHER_PEOPLE,
        'updateWorkspace' => self::WORKSPACE_WIDE,
        'addUserForWorkspace' => self::OTHER_PEOPLE,
        'removeUserForWorkspace' => self::OTHER_PEOPLE,
        'updateUser' => self::OTHER_PEOPLE,
        'updateUserForWorkspace' => self::OTHER_PEOPLE,
        // Membership of the suite's own objects
        'addMembersForPortfolio' => self::OWN_ACCESS,
        'removeMembersForPortfolio' => self::OWN_ACCESS,
        'removeMembersForProject' => self::OWN_ACCESS,
        'removeFollowers' => self::OWN_ACCESS,
        'createMembership' => self::OWN_ACCESS,
        'updateMembership' => self::OWN_ACCESS,
        'deleteMembership' => self::OWN_ACCESS,
        // Roles are workspace-wide access definitions
        'createRole' => self::WORKSPACE_WIDE,
        'updateRole' => self::WORKSPACE_WIDE,
        'deleteRole' => self::WORKSPACE_WIDE,
        // Things that notify or commit other people
        'createAccessRequest' => self::OTHER_PEOPLE,
        'approveAccessRequest' => self::OTHER_PEOPLE,
        'rejectAccessRequest' => self::OTHER_PEOPLE,
        'createOooEntry' => self::OTHER_PEOPLE,
        'updateOooEntry' => self::OTHER_PEOPLE,
        'deleteOooEntry' => self::OTHER_PEOPLE,
        'getOooEntry' => self::EXISTING_DATA,
        'createAllocation' => self::OTHER_PEOPLE,
        'updateAllocation' => self::OTHER_PEOPLE,
        'deleteAllocation' => self::OTHER_PEOPLE,
        'getAllocation' => self::EXISTING_DATA,
        'createRate' => self::OTHER_PEOPLE,
        'updateRate' => self::OTHER_PEOPLE,
        'deleteRate' => self::OTHER_PEOPLE,
        'getRate' => self::EXISTING_DATA,
        'updateTimesheetApprovalStatus' => self::OTHER_PEOPLE,
        'createTimesheetApprovalStatus' => self::OTHER_PEOPLE,
        'getTimesheetApprovalStatus' => self::EXISTING_DATA,
        // The signed-in user's real inbox
        'markNotificationsReadForUser' => self::EXISTING_DATA,
        'markNotificationsUnreadForUser' => self::EXISTING_DATA,
        // Workspace-wide exports
        'createOrganizationExport' => self::WORKSPACE_WIDE,
        'getOrganizationExport' => self::WORKSPACE_WIDE,
        'createGraphExport' => self::WORKSPACE_WIDE,
        'createResourceExport' => self::WORKSPACE_WIDE,
        // Webhooks need a reachable receiver
        'createWebhook' => self::PUBLIC_URL,
        'getWebhook' => self::PUBLIC_URL,
        'updateWebhook' => self::PUBLIC_URL,
        'deleteWebhook' => self::PUBLIC_URL,
        // Objects that only exist when someone set them up in the Asana UI
        'triggerRule' => self::EXISTING_DATA,
        'getAgent' => self::EXISTING_DATA,
        'getTaskTemplate' => self::EXISTING_DATA,
        'deleteTaskTemplate' => self::EXISTING_DATA,
        'instantiateTask' => self::EXISTING_DATA,
        'getTaskForCustomID' => self::EXISTING_DATA,
        'getProjectPortfolioSetting' => self::EXISTING_DATA,
        'updateProjectPortfolioSetting' => self::EXISTING_DATA,
        'getTimePeriod' => self::EXISTING_DATA,
        'getCustomType' => self::EXISTING_DATA,
        'getCustomFieldSettingsForTeam' => self::EXISTING_DATA,
        'getProjectTemplatesForTeam' => self::EXISTING_DATA,
    ];

    /**
     * Operations that can only run on an object another operation creates or lists. When Asana refuses that
     * prerequisite for the workspace's plan, these are reported as refused too instead of as gaps.
     *
     * @var array<string, string> operationId => operationId of its prerequisite
     */
    public const REQUIRES = [
        'getBudget' => 'createBudget',
        'updateBudget' => 'createBudget',
        'deleteBudget' => 'createBudget',
        'getRole' => 'getRoles',
        'getTimeTrackingCategory' => 'createTimeTrackingCategory',
        'updateTimeTrackingCategory' => 'createTimeTrackingCategory',
        'deleteTimeTrackingCategory' => 'createTimeTrackingCategory',
        'getTimeTrackingEntriesForTimeTrackingCategory' => 'createTimeTrackingCategory',
    ];

    /**
     * Statuses seen per "METHOD /normalised/path".
     *
     * @var array<string, array<int, true>>
     */
    private static array $seen = [];

    private static bool $reportRegistered = false;

    /**
     * A Guzzle handler stack that notes every request and the status of its response.
     *
     * @return HandlerStack<callable(RequestInterface, array<mixed>): PromiseInterface<ResponseInterface, mixed>>
     */
    public static function handlerStack(): HandlerStack
    {
        $stack = HandlerStack::create();
        $stack->push(static function (callable $handler): callable {
            return static function (RequestInterface $request, array $options) use ($handler) {
                $path = (string) preg_replace('#^/api/1\.0#', '', $request->getUri()->getPath());
                $key = SpecOperations::normalize($request->getMethod(), $path);
                return $handler($request, $options)->then(
                    static function (ResponseInterface $response) use ($key) {
                        self::$seen[$key][$response->getStatusCode()] = true;
                        return $response;
                    }
                );
            };
        }, 'live_coverage');

        if (!self::$reportRegistered) {
            self::$reportRegistered = true;
            register_shutdown_function([self::class, 'printReport']);
        }

        return $stack;
    }

    /**
     * Sort every implemented operation by what the run did with it.
     *
     * @return array{exercised: list<string>, refused: list<string>, excluded: array<string, string>,
     *               notExercised: list<string>, total: int}
     */
    public static function report(): array
    {
        $exercised = [];
        $refused = [];
        $excluded = [];
        $notExercised = [];
        $total = 0;

        $operations = [];
        foreach (SpecOperations::loadCommitted()['operations'] as $operation) {
            if (!$operation['command'] && !isset(CoverageReport::NOT_IMPLEMENTED[$operation['operationId']])) {
                $operations[$operation['operationId']] = $operation;
            }
        }

        $statusesOf = static function (string $id) use ($operations): array {
            $operation = $operations[$id] ?? null;
            if ($operation === null) {
                return [];
            }
            return array_keys(self::$seen[SpecOperations::normalize($operation['method'], $operation['path'])] ?? []);
        };
        $wasRefused = static function (string $id) use ($statusesOf): bool {
            $statuses = $statusesOf($id);
            $succeeded = array_filter($statuses, static fn (int $status): bool => $status >= 200 && $status < 300);
            return $succeeded === [] && array_intersect($statuses, [402, 403]) !== [];
        };

        foreach ($operations as $id => $operation) {
            $total++;
            $label = sprintf('%s (%s %s)', $id, $operation['method'], $operation['path']);
            $statuses = $statusesOf($id);
            $succeeded = array_filter($statuses, static fn (int $status): bool => $status >= 200 && $status < 300);

            if ($succeeded !== []) {
                $exercised[] = $label;
            } elseif ($wasRefused($id)) {
                $refused[] = $label;
            } elseif ($statuses === [] && isset(self::REQUIRES[$id]) && $wasRefused(self::REQUIRES[$id])) {
                $refused[] = $label . ' [needs ' . self::REQUIRES[$id] . ', which was refused]';
            } elseif (isset(self::EXCLUDED[$id])) {
                $excluded[$label] = self::EXCLUDED[$id];
            } else {
                $notExercised[] = $label . ($statuses === [] ? '' : ' [HTTP ' . implode(', ', $statuses) . ']');
            }
        }

        return [
            'exercised' => $exercised,
            'refused' => $refused,
            'excluded' => $excluded,
            'notExercised' => $notExercised,
            'total' => $total,
        ];
    }

    /**
     * Print the summary and write the full list to build/live-coverage.md. Runs when the test process ends.
     */
    public static function printReport(): void
    {
        if (self::$seen === []) {
            return;
        }

        try {
            $report = self::report();
        } catch (Throwable $e) {
            fwrite(STDERR, 'Live coverage report failed: ' . get_class($e) . PHP_EOL);
            return;
        }

        $summary = sprintf(
            'Live coverage: %d of %d implemented operations exercised, %d refused by the workspace plan or token, '
            . '%d excluded for safety, %d not exercised.',
            count($report['exercised']),
            $report['total'],
            count($report['refused']),
            count($report['excluded']),
            count($report['notExercised'])
        );

        $lines = ['# Live coverage', '', $summary, ''];
        $sections = [
            'Not exercised' => $report['notExercised'],
            'Refused by the workspace plan or the token (HTTP 402/403)' => $report['refused'],
            'Exercised' => $report['exercised'],
        ];
        foreach ($sections as $title => $labels) {
            $lines[] = "## $title (" . count($labels) . ')';
            $lines[] = '';
            foreach ($labels as $label) {
                $lines[] = "- $label";
            }
            $lines[] = '';
        }
        $lines[] = '## Excluded for safety (' . count($report['excluded']) . ')';
        $lines[] = '';
        foreach ($report['excluded'] as $label => $reason) {
            $lines[] = "- $label: $reason";
        }

        $directory = dirname(__DIR__, 2) . '/build';
        $file = $directory . '/live-coverage.md';
        $written = (is_dir($directory) || @mkdir($directory, 0777, true))
            && @file_put_contents($file, implode(PHP_EOL, $lines) . PHP_EOL) !== false;

        fwrite(STDERR, PHP_EOL . $summary . PHP_EOL);
        foreach ($report['notExercised'] as $label) {
            fwrite(STDERR, "  not exercised: $label" . PHP_EOL);
        }
        if ($written) {
            fwrite(STDERR, 'Full list: build/live-coverage.md' . PHP_EOL);
        }
    }
}
