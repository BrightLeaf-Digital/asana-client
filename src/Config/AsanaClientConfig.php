<?php

namespace BrightleafDigital\Config;

use InvalidArgumentException;

/**
 * Immutable configuration for the Asana HTTP client.
 *
 * Holds every tunable that used to be hard-coded in {@see \BrightleafDigital\Http\AsanaApiClient}:
 * the base URI, timeouts, retry behaviour, logging limits, default headers and raw Guzzle options.
 *
 * Build one with the constructor (named arguments), {@see self::fromArray()} or the `with*()` methods,
 * each of which returns a modified copy:
 *
 * ```php
 * $config = new AsanaClientConfig(timeout: 60, maxRetries: 5);
 * $config = AsanaClientConfig::fromArray(['timeout' => 60, 'max_retries' => 5]);
 * $config = (new AsanaClientConfig())->withTimeout(60)->withMaxRetries(5);
 *
 * $client = AsanaClient::withPAT($pat, config: $config);
 * ```
 */
final class AsanaClientConfig
{
    public const DEFAULT_BASE_URI = 'https://app.asana.com/api/1.0/';
    public const DEFAULT_TIMEOUT = 0.0;
    public const DEFAULT_CONNECT_TIMEOUT = 10.0;
    public const DEFAULT_MAX_RETRIES = 3;
    public const DEFAULT_INITIAL_BACKOFF = 1;
    public const DEFAULT_MAX_LOG_BODY_LENGTH = 1000;
    public const DEFAULT_MAX_RETRY_WAIT = 60;
    public const DEFAULT_IDLE_TIMEOUT = 120;

    /**
     * HTTP status codes treated as transient server failures when retryServerErrors is on.
     */
    public const RETRYABLE_STATUS_CODES = [500, 502, 503, 504];

    /**
     * HTTP methods that are safe to repeat after a server error or a dropped connection.
     * POST is deliberately absent: repeating it could create a resource twice.
     */
    public const IDEMPOTENT_METHODS = ['GET', 'HEAD', 'OPTIONS', 'PUT', 'DELETE'];

    private string $baseUri;
    private float $timeout;
    private float $connectTimeout;
    private int $maxRetries;
    private int $initialBackoff;
    private bool $retryServerErrors;
    private int $maxLogBodyLength;
    private ?string $userAgent;
    private bool $tcpKeepAlive;
    /** @var array<string, string> */
    private array $headers;
    /** @var array<string, mixed> */
    private array $httpOptions;
    private int $maxRetryWait;
    private int $idleTimeout;

