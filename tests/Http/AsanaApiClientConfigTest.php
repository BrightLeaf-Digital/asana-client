<?php

namespace BrightleafDigital\Tests\Http;

use BrightleafDigital\AsanaClient;
use BrightleafDigital\Config\AsanaClientConfig;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Http\AsanaApiClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * Exercises AsanaApiClient end to end through a real Guzzle client on a MockHandler, injected the
 * supported way: as the `handler` http option of the config.
 */
class AsanaApiClientConfigTest extends TestCase
{
    /** @var array<int, array{request: RequestInterface, options: array}> */
    private array $history = [];

    /**
     * @param list<mixed> $queue Responses or exceptions for the mock handler.
     * @param array<string, mixed> $configOptions
     */
    private function makeClient(array $queue, array $configOptions = []): AsanaApiClient
    {
        $this->history = [];
        $mock = new MockHandler($queue);
        // A plain callable base handler sees the request after every middleware, auth included.
        $handler = function (RequestInterface $request, array $options) use ($mock) {
            $this->history[] = ['request' => $request, 'options' => $options];
            return $mock($request, $options);
        };

        $config = AsanaClientConfig::fromArray(array_merge(
            ['initial_backoff' => 0],
            $configOptions,
            ['http_options' => array_merge($configOptions['http_options'] ?? [], ['handler' => $handler])]
        ));

        return new AsanaApiClient(fn () => 'secret-token', config: $config);
    }

    private static function json(int $status, array $body, array $headers = []): Response
    {
        return new Response($status, $headers + ['Content-Type' => 'application/json'], json_encode($body));
    }

