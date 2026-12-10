<?php

namespace BrightleafDigital\Http;

use GuzzleHttp\Promise\PromiseInterface;

/**
 * An HTTP client that can also send requests without blocking.
 *
 * Kept separate from {@see HttpClientInterface} so that existing custom implementations of that
 * interface keep working; {@see AsanaApiClient} implements both.
 */
interface AsyncHttpClientInterface extends HttpClientInterface
{
    /**
     * Send a request asynchronously.
     *
     * The returned promise resolves to exactly what {@see HttpClientInterface::request()} would return for the
     * same arguments, and is rejected with the same exceptions (ApiException, RateLimitException). Rate-limit
     * and transient-error retries happen inside the promise chain, without blocking other in-flight requests.
     *
     * @param string $method The HTTP method to use (e.g., 'GET', 'POST', etc.).
     * @param string $uri The URI to make the request to.
     * @param array $options Additional options for the request.
     * @param int $responseType The type of response to return.
     *
     * @return PromiseInterface Promise resolving to the response array.
     */
    public function requestAsync(
        string $method,
        string $uri,
        array $options = [],
        int $responseType = self::RESPONSE_DATA
    ): PromiseInterface;
}