    /**
     * @param string $baseUri Base URI of the Asana API. Must use https and end in a slash once normalised.
     * @param float $timeout Total request timeout in seconds. 0 means no limit (Guzzle's default), which keeps
     *                       large attachment uploads and exports from being cut off; $idleTimeout still stops a
     *                       request that has stalled.
     * @param float $connectTimeout Seconds to wait while establishing the connection. 0 means no limit.
     * @param int $maxRetries Retries after a 429 response, and after a transient failure of an idempotent request
     *                        when $retryServerErrors is true.
     * @param int $initialBackoff Seconds before the first retry when the server gives no Retry-After header.
     *                            Doubles on each further attempt.
     * @param bool $retryServerErrors Retry idempotent requests (GET, HEAD, OPTIONS, PUT, DELETE) that fail with a
     *                                500, 502, 503 or 504 response or a connection error.
     * @param int $maxLogBodyLength Maximum number of response-body characters written to the logger.
     * @param string|null $userAgent User-Agent header. Null uses "brightleaf-digital/asana-client PHP/x.y.z".
     * @param bool $tcpKeepAlive Enable TCP keep-alive on the cURL handler so connections are reused between
     *                           requests. Ignored when the cURL extension is not loaded.
     * @param array<string, string> $headers Extra headers sent with every request. Authorization is always
     *                                       set from the token provider, and Accept is always application/json.
     * @param array<string, mixed> $httpOptions Raw Guzzle request options (proxy, verify, cert, ...) merged into
     *                                          the client. They override the options derived from this config,
     *                                          except base_uri. A `handler` option becomes the base of the
     *                                          client's handler stack: a HandlerStack is copied and the auth
     *                                          middleware pushed onto the copy, so one stack can be shared by
     *                                          several clients; any other callable (e.g. a MockHandler in tests)
     *                                          is wrapped in Guzzle's default stack first.
     * @param int $maxRetryWait Longest wait, in seconds, before a retry. When Asana asks for a longer wait in
     *                          Retry-After, the request is not retried and a RateLimitException carrying the
     *                          requested wait is thrown at once; computed backoff is capped at this value. 0 means
     *                          no cap.
     * @param int $idleTimeout Abort a request when no data has been sent or received for this many seconds, so a
     *                         stalled connection cannot hang forever while uploads and downloads of any length
     *                         that keep moving still complete. Applies to the cURL handler (and to streamed
     *                         reads). 0 disables it.
     */
    public function __construct(
        string $baseUri = self::DEFAULT_BASE_URI,
        float $timeout = self::DEFAULT_TIMEOUT,
        float $connectTimeout = self::DEFAULT_CONNECT_TIMEOUT,
        int $maxRetries = self::DEFAULT_MAX_RETRIES,
        int $initialBackoff = self::DEFAULT_INITIAL_BACKOFF,
        bool $retryServerErrors = true,
        int $maxLogBodyLength = self::DEFAULT_MAX_LOG_BODY_LENGTH,
        ?string $userAgent = null,
        bool $tcpKeepAlive = true,
        array $headers = [],
        array $httpOptions = [],
        int $maxRetryWait = self::DEFAULT_MAX_RETRY_WAIT,
        int $idleTimeout = self::DEFAULT_IDLE_TIMEOUT
    ) {
        $this->baseUri = self::normalizeBaseUri($baseUri);
        $this->timeout = self::nonNegativeFloat($timeout, 'timeout');
        $this->connectTimeout = self::nonNegativeFloat($connectTimeout, 'connect_timeout');
        $this->maxRetries = self::nonNegativeInt($maxRetries, 'max_retries');
        $this->initialBackoff = self::nonNegativeInt($initialBackoff, 'initial_backoff');
        $this->retryServerErrors = $retryServerErrors;
        $this->maxLogBodyLength = self::nonNegativeInt($maxLogBodyLength, 'max_log_body_length');
        $this->userAgent = $userAgent;
        $this->tcpKeepAlive = $tcpKeepAlive;
        $this->headers = $headers;
        $this->httpOptions = $httpOptions;
        $this->maxRetryWait = self::nonNegativeInt($maxRetryWait, 'max_retry_wait');
        $this->idleTimeout = self::nonNegativeInt($idleTimeout, 'idle_timeout');
    }

    /**
     * Build a config from a snake_case options array.
     *
     * Recognised keys: base_uri, timeout, connect_timeout, max_retries, initial_backoff, retry_server_errors,
     * max_log_body_length, user_agent, tcp_keep_alive, headers, http_options, max_retry_wait, idle_timeout.
     *
     * @param array<string, mixed> $options
     * @return self
     * @throws InvalidArgumentException If an unknown key is given or a value is out of range.
     */
    public static function fromArray(array $options): self
    {
        $known = [
            'base_uri', 'timeout', 'connect_timeout', 'max_retries', 'initial_backoff', 'retry_server_errors',
            'max_log_body_length', 'user_agent', 'tcp_keep_alive', 'headers', 'http_options', 'max_retry_wait',
            'idle_timeout',
        ];
        $unknown = array_diff(array_keys($options), $known);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown Asana client config option(s): ' . implode(', ', $unknown));
        }

