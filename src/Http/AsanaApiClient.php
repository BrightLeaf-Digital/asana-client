<?php

namespace BrightleafDigital\Http;

use BrightleafDigital\Config\AsanaClientConfig;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

class AsanaApiClient implements AsyncHttpClientInterface
{
    /**
     * Default maximum number of retry attempts for rate-limited requests.
     */
    public const DEFAULT_MAX_RETRIES = 3;

    /**
     * Default initial backoff time in seconds for rate limiting.
     */
    public const DEFAULT_INITIAL_BACKOFF = 1;

    /**
     * GuzzleHttp client instance configured for Asana API communication.
     * @var GuzzleClient
     */
    private GuzzleClient $httpClient;

    /**
     * PSR-3 compatible logger instance.
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * Callable that returns the current access token.
     * @var callable
     */
    private $tokenProvider;

    /**
     * Maximum number of retry attempts for rate-limited requests.
     * @var int
     */
    private int $maxRetries;

    /**
     * Initial backoff time in seconds for exponential backoff.
     * @var int
     */
    private int $initialBackoff;

    /**
     * Maximum length for truncated response body in logs.
     * @var int
     */
    private int $maxLogBodyLength;

    /**
     * Asana feature flags to include in every request via the Asana-Enable header.
     * @var string[]
     */
    private array $featureFlags = [];

    /**
     * Asana feature flags to include in every request via the Asana-Disable header.
     * @var string[]
     */
    private array $disabledFeatureFlags = [];

    /**
     * The configuration this client was built from.
     * @var AsanaClientConfig
     */
    private AsanaClientConfig $config;

    /**
     * Creates a new Asana API client instance.
     *
     * Pass an {@see AsanaClientConfig} as $config to control the base URI, timeouts, retries, headers and raw
     * Guzzle options. When $config is given, $maxRetries, $initialBackoff and $maxLogBodyLength are ignored in
     * favour of the config's values; they remain for backward compatibility.
     *
     * @param callable $tokenProvider Callable that returns the current access token
     * @param LoggerInterface|null $logger PSR-3 compatible logger instance
     * @param int $maxRetries Maximum number of retry attempts for rate-limited requests
     * @param int $initialBackoff Initial backoff time in seconds for exponential backoff
     * @param int $maxLogBodyLength Maximum length for truncated response body in logs
     * @param AsanaClientConfig|null $config Full client configuration; overrides the three scalar settings above
     */
    public function __construct(
        callable $tokenProvider,
        ?LoggerInterface $logger = null,
        int $maxRetries = self::DEFAULT_MAX_RETRIES,
        int $initialBackoff = self::DEFAULT_INITIAL_BACKOFF,
        int $maxLogBodyLength = 1000,
        ?AsanaClientConfig $config = null
    ) {
        $config ??= new AsanaClientConfig(
            maxRetries: $maxRetries,
            initialBackoff: $initialBackoff,
            maxLogBodyLength: $maxLogBodyLength
        );

        $this->config = $config;
        $this->tokenProvider = $tokenProvider;
        $this->logger = $logger ?? new NullLogger();
        $this->maxRetries = $config->getMaxRetries();
        $this->initialBackoff = $config->getInitialBackoff();
        $this->maxLogBodyLength = $config->getMaxLogBodyLength();

        $stack = $this->createHandlerStack($config);
        $stack->push(function (callable $handler) {
            return function (RequestInterface $request, array $options) use ($handler) {
                $token = ($this->tokenProvider)();
                $request = $request->withHeader('Authorization', 'Bearer ' . $token);
                if (!empty($this->featureFlags)) {
                    $request = $request->withHeader('Asana-Enable', implode(',', $this->featureFlags));
                }
                if (!empty($this->disabledFeatureFlags)) {
                    $request = $request->withHeader('Asana-Disable', implode(',', $this->disabledFeatureFlags));
                }
                return $handler($request, $options);
            };
        }, 'asana_auth');

        $this->httpClient = new GuzzleClient($this->buildGuzzleOptions($config, $stack));
    }