    public function testConfigDrivesBaseUriHeadersAndTimeouts(): void
    {
        $client = $this->makeClient(
            [self::json(200, ['data' => ['gid' => '1']])],
            [
                'base_uri' => 'https://proxy.example.test/asana/1.0',
                'timeout' => 42,
                'connect_timeout' => 3,
                'user_agent' => 'my-app/2.0',
                'headers' => ['X-Trace' => 'trace-1'],
            ]
        );

        $client->request('GET', 'tasks/1');

        $this->assertCount(1, $this->history);
        $request = $this->history[0]['request'];
        $options = $this->history[0]['options'];
        $this->assertSame('https://proxy.example.test/asana/1.0/tasks/1', (string) $request->getUri());
        $this->assertSame('my-app/2.0', $request->getHeaderLine('User-Agent'));
        $this->assertSame('trace-1', $request->getHeaderLine('X-Trace'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
        $this->assertSame('Bearer secret-token', $request->getHeaderLine('Authorization'));
        $this->assertEquals(42, $options['timeout']);
        $this->assertEquals(3, $options['connect_timeout']);
        $this->assertSame('https://proxy.example.test/asana/1.0/', $client->getConfig()->getBaseUri());
    }

    public function testHttpOptionsOverrideDerivedOptions(): void
    {
        $client = $this->makeClient(
            [self::json(200, ['data' => []])],
            ['timeout' => 10, 'http_options' => ['timeout' => 99, 'headers' => ['Accept' => 'text/plain']]]
        );

        $client->request('GET', 'users/me');

        $this->assertEquals(99, $this->history[0]['options']['timeout']);
        $this->assertSame('text/plain', $this->history[0]['request']->getHeaderLine('Accept'));
    }

    public function testScalarConstructorArgumentsStillWorkWithoutConfig(): void
    {
        $client = new AsanaApiClient(fn () => 'token', null, 5, 2, 300);

        $this->assertSame(5, $client->getConfig()->getMaxRetries());
        $this->assertSame(2, $client->getConfig()->getInitialBackoff());
        $this->assertSame(300, $client->getConfig()->getMaxLogBodyLength());
        $this->assertSame(300, $client->getMaxLogBodyLength());
    }

    public function testFromConfig(): void
    {
        $config = new AsanaClientConfig(maxRetries: 9);
        $client = AsanaApiClient::fromConfig(fn () => 'token', $config);

        $this->assertSame($config, $client->getConfig());
    }

    public function testGetIsRetriedAfterServerError(): void
    {
        $client = $this->makeClient([
            new Response(503, [], 'busy'),
            new Response(502, [], 'bad gateway'),
            self::json(200, ['data' => ['gid' => '7']]),
        ]);

        $this->assertSame(['gid' => '7'], $client->request('GET', 'tasks/7'));
        $this->assertCount(3, $this->history);
    }

    public function testGetIsRetriedAfterConnectionFailure(): void
    {
        $client = $this->makeClient([
            new ConnectException('Connection refused', new Request('GET', 'tasks/7')),
            self::json(200, ['data' => ['gid' => '7']]),
        ]);

        $this->assertSame(['gid' => '7'], $client->request('GET', 'tasks/7'));
        $this->assertCount(2, $this->history);
    }

    public function testPostIsNotRetriedAfterServerError(): void
    {
        $client = $this->makeClient([
            new Response(500, [], 'oops'),
            self::json(201, ['data' => ['gid' => '1']]),
        ]);

        try {
            $client->request('POST', 'tasks', ['json' => ['data' => ['name' => 'x']]]);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(500, $e->getCode());
        }
        $this->assertCount(1, $this->history, 'a POST must never be sent twice');
    }

    public function testServerErrorRetriesCanBeDisabled(): void
    {
        $client = $this->makeClient([new Response(503, [], 'busy')], ['retry_server_errors' => false]);

        $this->expectException(ApiException::class);
        try {
            $client->request('GET', 'tasks/1');
        } finally {
            $this->assertCount(1, $this->history);
        }
    }

    public function testServerErrorRetriesStopAtMaxRetries(): void
    {
        $client = $this->makeClient(
            [new Response(500, [], 'a'), new Response(500, [], 'b'), new Response(500, [], 'c')],
            ['max_retries' => 2]
        );

        try {
            $client->request('GET', 'tasks/1');
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(500, $e->getCode());
            $this->assertStringContainsString('c', $e->getMessage());
        }
        $this->assertCount(3, $this->history);
    }

    public function testClientErrorsAreNotRetried(): void
    {
        $client = $this->makeClient([self::json(404, ['errors' => [['message' => 'Not found']]])]);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Not found');
        try {
            $client->request('GET', 'tasks/1');
        } finally {
            $this->assertCount(1, $this->history);
        }
    }

    public function testRateLimitedPostIsRetried(): void
    {
        $client = $this->makeClient([
            self::json(429, ['errors' => [['message' => 'slow down']]], ['Retry-After' => '0']),
            self::json(201, ['data' => ['gid' => '1']]),
        ]);

        // Retry-After is clamped to at least one second, so this test sleeps once.
        $this->assertSame(['gid' => '1'], $client->request('POST', 'tasks', ['json' => ['data' => []]]));
        $this->assertCount(2, $this->history);
    }

    public function testRetriedMultipartUploadResendsTheWholeFile(): void
    {
        $client = $this->makeClient([
            self::json(429, ['errors' => [['message' => 'slow down']]], ['Retry-After' => '1']),
            self::json(200, ['data' => ['gid' => '1']]),
        ]);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, 'file-body-123');
        rewind($stream);

        $client->request('POST', 'attachments', [
            'multipart' => [
                ['name' => 'file', 'contents' => $stream, 'filename' => 'a.txt'],
                ['name' => 'parent', 'contents' => '1'],
            ],
        ]);

        $this->assertCount(2, $this->history);
        $this->assertStringContainsString('file-body-123', (string) $this->history[1]['request']->getBody());
    }

    public function testClientsSharingAHandlerStackEachSendTheirOwnToken(): void
    {
        $seen = [];
        $record = function (RequestInterface $request) use (&$seen): Response {
            $seen[] = [$request->getHeaderLine('Authorization'), $request->getHeaderLine('Asana-Enable')];
            return new Response(200, [], '{"data":{}}');
        };
        $stack = HandlerStack::create(new MockHandler([$record, $record, $record]));
        $config = new AsanaClientConfig(httpOptions: ['handler' => $stack]);

        $alice = AsanaClient::withPAT('ALICE_TOKEN', false, config: $config);
        $bob = AsanaClient::withPAT('BOB_TOKEN', false, config: $config);
        $bob->enableFeatureFlag('bobs_flag');

        $alice->users()->getCurrentUser();
        $bob->users()->getCurrentUser();
        $alice->users()->getCurrentUser();

        $this->assertSame([
            ['Bearer ALICE_TOKEN', ''],
            ['Bearer BOB_TOKEN', 'bobs_flag'],
            ['Bearer ALICE_TOKEN', ''],
        ], $seen);
        $middlewareNames = array_column((new ReflectionProperty(HandlerStack::class, 'stack'))->getValue($stack), 1);
        $this->assertNotContains('asana_auth', $middlewareNames, "the caller's stack must not be modified");
    }

    public function testRetryAfterLongerThanTheCapGivesUpAtOnce(): void
    {
        $client = $this->makeClient([
            self::json(429, ['errors' => [['message' => 'slow down']]], ['Retry-After' => '3600']),
            self::json(200, ['data' => []]),
        ]);

        $start = microtime(true);
        try {
            $client->request('GET', 'tasks/1');
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertSame(3600, $e->getRetryAfter());
        }
        $this->assertLessThan(1, microtime(true) - $start, 'must not sleep');
        $this->assertCount(1, $this->history);
    }

    public function testRetryAfterWithinTheCapIsHonoured(): void
    {
        $client = $this->makeClient(
            [
                self::json(429, [], ['Retry-After' => '2']),
                self::json(200, ['data' => ['gid' => '1']]),
            ],
            ['max_retry_wait' => 2]
        );

        $this->assertSame(['gid' => '1'], $client->requestAsync('GET', 'tasks/1')->wait());
        $this->assertSame(2000, $this->history[1]['options']['delay']);
    }

    public function testBackoffIsCappedByMaxRetryWait(): void
    {
        $client = $this->makeClient(
            [new Response(503), self::json(200, ['data' => []])],
            ['initial_backoff' => 30, 'max_retry_wait' => 1]
        );

        $client->requestAsync('GET', 'tasks/1')->wait();

        $this->assertSame(1000, $this->history[1]['options']['delay']);
    }

    public function testIdleTimeoutIsAppliedToEveryRequest(): void
    {
        $client = $this->makeClient([self::json(200, ['data' => []])], ['idle_timeout' => 45]);

        $client->request('GET', 'tasks/1');

        $options = $this->history[0]['options'];
        $this->assertEquals(45, $options['read_timeout']);
        if (defined('CURLOPT_LOW_SPEED_TIME')) {
            $this->assertSame(45, $options['curl'][constant('CURLOPT_LOW_SPEED_TIME')]);
            $this->assertSame(1, $options['curl'][constant('CURLOPT_LOW_SPEED_LIMIT')]);
        }
    }

    public function testIdleTimeoutCanBeDisabled(): void
    {
        $client = $this->makeClient([self::json(200, ['data' => []])], ['idle_timeout' => 0]);

        $client->request('GET', 'tasks/1');

        $this->assertArrayNotHasKey('read_timeout', $this->history[0]['options']);
        if (defined('CURLOPT_LOW_SPEED_TIME')) {
            $this->assertArrayNotHasKey(constant('CURLOPT_LOW_SPEED_TIME'), $this->history[0]['options']['curl'] ?? []);
        }
    }

    public function testAnEventsSyncToken412IsNotLoggedAsAnError(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('error');
        $logger->expects($this->once())->method('info')->with($this->stringContains('sync token'));
        $config = new AsanaClientConfig(httpOptions: ['handler' => new MockHandler([
            self::json(412, ['errors' => [['message' => 'Sync token invalid or too old']], 'sync' => 'fresh']),
        ])]);
        $client = new AsanaApiClient(fn () => 'token', $logger, config: $config);

        try {
            $client->request('GET', 'events', ['query' => ['resource' => '1']]);
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(412, $e->getCode());
            $this->assertSame('fresh', $e->getResponseData()['sync']);
        }
    }

    public function testOther412sAreStillErrors(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');
        $config = new AsanaClientConfig(httpOptions: ['handler' => new MockHandler([
            self::json(412, ['errors' => [['message' => 'Precondition failed']]]),
        ])]);
        $client = new AsanaApiClient(fn () => 'token', $logger, config: $config);

        $this->expectException(ApiException::class);
        $client->request('PUT', 'tasks/1');
    }
}
