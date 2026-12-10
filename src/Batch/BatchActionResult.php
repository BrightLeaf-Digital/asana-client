<?php

namespace BrightleafDigital\Batch;

use BrightleafDigital\Exceptions\ApiException;

/**
 * The outcome of one action in a batch request.
 *
 * Asana answers a batch with one `{status_code, headers, body}` entry per action. A batch can succeed as a whole
 * while single actions fail, so check {@see self::isSuccessful()} (or call {@see self::throwIfFailed()}) before
 * using {@see self::getData()}.
 */
final class BatchActionResult
{
    private int $statusCode;
    private array $headers;
    private array $body;
    private array $action;

    /**
     * @param int $statusCode HTTP status code of the action.
     * @param array $headers Response headers of the action.
     * @param array $body Decoded response body of the action.
     * @param array $action The action as it was sent (method, relative_path, data, options).
     */
    public function __construct(int $statusCode, array $headers, array $body, array $action = [])
    {
        $this->statusCode = $statusCode;
        $this->headers = $headers;
        $this->body = $body;
        $this->action = $action;
    }

    /**
     * Build a result from one entry of the batch response.
     *
     * @param array $result Entry with status_code, headers and body.
     * @param array $action The action the entry answers.
     */
    public static function fromResponse(array $result, array $action = []): self
    {
        $body = $result['body'] ?? [];
        if (is_string($body)) {
            $decoded = json_decode($body, true);
            $body = is_array($decoded) ? $decoded : ['raw' => $body];
        }

        return new self(
            (int) ($result['status_code'] ?? 0),
            is_array($result['headers'] ?? null) ? $result['headers'] : [],
            is_array($body) ? $body : [],
            $action
        );
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * The complete decoded body of the action's response.
     */
    public function getBody(): array
    {
        return $this->body;
    }

    /**
     * The action this result answers.
     */
    public function getAction(): array
    {
        return $this->action;
    }

    /**
     * Whether the action returned a 2xx status.
     */
    public function isSuccessful(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }

    /**
     * The `data` member of the body (the resource or list), or the whole body when there is none.
     *
     * @return mixed
     */
    public function getData(): mixed
    {
        return array_key_exists('data', $this->body) ? $this->body['data'] : $this->body;
    }

    /**
     * The `next_page` member of the body, for collection actions.
     */
    public function getNextPage(): ?array
    {
        return isset($this->body['next_page']) && is_array($this->body['next_page'])
            ? $this->body['next_page']
            : null;
    }

    /**
     * The `errors` list of a failed action, empty when there is none.
     */
    public function getErrors(): array
    {
        return isset($this->body['errors']) && is_array($this->body['errors']) ? $this->body['errors'] : [];
    }

    /**
     * The first error message of a failed action, or null.
     */
    public function getErrorMessage(): ?string
    {
        $message = $this->getErrors()[0]['message'] ?? null;
        return is_string($message) ? $message : null;
    }

    /**
     * Throw an ApiException when the action failed.
     *
     * @return $this
     * @throws ApiException
     */
    public function throwIfFailed(): self
    {
        if (!$this->isSuccessful()) {
            throw new ApiException(
                sprintf(
                    'Batch action %s %s failed with status %d: %s',
                    strtoupper((string) ($this->action['method'] ?? '')),
                    (string) ($this->action['relative_path'] ?? ''),
                    $this->statusCode,
                    $this->getErrorMessage() ?? 'no error message'
                ),
                $this->statusCode,
                $this->action,
                $this->body
            );
        }
        return $this;
    }
}