    /**
     * Create a client from a configuration object.
     *
     * @param callable $tokenProvider Callable that returns the current access token
     * @param AsanaClientConfig $config Client configuration
     * @param LoggerInterface|null $logger PSR-3 compatible logger instance
     * @return self
     */
    public static function fromConfig(
        callable $tokenProvider,
        AsanaClientConfig $config,
        ?LoggerInterface $logger = null
    ): self {
        return new self($tokenProvider, $logger, config: $config);
    }

    /**
     * The configuration this client was built from.
     *
     * Note that setMaxLogBodyLength() changes the live value without changing the returned config.
     */
    public function getConfig(): AsanaClientConfig
    {
        return $this->config;
    }

    /**
     * Build the handler stack: on top of a handler given as the `handler` http option (a HandlerStack is copied,
     * so the caller's stack is never modified; any other callable, such as a MockHandler, is wrapped in Guzzle's
     * default stack), or of Guzzle's default handler otherwise.
     * @param AsanaClientConfig $config
     * @return HandlerStack<callable(RequestInterface, array<mixed>): PromiseInterface<ResponseInterface, mixed>>
     */
    private function createHandlerStack(AsanaClientConfig $config): HandlerStack
    {
        $handler = $config->getHttpOptions()['handler'] ?? null;

        if ($handler instanceof HandlerStack) {
            // Work on a copy: pushing the auth middleware onto the caller's stack would make every client sharing
            // it send the token of the client built last.
            return clone $handler;
        }
        if (is_callable($handler)) {
            return HandlerStack::create($handler);
        }

        return HandlerStack::create();
    }

    /**
     * Translate the config into Guzzle client options.
     * @param AsanaClientConfig $config
     * @param HandlerStack<callable(RequestInterface, array<mixed>): PromiseInterface<ResponseInterface, mixed>> $stack
     * @return array<string, mixed>
     */
    private function buildGuzzleOptions(AsanaClientConfig $config, HandlerStack $stack): array
    {
        $headers = array_merge(
            ['User-Agent' => $config->getUserAgent()],
            $config->getHeaders(),
            ['Accept' => 'application/json']
        );

        $options = [
            RequestOptions::TIMEOUT => $config->getTimeout(),
            RequestOptions::CONNECT_TIMEOUT => $config->getConnectTimeout(),
            RequestOptions::HEADERS => $headers,
        ];

        if ($config->isTcpKeepAliveEnabled() && defined('CURLOPT_TCP_KEEPALIVE')) {
            // Not every libcurl build defines the idle and interval options, so add them only when present.
            $options['curl'] = [constant('CURLOPT_TCP_KEEPALIVE') => 1];
            if (defined('CURLOPT_TCP_KEEPIDLE')) {
                $options['curl'][constant('CURLOPT_TCP_KEEPIDLE')] = 60;
            }
            if (defined('CURLOPT_TCP_KEEPINTVL')) {
                $options['curl'][constant('CURLOPT_TCP_KEEPINTVL')] = 30;
            }
        }

        if ($config->getIdleTimeout() > 0) {
            // Streamed reads (and the stream handler) honour read_timeout; with cURL a transfer slower than one
            // byte per second for the whole window is aborted.
            $options[RequestOptions::READ_TIMEOUT] = (float) $config->getIdleTimeout();
            if (defined('CURLOPT_LOW_SPEED_LIMIT') && defined('CURLOPT_LOW_SPEED_TIME')) {
                $options['curl'] ??= [];
                $options['curl'][constant('CURLOPT_LOW_SPEED_LIMIT')] = 1;
                $options['curl'][constant('CURLOPT_LOW_SPEED_TIME')] = $config->getIdleTimeout();
            }
        }

        $httpOptions = $config->getHttpOptions();
        if (isset($httpOptions['headers']) && is_array($httpOptions['headers'])) {
            $httpOptions['headers'] = array_merge($headers, $httpOptions['headers']);
        }
        if (isset($httpOptions['curl'], $options['curl']) && is_array($httpOptions['curl'])) {
            $httpOptions['curl'] = $httpOptions['curl'] + $options['curl'];
        }

        $options = array_merge($options, $httpOptions);
        $options['base_uri'] = $config->getBaseUri();
        $options['handler'] = $stack;

        return $options;
    }

