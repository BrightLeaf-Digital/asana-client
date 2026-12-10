<?php

namespace BrightleafDigital\Tests\Async;

use BadMethodCallException;
use BrightleafDigital\Api\AttachmentApiService;
use BrightleafDigital\Api\ProjectApiService;
use BrightleafDigital\Api\TaskApiService;
use BrightleafDigital\Api\UserApiService;
use BrightleafDigital\Api\WebhooksApiService;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\ValidationException;
use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Tests\Support\MockAsana;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use LogicException;
use PHPUnit\Framework\TestCase;

class AsyncServiceProxyTest extends TestCase
{
    public function testMagicCallsWork(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => ['gid' => '1']])]);
        $tasks = new TaskApiService($mock->client);

        /** @phpstan-ignore method.notFound */
        $promise = $tasks->async()->getTask('1', ['opt_fields' => 'name']);

        $this->assertSame(['gid' => '1'], $promise->wait());
        $this->assertSame(['opt_fields' => 'name'], $mock->query(0));
    }

    public function testNamedArgumentsWork(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => ['gid' => '1']])]);
        $tasks = new TaskApiService($mock->client);

        $result = $tasks->async()
            ->call('getTask', '1', responseType: HttpClientInterface::RESPONSE_NORMAL)
            ->wait();

        $this->assertSame(['data' => ['gid' => '1']], $result);
    }

    public function testAsyncCallsSendTheSameRequestAsTheSyncMethod(): void
    {
        $mock = new MockAsana([
            MockAsana::json(200, ['data' => ['gid' => '1', 'name' => 'Task 1']]),
            MockAsana::json(200, ['data' => ['gid' => '2', 'name' => 'Project 2']]),
        ]);
        $tasks = new TaskApiService($mock->client);
        $projects = new ProjectApiService($mock->client);

        $promises = [
            'task' => $tasks->async()->call('getTask', '1', ['opt_fields' => 'name']),
            'project' => $projects->async()->call('getProject', '2'),
        ];
        $this->assertContainsOnlyInstancesOf(PromiseInterface::class, $promises);

        $results = Utils::unwrap($promises);

        $this->assertSame(['gid' => '1', 'name' => 'Task 1'], $results['task']);
        $this->assertSame(['gid' => '2', 'name' => 'Project 2'], $results['project']);
        $this->assertSame('tasks/1', $mock->path(0));
        $this->assertSame(['opt_fields' => 'name'], $mock->query(0));
        $this->assertSame('projects/2', $mock->path(1));
        $this->assertSame('Bearer test-token', $mock->history[0]['request']->getHeaderLine('Authorization'));
    }

    public function testResponseTypeArgumentIsHonoured(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => [['gid' => '1']], 'next_page' => null])]);
        $tasks = new TaskApiService($mock->client);

        $result = $tasks->async()
            ->call('getTasksByProject', '5', ['limit' => 1], HttpClientInterface::RESPONSE_NORMAL)
            ->wait();

        $this->assertSame(['data' => [['gid' => '1']], 'next_page' => null], $result);
    }

    public function testWriteMethodsSendTheirBody(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => ['gid' => '9', 'completed' => true]])]);
        $tasks = new TaskApiService($mock->client);

        $tasks->async()->call('updateTask', '9', ['completed' => true])->wait();

        $this->assertSame('PUT', $mock->history[0]['request']->getMethod());
        $this->assertSame(['data' => ['completed' => true]], $mock->body(0));
    }

    public function testDelegatingMethodsWork(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => ['gid' => '42', 'name' => 'Me']])]);
        $users = new UserApiService($mock->client);

        $this->assertSame(['gid' => '42', 'name' => 'Me'], $users->async()->call('getCurrentUser')->wait());
        $this->assertSame('users/me', $mock->path(0));
    }

    public function testUploadFromContentsWorksAsynchronously(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => ['gid' => '3']])]);
        $attachments = new AttachmentApiService($mock->client);

        $attachments->async()->call('uploadAttachmentFromContents', '1', 'hello async', 'a.txt')->wait();

        $this->assertStringContainsString('hello async', (string) $mock->history[0]['request']->getBody());
    }

    public function testValidationRunsSynchronously(): void
    {
        $mock = new MockAsana([]);
        $tasks = new TaskApiService($mock->client);

        $this->expectException(ValidationException::class);
        try {
            $tasks->async()->call('getTask', '');
        } finally {
            $this->assertSame([], $mock->history, 'nothing may be sent when validation fails');
        }
    }

    public function testApiErrorsRejectThePromise(): void
    {
        $mock = new MockAsana([MockAsana::json(404, ['errors' => [['message' => 'Unknown task']]])]);
        $tasks = new TaskApiService($mock->client);

        $promise = $tasks->async()->call('getTask', '1');

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Unknown task');
        $promise->wait();
    }

    public function testMethodsThatMakeNoRequestAreRefused(): void
    {
        $webhooks = new WebhooksApiService((new MockAsana([]))->client);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('makes 0 HTTP requests');
        $webhooks->async()->call('isHandshakeRequest', []);
    }

    public function testUnknownMethodsAreRefused(): void
    {
        $tasks = new TaskApiService((new MockAsana([]))->client);

        $this->expectException(BadMethodCallException::class);
        $tasks->async()->call('noSuchMethod');
    }

    public function testHelperMethodsAreRefused(): void
    {
        $tasks = new TaskApiService((new MockAsana([]))->client);

        $this->expectException(BadMethodCallException::class);
        $tasks->async()->call('paginate', 'getTasks');
    }

    public function testAsyncNeedsAnAsyncCapableClient(): void
    {
        $tasks = new TaskApiService($this->createStub(HttpClientInterface::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('AsyncHttpClientInterface');
        $tasks->async();
    }

    public function testTheOriginalServiceKeepsItsClient(): void
    {
        $mock = new MockAsana([
            MockAsana::json(200, ['data' => ['gid' => '1']]),
            MockAsana::json(200, ['data' => ['gid' => '2']]),
        ]);
        $tasks = new TaskApiService($mock->client);

        $tasks->async()->call('getTask', '1')->wait();

        $this->assertSame(['gid' => '2'], $tasks->getTask('2'));
        $this->assertCount(2, $mock->history);
    }

    public function testTheMethodBodyRunsAtCallTime(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => ['gid' => '3']])]);
        $attachments = new AttachmentApiService($mock->client);
        $path = tempnam(sys_get_temp_dir(), 'asana');
        file_put_contents($path, 'opened at call time');

        $promise = $attachments->async()->call('uploadAttachment', '1', $path);
        unlink($path);
        $this->assertSame('pending', $promise->getState(), 'nothing is sent before the promise is waited on');

        $promise->wait();
        $sent = $mock->history;
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('opened at call time', (string) $sent[0]['request']->getBody());
    }
}
