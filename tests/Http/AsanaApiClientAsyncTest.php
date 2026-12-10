<?php

namespace BrightleafDigital\Tests\Http;

use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Http\AsyncHttpClientInterface;
use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Tests\Support\MockAsana;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class AsanaApiClientAsyncTest extends TestCase
{
    public function testImplementsAsyncInterface(): void
    {
        $this->assertInstanceOf(AsyncHttpClientInterface::class, (new MockAsana())->client);
    }

    public function testRequestAsyncResolvesWithShapedResponse(): void
    {
        $mock = new MockAsana([
            MockAsana::json(200, ['data' => ['gid' => '1'], 'next_page' => null]),
            MockAsana::json(200, ['data' => ['gid' => '2']]),
            MockAsana::json(200, ['data' => ['gid' => '3']]),
        ]);

        $promises = [
            'data' => $mock->client->requestAsync('GET', 'tasks/1'),
            'normal' => $mock->client->requestAsync('GET', 'tasks/2', [], HttpClientInterface::RESPONSE_NORMAL),
            'full' => $mock->client->requestAsync('GET', 'tasks/3', [], HttpClientInterface::RESPONSE_FULL),
        ];
        $this->assertContainsOnlyInstancesOf(PromiseInterface::class, $promises);

        $results = Utils::unwrap($promises);

        $this->assertSame(['gid' => '1'], $results['data']);
        $this->assertSame(['data' => ['gid' => '2']], $results['normal']);
        $this->assertSame(200, $results['full']['status']);
        $this->assertSame(['data' => ['gid' => '3']], $results['full']['body']);
        $this->assertSame('Bearer test-token', $mock->history[0]['request']->getHeaderLine('Authorization'));
    }

    public function testRequestAsyncRetriesServerErrorsWithDelayOption(): void
    {
        $mock = new MockAsana(
            [new Response(503), MockAsana::json(200, ['data' => ['gid' => '1']])],
            ['initial_backoff' => 1]
        );

        $result = $mock->client->requestAsync('GET', 'tasks/1')->wait();

        $this->assertSame(['gid' => '1'], $result);
        $this->assertCount(2, $mock->history);
        $this->assertArrayNotHasKey('delay', $mock->history[0]['options']);
        $this->assertSame(1000, $mock->history[1]['options']['delay']);
    }

    public function testRequestAsyncRejectsWithApiException(): void
    {
        $mock = new MockAsana([MockAsana::json(403, ['errors' => [['message' => 'Forbidden here']]])]);

        $promise = $mock->client->requestAsync('GET', 'tasks/1');

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Forbidden here');
        $promise->wait();
    }

    public function testRequestAsyncRejectsWithRateLimitExceptionWhenRetriesExhausted(): void
    {
        $mock = new MockAsana(
            [MockAsana::json(429, ['errors' => [['message' => 'slow']]], ['Retry-After' => '17'])],
            ['max_retries' => 0]
        );

        try {
            $mock->client->requestAsync('GET', 'tasks/1')->wait();
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertSame(17, $e->getRetryAfter());
        }
    }

    public function testRequestAsyncRejectsOnInvalidJson(): void
    {
        $mock = new MockAsana([new Response(200, [], 'not json')]);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Invalid JSON response');
        $mock->client->requestAsync('GET', 'tasks/1')->wait();
    }

    public function testFeatureFlagsApplyToAsyncRequests(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => []])]);
        $mock->client->enableFeatureFlag('flag_a');
        $mock->client->disableFeatureFlag('flag_b');

        $mock->client->requestAsync('GET', 'tasks')->wait();

        $this->assertSame('flag_a', $mock->history[0]['request']->getHeaderLine('Asana-Enable'));
        $this->assertSame('flag_b', $mock->history[0]['request']->getHeaderLine('Asana-Disable'));
    }
}