    /**
     * @inheritDoc
     */
    public function request(
        string $method,
        string $uri,
        array $options = [],
        int $responseType = self::RESPONSE_DATA
    ): array {
        return $this->executeWithRetry($method, $uri, $options, $responseType, 0);
    }

    /**
     * @inheritDoc
     */
    public function requestAsync(
        string $method,
        string $uri,
        array $options = [],
        int $responseType = self::RESPONSE_DATA
    ): PromiseInterface {
        return $this->executeAsyncWithRetry($method, $uri, $options, $responseType, 0, 0);
    }

    /**
     * Execute a request with retry logic for rate limiting and transient failures.
     * @param string $method The HTTP method to use.
     * @param string $uri The URI to make the request to.
     * @param array $options Additional options for the request.
     * @param int $responseType The type of response to return.
     * @param int $retryCount Current retry attempt number.
     * @return array The response data based on the specified response type.
     * @throws ApiException If the request fails.
     * @throws RateLimitException If rate limit is exceeded and all retries are exhausted.
     */
    private function executeWithRetry(
        string $method,
        string $uri,
        array $options,
        int $responseType,
        int $retryCount
    ): array {
        $this->logRequest($method, $uri, $options, $retryCount);

        try {
            $response = $this->httpClient->request($method, $uri, $options);
        } catch (GuzzleException $e) {
            $delay = $this->getRetryDelay($e, $method, $uri, $retryCount);
            if ($delay === null) {
                throw $this->createException($e, $method, $uri, $options, $retryCount);
            }

            sleep($delay);
            return $this->executeWithRetry(
                $method,
                $uri,
                $this->rewindBodyStreams($options),
                $responseType,
                $retryCount + 1
            );
        }

        return $this->buildResult($response, $method, $uri, $options, $responseType);
    }

    /**
     * Asynchronous counterpart of executeWithRetry(). Waits between retries with Guzzle's `delay`
     * option, which the curl multi handler honours without blocking other transfers.
     * @param string $method The HTTP method to use.
     * @param string $uri The URI to make the request to.
     * @param array $options Additional options for the request.
     * @param int $responseType The type of response to return.
     * @param int $retryCount Current retry attempt number.
     * @param int $delaySeconds Seconds to wait before sending.
     * @return PromiseInterface
     */
    private function executeAsyncWithRetry(
        string $method,
        string $uri,
        array $options,
        int $responseType,
        int $retryCount,
        int $delaySeconds
    ): PromiseInterface {
        $this->logRequest($method, $uri, $options, $retryCount);

        $sendOptions = $options;
        if ($delaySeconds > 0) {
            $sendOptions[RequestOptions::DELAY] = $delaySeconds * 1000;
        }

        return $this->httpClient->requestAsync($method, $uri, $sendOptions)->then(
            fn (ResponseInterface $response) => $this->buildResult($response, $method, $uri, $options, $responseType),
            function ($reason) use ($method, $uri, $options, $responseType, $retryCount) {
                if (!$reason instanceof GuzzleException) {
                    throw $reason instanceof Throwable
                        ? $reason
                        : new ApiException('Asynchronous request failed: ' . print_r($reason, true));
                }

                $delay = $this->getRetryDelay($reason, $method, $uri, $retryCount);
                if ($delay === null) {
                    throw $this->createException($reason, $method, $uri, $options, $retryCount);
                }

                return $this->executeAsyncWithRetry(
                    $method,
                    $uri,
                    $this->rewindBodyStreams($options),
                    $responseType,
                    $retryCount + 1,
                    $delay
                );
            }
        );
    }

    /**
     * Log an outgoing request at debug level.
     */
    private function logRequest(string $method, string $uri, array $options, int $retryCount): void
    {
        $this->logger->debug('Making API request', [
            'method' => $method,
            'uri' => $uri,
            'retry_count' => $retryCount,
            'options' => $this->sanitizeOptions($options),
        ]);
    }

