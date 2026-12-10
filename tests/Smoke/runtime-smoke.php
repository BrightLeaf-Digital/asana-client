<?php

/**
 * Runtime smoke test, run by CI on the oldest supported PHP versions with production dependencies only
 * (`composer install --no-dev`), where PHPUnit is not available.
 *
 * Exercises the client end to end over a Guzzle MockHandler: configuration, a retried request, pagination,
 * asynchronous calls, a batch, an event stream and the models. Exits non-zero on the first failure.
 *
 * Usage: php tests/Smoke/runtime-smoke.php [path/to/vendor/autoload.php]
 *
 * The autoloader defaults to this repository's vendor directory. CI passes the one of a separate project that
 * requires the library, which is how users install it.
 */

use BrightleafDigital\AsanaClient;
use BrightleafDigital\Config\AsanaClientConfig;
use BrightleafDigital\Models\Task;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Promise\Utils;
use GuzzleHttp\Psr7\Response;

require $argv[1] ?? dirname(__DIR__, 2) . '/vendor/autoload.php';

$check = static function (bool $condition, string $what): void {
    if (!$condition) {
        fwrite(STDERR, "FAILED: $what" . PHP_EOL);
        exit(1);
    }
    echo "ok - $what" . PHP_EOL;
};
$json = static fn (int $status, array $body): Response => new Response(
    $status,
    ['Content-Type' => 'application/json'],
    (string) json_encode($body)
);

$mock = new MockHandler([
    // A transient failure, then the retried request
    new Response(503),
    $json(200, ['data' => ['gid' => '1', 'resource_type' => 'task', 'name' => 'Smoke', 'completed' => false]]),
    // Two pages
    $json(200, ['data' => [['gid' => '1']], 'next_page' => ['offset' => 'next']]),
    $json(200, ['data' => [['gid' => '2']], 'next_page' => null]),
    // Two asynchronous calls
    $json(200, ['data' => ['gid' => '3']]),
    $json(200, ['data' => ['gid' => '4']]),
    // A batch of two actions
    $json(200, ['data' => [
        ['status_code' => 200, 'headers' => [], 'body' => ['data' => ['gid' => '5']]],
        ['status_code' => 201, 'headers' => [], 'body' => ['data' => ['gid' => '6']]],
    ]]),
    // An event stream: first poll obtains a token, second returns an event
    $json(412, ['errors' => [['message' => 'Sync token invalid or too old']], 'sync' => 'token-1']),
    $json(200, ['data' => [['action' => 'changed', 'resource' => ['gid' => '1']]], 'sync' => 'token-2']),
]);

$config = new AsanaClientConfig(initialBackoff: 0, httpOptions: ['handler' => $mock]);
$client = AsanaClient::withPAT('smoke-token', false, config: $config);

$task = Task::fromArray($client->tasks()->getTask('1'));
$check($task->getName() === 'Smoke' && $task->isCompleted() === false, 'retried request and Task model');

$gids = array_column($client->tasks()->paginate('getTasksByProject', ['9'])->toArray(), 'gid');
$check($gids === ['1', '2'], 'pagination across two pages');

$results = Utils::unwrap([
    'a' => $client->tasks()->async()->call('getTask', '3'),
    'b' => $client->projects()->async()->call('getProject', '4'),
]);
$check($results['a']['gid'] === '3' && $results['b']['gid'] === '4', 'asynchronous calls');

$batch = $client->batch()->builder();
$batch->get('/tasks/5', key: 'read');
$batch->post('/tasks', ['name' => 'New', 'workspace' => '7'], key: 'create');
$batchResults = $batch->execute();
$check(
    $batchResults['read']->getData()['gid'] === '5' && $batchResults['create']->getStatusCode() === 201,
    'batch builder'
);

$stream = $client->events()->stream('1');
$first = $stream->poll();
$second = $stream->poll();
$stream->commit();
$check($first === [] && count($second) === 1 && $stream->getSyncToken() === 'token-2', 'event stream');

$check(count($mock) === 0, 'every mocked response was consumed');

echo 'Runtime smoke test passed on PHP ' . PHP_VERSION . PHP_EOL;
