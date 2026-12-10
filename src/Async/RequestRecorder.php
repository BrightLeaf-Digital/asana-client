<?php

namespace BrightleafDigital\Async;

use BrightleafDigital\Http\HttpClientInterface;

/**
 * HTTP client stand-in that records requests instead of sending them.
 *
 * {@see AsyncServiceProxy} runs a service method against this recorder to learn which request the
 * method would make (after its own validation and parameter handling), then sends that request
 * asynchronously through the real client.
 *
 * @internal
 */
final class RequestRecorder implements HttpClientInterface
{
    /**
     * @var list<array{method: string, uri: string, options: array, responseType: int}>
     */
    private array $requests = [];

    /**
     * Record the request and return an empty result.
     */
    public function request(
        string $method,
        string $uri,
        array $options = [],
        int $responseType = self::RESPONSE_DATA
    ): array {
        $this->requests[] = [
            'method' => $method,
            'uri' => $uri,
            'options' => $options,
            'responseType' => $responseType,
        ];
        return [];
    }

    /**
     * @return list<array{method: string, uri: string, options: array, responseType: int}>
     */
    public function getRequests(): array
    {
        return $this->requests;
    }

    /**
     * Feature flags live on the real client, which sends the request.
     */
    public function enableFeatureFlag(string $flag): static
    {
        return $this;
    }

    /**
     * Feature flags live on the real client, which sends the request.
     */
    public function disableFeatureFlag(string $flag): static
    {
        return $this;
    }
}