    /**
     * Decode a successful response and shape it according to the response type.
     * @param ResponseInterface $response The HTTP response.
     * @param string $method The HTTP method used.
     * @param string $uri The URI of the request.
     * @param array $options The request options.
     * @param int $responseType The response type requested.
     * @return array
     * @throws ApiException If the body is not a JSON object or array.
     */
    private function buildResult(
        ResponseInterface $response,
        string $method,
        string $uri,
        array $options,
        int $responseType
    ): array {
        $rawBody = (string) $response->getBody();
        $decodedBody = json_decode($rawBody, true);

        if (!is_array($decodedBody)) {
            $this->logger->error('Invalid JSON response from Asana API', [
                'method' => $method,
                'uri' => $uri,
                'status_code' => $response->getStatusCode(),
            ]);
            throw new ApiException(
                'Invalid JSON response from Asana API.',
                $response->getStatusCode(),
                ['method' => $method, 'uri' => $uri, 'options' => $this->sanitizeOptions($options)],
                []
            );
        }

        $this->logger->debug('API request successful', [
            'method' => $method,
            'uri' => $uri,
            'status_code' => $response->getStatusCode(),
            'response' => $this->truncateResponseBody($rawBody),
        ]);

        return match ($responseType) {
            self::RESPONSE_FULL => [
                'status' => $response->getStatusCode(),
                'reason' => $response->getReasonPhrase(),
                'headers' => $response->getHeaders(),
                'body' => $decodedBody,
                'raw_body' => $rawBody,
                'request' => [
                    'method' => $method,
                    'uri' => $uri,
                    'options' => $this->sanitizeOptions($options),
                ],
            ],
            self::RESPONSE_NORMAL => $decodedBody,
            default => $decodedBody['data'] ?? $decodedBody,
        };
    }

    /**
     * Decide whether a failed request should be retried, and after how long.
     *
     * Rate-limited requests (429) are retried whatever the method. Idempotent requests are also retried after a
     * 500/502/503/504 response or a connection failure, when the config allows it.
     *
     * @param GuzzleException $e The caught exception.
     * @param string $method The HTTP method used.
     * @param string $uri The URI of the request.
     * @param int $retryCount Retries already made.
     * @return int|null Seconds to wait before retrying, or null to give up.
     */
    private function getRetryDelay(GuzzleException $e, string $method, string $uri, int $retryCount): ?int
    {
        if ($retryCount >= $this->maxRetries) {
            return null;
        }

        $response = method_exists($e, 'getResponse') ? $e->getResponse() : null;
        $statusCode = $response instanceof ResponseInterface ? $response->getStatusCode() : 0;

        $maxWait = $this->config->getMaxRetryWait();

        if ($statusCode === 429) {
            $retryAfter = $this->getRetryAfterSeconds($response, $retryCount);
            $serverAsked = $response->hasHeader('Retry-After');
            if ($maxWait > 0 && $retryAfter > $maxWait) {
                if ($serverAsked) {
                    $this->logger->warning('Rate limit wait exceeds max_retry_wait, not retrying', [
                        'method' => $method,
                        'uri' => $uri,
                        'retry_after_seconds' => $retryAfter,
                        'max_retry_wait' => $maxWait,
                    ]);
                    return null;
                }
                $retryAfter = $maxWait;
            }
            $this->logger->warning('Rate limit exceeded, retrying request', [
                'method' => $method,
                'uri' => $uri,
                'retry_count' => $retryCount + 1,
                'max_retries' => $this->maxRetries,
                'retry_after_seconds' => $retryAfter,
            ]);
            return $retryAfter;
        }

        $transient = $e instanceof ConnectException
            || in_array($statusCode, AsanaClientConfig::RETRYABLE_STATUS_CODES, true);

        if ($transient && $this->config->shouldRetryServerErrors() && $this->config->isIdempotent($method)) {
            $delay = $this->initialBackoff * (2 ** $retryCount);
            if ($maxWait > 0) {
                $delay = min($delay, $maxWait);
            }
            $this->logger->warning('Transient error, retrying request', [
                'method' => $method,
                'uri' => $uri,
                'status_code' => $statusCode,
                'error' => $e->getMessage(),
                'retry_count' => $retryCount + 1,
                'max_retries' => $this->maxRetries,
                'retry_after_seconds' => $delay,
            ]);
            return $delay;
        }

        return null;
    }

