<?php

/**
 * Pagination, batch, asynchronous and model helpers.
 *
 * Open helpers.php?project=<project gid> after signing in through index.php.
 */

use BrightleafDigital\AsanaClient;
use BrightleafDigital\Config\AsanaClientConfig;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\ValidationException;
use BrightleafDigital\Models\Task;
use Dotenv\Dotenv;
use GuzzleHttp\Promise\Utils;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

require '../vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();

$clientId     = $_ENV['ASANA_CLIENT_ID'];
$clientSecret = $_ENV['ASANA_CLIENT_SECRET'];
$redirectUri  = $_ENV['ASANA_REDIRECT_URI'] ?? null;
$salt         = $_ENV['SALT'] ?? ($_ENV['PASSWORD'] ?? null);

// Client configuration: a request timeout, more patient retries, and a User-Agent of our own.
$config = new AsanaClientConfig(timeout: 60, maxRetries: 5, userAgent: 'asana-client-examples');

$asanaClient = AsanaClient::OAuth(
    $clientId,
    $clientSecret,
    $redirectUri,
    __DIR__ . '/token.json',
    null,
    $salt,
    $config
);

$projectGid = $_GET['project'] ?? '';

try {
    // 1. Pagination: every task of the project, 100 per request, wrapped in Task models.
    $paginator = $asanaClient->tasks()->paginate(
        'getTasksByProject',
        [$projectGid],
        ['opt_fields' => 'name,completed,due_on,assignee.name']
    );

    $tasks = [];
    echo '<h2>All tasks</h2><ul>';
    foreach ($paginator->models() as $task) {
        /** @var Task $task */
        $tasks[] = $task;
        $name = htmlspecialchars((string) $task->getName(), ENT_QUOTES, 'UTF-8');
        $assignee = htmlspecialchars($task->getAssignee()?->getName() ?? 'unassigned', ENT_QUOTES, 'UTF-8');
        $due = htmlspecialchars((string) $task->getDueOn(), ENT_QUOTES, 'UTF-8');
        echo '<li>' . ($task->isCompleted() ? '&#10003; ' : '') . $name . ' &mdash; ' . $assignee
            . ($due !== '' ? ' (due ' . $due . ')' : '') . '</li>';
    }
    echo '</ul><p>' . htmlspecialchars((string) $paginator->getPagesFetched()) . ' page(s) fetched.</p>';

    // 2. Asynchronous requests: the project and the current user, fetched concurrently.
    $results = Utils::unwrap([
        'project' => $asanaClient->projects()->async()->call('getProject', $projectGid, ['opt_fields' => 'name']),
        'me' => $asanaClient->users()->async()->call('getCurrentUser', ['opt_fields' => 'name']),
    ]);
    echo '<h2>' . htmlspecialchars((string) $results['project']['name'], ENT_QUOTES, 'UTF-8') . '</h2>';
    echo '<p>Signed in as ' . htmlspecialchars((string) $results['me']['name'], ENT_QUOTES, 'UTF-8') . '.</p>';

    // 3. Batch: the stories of the first 15 tasks, in two batch calls instead of 15 requests.
    $batch = $asanaClient->batch()->builder();
    foreach (array_slice($tasks, 0, 15) as $task) {
        $batch->get('/tasks/' . $task->getGid() . '/stories', ['opt_fields' => 'type'], key: $task->getGid());
    }

    if (count($batch) > 0) {
        echo '<h2>Comments per task</h2><ul>';
        foreach ($batch->execute() as $taskGid => $result) {
            if (!$result->isSuccessful()) {
                echo '<li>' . htmlspecialchars((string) $taskGid, ENT_QUOTES, 'UTF-8') . ': '
                    . htmlspecialchars((string) $result->getErrorMessage(), ENT_QUOTES, 'UTF-8') . '</li>';
                continue;
            }
            $comments = array_filter($result->getData(), fn (array $story) => $story['type'] === 'comment');
            echo '<li>' . htmlspecialchars((string) $taskGid, ENT_QUOTES, 'UTF-8') . ': ' . count($comments)
                . ' comment(s)</li>';
        }
        echo '</ul>';
    }
} catch (ApiException | ValidationException | NotFoundExceptionInterface | ContainerExceptionInterface $e) {
    echo 'Error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
} catch (Throwable $e) {
    echo 'Unexpected error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
}
