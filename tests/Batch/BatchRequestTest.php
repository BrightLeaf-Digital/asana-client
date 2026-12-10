<?php

namespace BrightleafDigital\Tests\Batch;

use BrightleafDigital\Api\BatchApiService;
use BrightleafDigital\Batch\BatchActionResult;
use BrightleafDigital\Batch\BatchRequest;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\BatchException;
use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Exceptions\TokenInvalidException;
use BrightleafDigital\Config\AsanaClientConfig;
use BrightleafDigital\Http\AsanaApiClient;
use GuzzleHttp\Handler\MockHandler;
use BrightleafDigital\Exceptions\ValidationException;
use BrightleafDigital\Tests\Support\MockAsana;
use PHPUnit\Framework\TestCase;

class BatchRequestTest extends TestCase
{
    private static function ok(array $data, int $status = 200): array
    {
        return ['status_code' => $status, 'headers' => [], 'body' => ['data' => $data]];
    }

    public function testBuilderComesFromTheBatchService(): void
    {
        $service = new BatchApiService((new MockAsana())->client);

        $this->assertInstanceOf(BatchRequest::class, $service->builder());
        $this->assertNotSame($service->builder(), $service->builder());
    }

    public function testActionsAreSentInAsanaFormat(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => [
            self::ok(['gid' => '1', 'name' => 'T']),
            self::ok(['gid' => '2'], 201),
            self::ok(['gid' => '3']),
            self::ok([]),
        ]])]);
        $batch = (new BatchApiService($mock->client))->builder();

        $batch->get('tasks/1', ['opt_fields' => 'name, completed', 'assignee' => 'me'], key: 'task');
        $batch->post('/tasks', ['name' => 'New', 'workspace' => '5'], key: 'created');
        $batch->put('/tasks/3', ['completed' => true]);
        $batch->delete('/tasks/4');

        $results = $batch->execute();

        $this->assertSame('POST', $mock->history[0]['request']->getMethod());
        $this->assertSame('batch', $mock->path(0));
        $this->assertSame(['data' => ['actions' => [
            [
                'method' => 'get',
                'relative_path' => '/tasks/1',
                'data' => ['assignee' => 'me'],
                'options' => ['fields' => ['name', 'completed']],
            ],
            ['method' => 'post', 'relative_path' => '/tasks', 'data' => ['name' => 'New', 'workspace' => '5']],
            ['method' => 'put', 'relative_path' => '/tasks/3', 'data' => ['completed' => true]],
            ['method' => 'delete', 'relative_path' => '/tasks/4'],
        ]]], $mock->body(0));

        $this->assertSame(['task', 'created', 0, 1], array_keys($results));
        $this->assertContainsOnlyInstancesOf(BatchActionResult::class, $results);
        $this->assertSame(['gid' => '1', 'name' => 'T'], $results['task']->getData());
        $this->assertSame(201, $results['created']->getStatusCode());
        $this->assertSame('/tasks/3', $results[0]->getAction()['relative_path']);
    }

    public function testGetPaginationParametersMoveToOptions(): void
    {
        $batch = (new BatchApiService((new MockAsana())->client))->builder();

        $batch->get('/projects/1/tasks', ['limit' => 5, 'offset' => 'abc', 'opt_pretty' => true]);
        $batch->post('/tasks', ['limit' => 5, 'opt_fields' => ['name']]);

        $actions = $batch->getActions();
        $this->assertSame(['limit' => 5, 'offset' => 'abc'], $actions[0]['options']);
        $this->assertArrayNotHasKey('data', $actions[0]);
        $this->assertSame(['limit' => 5], $actions[1]['data'], 'limit is body data for a POST');
        $this->assertSame(['fields' => ['name']], $actions[1]['options']);
    }

    public function testExplicitOptionsWin(): void
    {
        $batch = (new BatchApiService((new MockAsana())->client))->builder();

        $batch->get('/tasks/1', ['opt_fields' => 'name'], ['fields' => 'gid,notes', 'limit' => 1]);

        $this->assertSame(['fields' => ['gid', 'notes'], 'limit' => 1], $batch->getActions()[0]['options']);
    }

    public function testMoreThanTenActionsAreSplitIntoSeveralCalls(): void
    {
        $page = fn (int $from, int $to) => MockAsana::json(200, ['data' => array_map(
            fn ($i) => self::ok(['gid' => (string) $i]),
            range($from, $to)
        )]);
        $mock = new MockAsana([$page(0, 9), $page(10, 19), $page(20, 22)]);
        $batch = (new BatchApiService($mock->client))->builder();

        for ($i = 0; $i < 23; $i++) {
            $batch->get('/tasks/' . $i);
        }
        $results = $batch->execute();

        $this->assertCount(3, $mock->history);
        $this->assertCount(10, $mock->body(0)['data']['actions']);
        $this->assertCount(10, $mock->body(1)['data']['actions']);
        $this->assertCount(3, $mock->body(2)['data']['actions']);
        $this->assertSame('/tasks/10', $mock->body(1)['data']['actions'][0]['relative_path']);
        $this->assertCount(23, $results);
        $this->assertSame(['gid' => '22'], $results[22]->getData());
        $this->assertSame(['gid' => '10'], $results[10]->getData());
    }

    public function testFailedActionsAreReportedPerAction(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => [
            self::ok(['gid' => '1']),
            ['status_code' => 404, 'headers' => [], 'body' => ['errors' => [['message' => 'task: Unknown object']]]],
        ]])]);
        $batch = (new BatchApiService($mock->client))->builder();
        $batch->get('/tasks/1');
        $batch->get('/tasks/2');

        $results = $batch->execute();

        $this->assertTrue($results[0]->isSuccessful());
        $this->assertFalse($results[1]->isSuccessful());
        $this->assertSame('task: Unknown object', $results[1]->getErrorMessage());
        $this->assertSame($results[0], $results[0]->throwIfFailed());

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('GET /tasks/2 failed with status 404: task: Unknown object');
        $results[1]->throwIfFailed();
    }

    public function testMissingResultsBecomeFailures(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => [self::ok(['gid' => '1'])]])]);
        $batch = (new BatchApiService($mock->client))->builder();
        $batch->get('/tasks/1');
        $batch->get('/tasks/2');

        $results = $batch->execute();

        $this->assertFalse($results[1]->isSuccessful());
        $this->assertSame(0, $results[1]->getStatusCode());
    }

    public function testExecuteWithoutActionsFails(): void
    {
        $batch = (new BatchApiService((new MockAsana())->client))->builder();

        $this->expectException(ValidationException::class);
        $batch->execute();
    }

    public function testDuplicateKeysAreRejected(): void
    {
        $batch = (new BatchApiService((new MockAsana())->client))->builder();
        $batch->get('/tasks/1', key: 'a');

        $this->expectException(ValidationException::class);
        $batch->get('/tasks/2', key: 'a');
    }

    public function testAutomaticKeysSkipUsedIntegers(): void
    {
        $batch = (new BatchApiService((new MockAsana())->client))->builder();

        $this->assertSame(5, $batch->get('/tasks/1', key: 5));
        $this->assertSame(6, $batch->get('/tasks/2'));
        $this->assertSame('x', $batch->get('/tasks/3', key: 'x'));
        $this->assertSame(7, $batch->get('/tasks/4'));
        $this->assertCount(4, $batch);
        $this->assertCount(0, $batch->clear());
    }

    public function testInvalidActionsAreRejected(): void
    {
        $batch = (new BatchApiService((new MockAsana())->client))->builder();

        foreach (
            [
                ['connect', '/tasks'],
                ['get', ''],
                ['get', '/'],
                ['get', 'https://app.asana.com/api/1.0/tasks/1'],
            ] as [$method, $path]
        ) {
            try {
                $batch->add($method, $path);
                $this->fail("Expected ValidationException for $method $path");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertCount(0, $batch);
    }

    public function testResultHelpers(): void
    {
        $result = BatchActionResult::fromResponse([
            'status_code' => 200,
            'headers' => ['location' => '/tasks/1'],
            'body' => json_encode(['data' => [['gid' => '1']], 'next_page' => ['offset' => 'n']]),
        ]);

        $this->assertSame(['location' => '/tasks/1'], $result->getHeaders());
        $this->assertSame([['gid' => '1']], $result->getData());
        $this->assertSame(['offset' => 'n'], $result->getNextPage());
        $this->assertSame([], $result->getErrors());
        $this->assertNull($result->getErrorMessage());
    }

    public function testAFailedLaterCallReportsWhatAlreadyRan(): void
    {
        $created = MockAsana::json(200, ['data' => array_map(
            fn ($i) => self::ok(['gid' => (string) $i], 201),
            range(0, 9)
        )]);
        $mock = new MockAsana([
            $created,
            MockAsana::json(400, ['errors' => [['message' => 'workspace: Missing input']]]),
        ]);
        $batch = (new BatchApiService($mock->client))->builder();
        for ($i = 0; $i < 25; $i++) {
            $batch->post('/tasks', ['name' => "Task $i"], key: "t$i");
        }

        try {
            $batch->execute();
            $this->fail('Expected BatchException');
        } catch (BatchException $e) {
            $this->assertSame(array_map(fn ($i) => "t$i", range(0, 9)), array_keys($e->getResults()));
            $this->assertSame(201, $e->getResults()['t9']->getStatusCode());
            $this->assertSame(array_map(fn ($i) => "t$i", range(10, 19)), $e->getFailedKeys());
            $this->assertSame(array_map(fn ($i) => "t$i", range(20, 24)), $e->getUnsentKeys());
            $this->assertSame(400, $e->getCode());
            $this->assertInstanceOf(ApiException::class, $e->getPrevious());
            $this->assertSame($e->getPrevious(), $e->getCause());
            $this->assertStringContainsString('workspace: Missing input', $e->getMessage());
            $this->assertSame(['errors' => [['message' => 'workspace: Missing input']]], $e->getResponseData());
        }
        $this->assertCount(2, $mock->history, 'the third call is never sent');
    }

    public function testAFailedFirstCallIsABatchExceptionToo(): void
    {
        $mock = new MockAsana([
            MockAsana::json(429, ['errors' => [['message' => 'slow']]], ['Retry-After' => '30']),
        ], ['max_retries' => 0]);
        $batch = (new BatchApiService($mock->client))->builder();
        $batch->get('/tasks/1');

        try {
            $batch->execute();
            $this->fail('Expected BatchException');
        } catch (BatchException $e) {
            $this->assertSame([], $e->getResults());
            $this->assertSame([0], $e->getFailedKeys());
            $this->assertSame([], $e->getUnsentKeys());
            $this->assertInstanceOf(RateLimitException::class, $e->getCause());
            $this->assertSame(429, $e->getCode());
        }
    }

    public function testAFailureOtherThanAnApiErrorStillReportsWhatRan(): void
    {
        $calls = 0;
        $tokenProvider = function () use (&$calls): string {
            if (++$calls > 1) {
                throw new TokenInvalidException('Failed to refresh access token');
            }
            return 'token';
        };
        $created = MockAsana::json(200, ['data' => array_map(
            fn ($i) => self::ok(['gid' => (string) $i], 201),
            range(0, 9)
        )]);
        $client = new AsanaApiClient(
            $tokenProvider,
            config: new AsanaClientConfig(httpOptions: ['handler' => new MockHandler([$created])])
        );
        $batch = (new BatchApiService($client))->builder();
        for ($i = 0; $i < 15; $i++) {
            $batch->post('/tasks', ['name' => "Task $i"]);
        }

        try {
            $batch->execute();
            $this->fail('Expected BatchException');
        } catch (BatchException $e) {
            $this->assertCount(10, $e->getResults());
            $this->assertSame(range(10, 14), $e->getFailedKeys());
            $this->assertSame([], $e->getUnsentKeys());
            $this->assertInstanceOf(TokenInvalidException::class, $e->getCause());
            $this->assertSame($e->getCause(), $e->getPrevious());
            $this->assertSame(0, $e->getCode());
            $this->assertSame([], $e->getResponseData());
        }
    }
}