    /**
     * Rewind any seekable streams in a multipart or body option so a retried request resends the full payload.
     * @param array $options The request options.
     * @return array The same options.
     */
    private function rewindBodyStreams(array $options): array
    {
        $rewind = static function ($contents): void {
            if (is_resource($contents) && stream_get_meta_data($contents)['seekable']) {
                rewind($contents);
            } elseif ($contents instanceof StreamInterface && $contents->isSeekable()) {
                $contents->rewind();
            }
        };

        foreach ($options['multipart'] ?? [] as $part) {
            if (is_array($part) && array_key_exists('contents', $part)) {
                $rewind($part['contents']);
            }
        }
        if (isset($options['body'])) {
            $rewind($options['body']);
        }

        return $options;
    }

    /**
     * Turn a Guzzle exception that will not be retried into the library's exception, logging it.
     * @param GuzzleException $e The caught exception.
     * @param string $method The HTTP method used.
     * @param string $uri The URI of the request.
     * @param array $options The request options.
     * @param int $retryCount Retries already made.
     * @return ApiException RateLimitException for an exhausted 429, ApiException otherwise.
     */
    private function createException(
        GuzzleException $e,
        string $method,
        string $uri,
        array $options,
        int $retryCount
    ): ApiException {
        $response = method_exists($e, 'getResponse') ? $e->getResponse() : null;
        $response = $response instanceof ResponseInterface ? $response : null;
        $statusCode = $response ? $response->getStatusCode() : 0;

        // If rate limited and out of retries, throw RateLimitException
        if ($statusCode === 429) {
            $retryAfter = $this->getRetryAfterSeconds($response, $retryCount);

            $this->logger->error('Rate limit exceeded, max retries exhausted', [
                'method' => $method,
                'uri' => $uri,
                'retry_count' => $retryCount,
                'max_retries' => $this->maxRetries,
            ]);

            $body = (string) $response->getBody();
            $decoded = json_decode($body, true);
            $details = is_array($decoded) ? $decoded : [];

            return new RateLimitException(
                'Rate limit exceeded. Please retry after ' . $retryAfter . ' seconds.',
                $retryAfter,
                $details,
                $e,
                ['method' => $method, 'uri' => $uri, 'options' => $this->sanitizeOptions($options)]
            );
        }

        // Handle other errors
        $message = $e->getMessage();
        $details = [];

        if ($response) {
            $body = (string) $response->getBody();

            // Try to decode it as JSON (Asana usually returns structured errors)
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $details = $decoded;
            }
            if (is_array($decoded) && isset($decoded['errors'][0]['message'])) {
                if (method_exists($e, 'getRequest')) {
                    $request = $e->getRequest();
                    $requestUri = $request->getUri();
                    $fullUri = $requestUri->getScheme() . '://' . $requestUri->getHost() . $requestUri->getPath() .
                        ($requestUri->getQuery() ? '?' . $requestUri->getQuery() : '');
                    $message = $request->getMethod() . ' ' . $fullUri . PHP_EOL . 'resulted in a ' .
                        $e->getCode() . ' ' . $response->getReasonPhrase() . '  : ' . PHP_EOL;
                }
                $message .= $decoded['errors'][0]['message'] . PHP_EOL . ($decoded['errors'][0]['help'] ?? '');
            } elseif (is_array($decoded) && isset($decoded['detail']) && is_string($decoded['detail'])) {
                // SCIM errors use top-level detail and scimType rather than errors[].
                $message = $decoded['detail'];
            } elseif ($body !== '') {
                // Fall back to the raw body when no recognized error message is present.
                $message = $body;
            }
        }

        if ($statusCode === 412 && isset($details['sync'])) {
            // The events endpoints answer 412 with a fresh sync token both on a stream's first request and when a
            // token has expired. It is part of normal operation (EventStream handles it), not a failure.
            $this->logger->info('Events sync token missing or expired; a new token was returned', [
                'method' => $method,
                'uri' => $uri,
                'status_code' => $statusCode,
            ]);

            return new ApiException(
                $message,
                $e->getCode(),
                ['method' => $method, 'uri' => $uri, 'options' => $this->sanitizeOptions($options)],
                $details,
                $e
            );
        }

