<?php

namespace BrightleafDigital\Tests\Support;

use BrightleafDigital\Config\AsanaClientConfig;
use BrightleafDigital\Http\AsanaApiClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * A real AsanaApiClient whose transport is a Guzzle MockHandler, plus a record of what was sent.
 */
final class MockAsana
{
    public AsanaApiClient $client;

    /** @var list<array{request: RequestInterface, options: array}> */
    public array $history = [];

    /**
     * @param list<mixed> $queue Responses or exceptions, in the order requests will receive them.
     */
    public function __construct(array $queue = [], array $configOptions = [])
    {
        $mock = new MockHandler($queue);
        $handler = function (RequestInterface $request, array $options) use ($mock) {
            $this->history[] = ['request' => $request, 'options' => $options];
            return $mock($request, $options);
        };

        $this->client = new AsanaApiClient(
            fn () => 'test-token',
            config: AsanaClientConfig::fromArray(
                ['http_options' => ['handler' => $handler]] + $configOptions + ['initial_backoff' => 0]
            )
        );
    }

    public static function json(int $status, array $body, array $headers = []): Response
    {
        return new Response($status, $headers + ['Content-Type' => 'application/json'], json_encode($body));
    }

    /**
     * Query parameters of the n-th request sent.
     */
    public function query(int $index): array
    {
        parse_str($this->history[$index]['request']->getUri()->getQuery(), $query);
        return $query;
    }

    /**
     * Path of the n-th request sent, relative to the API root.
     */
    public function path(int $index): string
    {
        return substr($this->history[$index]['request']->getUri()->getPath(), strlen('/api/1.0/'));
    }

    /**
     * Decoded JSON body of the n-th request sent.
     */
    public function body(int $index): array
    {
        return json_decode((string) $this->history[$index]['request']->getBody(), true) ?? [];
    }
}