        return new self(
            (string) ($options['base_uri'] ?? self::DEFAULT_BASE_URI),
            (float) ($options['timeout'] ?? self::DEFAULT_TIMEOUT),
            (float) ($options['connect_timeout'] ?? self::DEFAULT_CONNECT_TIMEOUT),
            (int) ($options['max_retries'] ?? self::DEFAULT_MAX_RETRIES),
            (int) ($options['initial_backoff'] ?? self::DEFAULT_INITIAL_BACKOFF),
            (bool) ($options['retry_server_errors'] ?? true),
            (int) ($options['max_log_body_length'] ?? self::DEFAULT_MAX_LOG_BODY_LENGTH),
            isset($options['user_agent']) ? (string) $options['user_agent'] : null,
            (bool) ($options['tcp_keep_alive'] ?? true),
            (array) ($options['headers'] ?? []),
            (array) ($options['http_options'] ?? []),
            (int) ($options['max_retry_wait'] ?? self::DEFAULT_MAX_RETRY_WAIT),
            (int) ($options['idle_timeout'] ?? self::DEFAULT_IDLE_TIMEOUT)
        );
    }

    /**
     * Export the config as a snake_case array accepted by {@see self::fromArray()}.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'base_uri' => $this->baseUri,
            'timeout' => $this->timeout,
            'connect_timeout' => $this->connectTimeout,
            'max_retries' => $this->maxRetries,
            'initial_backoff' => $this->initialBackoff,
            'retry_server_errors' => $this->retryServerErrors,
            'max_log_body_length' => $this->maxLogBodyLength,
            'user_agent' => $this->userAgent,
            'tcp_keep_alive' => $this->tcpKeepAlive,
            'headers' => $this->headers,
            'http_options' => $this->httpOptions,
            'max_retry_wait' => $this->maxRetryWait,
            'idle_timeout' => $this->idleTimeout,
        ];
    }

    public function getBaseUri(): string
    {
        return $this->baseUri;
    }

    public function getTimeout(): float
    {
        return $this->timeout;
    }

    public function getConnectTimeout(): float
    {
        return $this->connectTimeout;
    }

    public function getMaxRetries(): int
    {
        return $this->maxRetries;
    }

    public function getInitialBackoff(): int
    {
        return $this->initialBackoff;
    }

    public function shouldRetryServerErrors(): bool
    {
        return $this->retryServerErrors;
    }

    public function getMaxLogBodyLength(): int
    {
        return $this->maxLogBodyLength;
    }

    /**
     * The User-Agent header to send: the configured value, or the library default.
     */
    public function getUserAgent(): string
    {
        return $this->userAgent ?? 'brightleaf-digital/asana-client PHP/' . PHP_VERSION;
    }

    public function isTcpKeepAliveEnabled(): bool
    {
        return $this->tcpKeepAlive;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * @return array<string, mixed>
     */
    public function getHttpOptions(): array
    {
        return $this->httpOptions;
    }

    /**
     * Longest wait before a retry, in seconds; 0 means no cap.
     */
    public function getMaxRetryWait(): int
    {
        return $this->maxRetryWait;
    }

    /**
     * Seconds without any data transferred after which a request is aborted; 0 means never.
     */
    public function getIdleTimeout(): int
    {
        return $this->idleTimeout;
    }

    public function withMaxRetryWait(int $seconds): self
    {
        return $this->with('max_retry_wait', $seconds);
    }

    public function withIdleTimeout(int $seconds): self
    {
        return $this->with('idle_timeout', $seconds);
    }

    public function withBaseUri(string $baseUri): self
    {
        return $this->with('base_uri', $baseUri);
    }

    public function withTimeout(float $seconds): self
    {
        return $this->with('timeout', $seconds);
    }

    public function withConnectTimeout(float $seconds): self
    {
        return $this->with('connect_timeout', $seconds);
    }

    public function withMaxRetries(int $maxRetries): self
    {
        return $this->with('max_retries', $maxRetries);
    }

    public function withInitialBackoff(int $seconds): self
    {
        return $this->with('initial_backoff', $seconds);
    }

    public function withRetryServerErrors(bool $retry): self
    {
        return $this->with('retry_server_errors', $retry);
    }

    public function withMaxLogBodyLength(int $length): self
    {
        return $this->with('max_log_body_length', $length);
    }

    public function withUserAgent(?string $userAgent): self
    {
        return $this->with('user_agent', $userAgent);
    }

    public function withTcpKeepAlive(bool $enabled): self
    {
        return $this->with('tcp_keep_alive', $enabled);
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        return $this->with('headers', $headers);
    }

    /**
     * @param array<string, mixed> $httpOptions
     */
    public function withHttpOptions(array $httpOptions): self
    {
        return $this->with('http_options', $httpOptions);
    }

    /**
     * Whether a failed request with this method may be repeated after a transient failure.
     */
    public function isIdempotent(string $method): bool
    {
        return in_array(strtoupper($method), self::IDEMPOTENT_METHODS, true);
    }

    private function with(string $key, mixed $value): self
    {
        $options = $this->toArray();
        $options[$key] = $value;
        return self::fromArray($options);
    }

    private static function normalizeBaseUri(string $baseUri): string
    {
        $baseUri = trim($baseUri);
        if (!is_string(parse_url($baseUri, PHP_URL_HOST))) {
            throw new InvalidArgumentException('base_uri must be an absolute URL, got "' . $baseUri . '".');
        }
        if (strtolower((string) parse_url($baseUri, PHP_URL_SCHEME)) !== 'https') {
            throw new InvalidArgumentException('base_uri must use https so the access token is never sent in clear.');
        }
        return rtrim($baseUri, '/') . '/';
    }

    private static function nonNegativeFloat(float $value, string $name): float
    {
        if ($value < 0) {
            throw new InvalidArgumentException("$name must not be negative.");
        }
        return $value;
    }

    private static function nonNegativeInt(int $value, string $name): int
    {
        if ($value < 0) {
            throw new InvalidArgumentException("$name must not be negative.");
        }
        return $value;
    }
}