        $this->logger->error('API request failed', [
            'method' => $method,
            'uri' => $uri,
            'status_code' => $statusCode,
            'error' => $message,
            'response' => $response ? $this->truncateResponseBody((string) $response->getBody()) : null,
        ]);

        return new ApiException(
            $message,
            $e->getCode(),
            ['method' => $method, 'uri' => $uri, 'options' => $this->sanitizeOptions($options)],
            $details,
            $e
        );
    }

    /**
     * Get the number of seconds to wait before retrying based on the Retry-After header
     * or calculate using exponential backoff.
     * @param ResponseInterface|null $response The HTTP response.
     * @param int $retryCount Retries already made, used for the exponential fallback.
     * @return int The number of seconds to wait before retrying.
     */
    private function getRetryAfterSeconds(?ResponseInterface $response, int $retryCount = 0): int
    {
        if ($response && $response->hasHeader('Retry-After')) {
            $retryAfter = $response->getHeaderLine('Retry-After');

            // Retry-After can be either a number of seconds or an HTTP-date
            if (is_numeric($retryAfter)) {
                return max(1, (int) $retryAfter);
            }

            // Try to parse as HTTP-date
            $timestamp = strtotime($retryAfter);
            if ($timestamp !== false) {
                $seconds = $timestamp - time();
                return max(1, $seconds);
            }
        }

        // Fall back to exponential backoff
        return $this->initialBackoff * (2 ** $retryCount);
    }

    /**
     * Truncate the response body for logging purposes.
     * @param string $body The response body.
     * @return string The truncated body.
     */
    private function truncateResponseBody(string $body): string
    {
        $limit = $this->maxLogBodyLength;

        if (strlen($body) <= $limit) {
            return $body;
        }

        return substr($body, 0, $limit) . '... [truncated]';
    }

    /**
     * Sanitize request options for logging by removing sensitive information.
     * @param array $options The request options to sanitize.
     * @return array The sanitized options.
     */
    private function sanitizeOptions(array $options): array
    {
        $sanitized = $options;

        // Remove Authorization header if present
        if (isset($sanitized['headers']['Authorization'])) {
            $sanitized['headers']['Authorization'] = '[REDACTED]';
        }

        // Truncate large request bodies if present
        if (isset($sanitized['body']) && is_string($sanitized['body'])) {
            $sanitized['body'] = $this->truncateResponseBody($sanitized['body']);
        }

        if (isset($sanitized['json'])) {
            $jsonString = json_encode($sanitized['json']);
            if (strlen($jsonString) > $this->maxLogBodyLength) {
                $sanitized['json'] = '[TRUNCATED LARGE JSON DATA]';
            }
        }

        return $sanitized;
    }

    /**
     * @inheritDoc
     */
    public function enableFeatureFlag(string $flag): static
    {
        $this->disabledFeatureFlags = array_values(
            array_filter($this->disabledFeatureFlags, fn ($disabled) => $disabled !== $flag)
        );
        if (!in_array($flag, $this->featureFlags, true)) {
            $this->featureFlags[] = $flag;
        }
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function disableFeatureFlag(string $flag): static
    {
        $this->featureFlags = array_values(
            array_filter($this->featureFlags, fn ($enabled) => $enabled !== $flag)
        );
        if (!in_array($flag, $this->disabledFeatureFlags, true)) {
            $this->disabledFeatureFlags[] = $flag;
        }
        return $this;
    }

    /**
     * Get the configured logger instance.
     * @return LoggerInterface The logger instance.
     */
    public function getLogger(): LoggerInterface
    {
        return $this->logger;
    }

    /**
     * Set a new logger instance.
     * @param LoggerInterface $logger The new logger instance.
     * @return self
     */
    public function setLogger(LoggerInterface $logger): self
    {
        $this->logger = $logger;
        return $this;
    }

    /**
     * Get the maximum length for response body truncation in logs.
     * @return int
     */
    public function getMaxLogBodyLength(): int
    {
        return $this->maxLogBodyLength;
    }

    /**
     * Set the maximum length for response body truncation in logs.
     * @param int $length
     * @return self
     */
    public function setMaxLogBodyLength(int $length): self
    {
        $this->maxLogBodyLength = $length;
        return $this;
    }
}
