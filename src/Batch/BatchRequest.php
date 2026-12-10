<?php

namespace BrightleafDigital\Batch;

use BrightleafDigital\Api\BatchApiService;
use BrightleafDigital\Exceptions\BatchException;
use BrightleafDigital\Exceptions\ValidationException;
use Countable;
use Throwable;

/**
 * Collects API calls and sends them through Asana's batch endpoint.
 *
 * Asana accepts at most 10 actions per batch call; this builder takes any number and splits them into as many
 * calls as needed. Results come back keyed by the key each action was given (its position by default):
 *
 * ```php
 * $batch = $client->batch()->builder();
 * $batch->get('/tasks/123', ['opt_fields' => 'name,completed'], key: 'task');
 * $batch->get('/projects/456', key: 'project');
 * $batch->put('/tasks/789', ['completed' => true], key: 'complete');
 *
 * $results = $batch->execute();
 * if ($results['task']->isSuccessful()) {
 *     echo $results['task']->getData()['name'];
 * }
 * ```
 *
 * For GET actions, query parameters (filters such as `workspace` or `assignee`) go in the data array, as Asana's
 * batch endpoint expects. Output and pagination options belong in the action's options (`fields`, `expand`,
 * `limit`, `offset`); for convenience, `opt_fields` and `opt_expand` given in data (for any method) and `limit` and
 * `offset` given in a GET's data are moved there, and `opt_pretty` is dropped since Asana only accepts it on the
 * batch call itself.
 */
final class BatchRequest implements Countable
{
    /**
     * Maximum number of actions Asana accepts in one batch call.
     */
    public const MAX_ACTIONS_PER_CALL = 10;

    private const METHODS = ['get', 'post', 'put', 'delete', 'patch', 'head'];

    private BatchApiService $service;

    /**
     * @var array<string|int, array> Actions keyed by their result key, in the order added.
     */
    private array $actions = [];

    public function __construct(BatchApiService $service)
    {
        $this->service = $service;
    }

    /**
     * Add an action.
     *
     * @param string $method HTTP method (get, post, put, delete...), any case.
     * @param string $relativePath API path relative to the API root, e.g. '/tasks/123' or 'tasks/123'.
     * @param array $data Request body for post/put/patch, query parameters for get.
     * @param array $options Batch action options: limit (int), offset (string), fields (string[] or
     *                       comma-separated string), expand (string[]).
     * @param string|int|null $key Key for the result in execute()'s return value. Defaults to the next index.
     * @return string|int The key the result will have.
     * @throws ValidationException If the method or path is invalid or the key is already used.
     */
    public function add(
        string $method,
        string $relativePath,
        array $data = [],
        array $options = [],
        string|int|null $key = null
    ): string|int {
        $method = strtolower(trim($method));
        if (!in_array($method, self::METHODS, true)) {
            throw new ValidationException(sprintf('Unsupported batch action method "%s".', $method));
        }

        $relativePath = trim($relativePath);
        if ($relativePath === '' || $relativePath === '/') {
            throw new ValidationException('Batch action relative_path must not be empty.');
        }
        if (preg_match('#^https?://#i', $relativePath)) {
            throw new ValidationException('Batch action relative_path must be relative to the API root.');
        }

        $key ??= $this->nextIndex();
        if (array_key_exists($key, $this->actions)) {
            throw new ValidationException(sprintf('Batch action key "%s" is already used.', (string) $key));
        }

        [$data, $options] = $this->normalizeOptions($method, $data, $options);

        $action = [
            'method' => $method,
            'relative_path' => '/' . ltrim($relativePath, '/'),
        ];
        if ($data !== []) {
            $action['data'] = $data;
        }
        if ($options !== []) {
            $action['options'] = $options;
        }

        $this->actions[$key] = $action;
        return $key;
    }

    /**
     * Add a GET action.
     *
     * @param string $relativePath e.g. '/tasks/123'.
     * @param array $query Query parameters (filters; opt_fields, limit and offset are moved to options).
     * @param array $options Batch action options: limit, offset, fields, expand.
     * @param string|int|null $key Result key.
     * @return string|int
     * @throws ValidationException
     */
    public function get(
        string $relativePath,
        array $query = [],
        array $options = [],
        string|int|null $key = null
    ): string|int {
        return $this->add('get', $relativePath, $query, $options, $key);
    }

    /**
     * Add a POST action.
     *
     * @param string $relativePath e.g. '/tasks'.
     * @param array $data Request body (the contents of `data`).
     * @param array $options Batch action options.
     * @param string|int|null $key Result key.
     * @return string|int
     * @throws ValidationException
     */
    public function post(
        string $relativePath,
        array $data = [],
        array $options = [],
        string|int|null $key = null
    ): string|int {
        return $this->add('post', $relativePath, $data, $options, $key);
    }

    /**
     * Add a PUT action.
     *
     * @param string $relativePath e.g. '/tasks/123'.
     * @param array $data Fields to update.
     * @param array $options Batch action options.
     * @param string|int|null $key Result key.
     * @return string|int
     * @throws ValidationException
     */
    public function put(
        string $relativePath,
        array $data = [],
        array $options = [],
        string|int|null $key = null
    ): string|int {
        return $this->add('put', $relativePath, $data, $options, $key);
    }

    /**
     * Add a DELETE action.
     *
     * @param string $relativePath e.g. '/tasks/123'.
     * @param string|int|null $key Result key.
     * @return string|int
     * @throws ValidationException
     */
    public function delete(string $relativePath, string|int|null $key = null): string|int
    {
        return $this->add('delete', $relativePath, [], [], $key);
    }

    /**
     * Number of actions added.
     */
    public function count(): int
    {
        return count($this->actions);
    }

    /**
     * The actions added so far, keyed by result key.
     *
     * @return array<string|int, array>
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * Remove every action.
     *
     * @return $this
     */
    public function clear(): self
    {
        $this->actions = [];
        return $this;
    }

    /**
     * Send the actions, 10 per batch call, and return one result per action.
     *
     * The builder is left unchanged, so it can be executed again; call clear() to reuse it for other actions.
     *
     * @param array $options Query options for the batch calls themselves (opt_pretty...).
     * More than 10 actions are sent as several calls, one after another, so the batch is not atomic: actions of
     * earlier calls have run even if a later call fails. That failure is thrown as a BatchException carrying the
     * results so far and the keys of the failed and unsent actions.
     *
     * @return array<string|int, BatchActionResult> Results keyed like the actions.
     * @throws ValidationException If no actions were added.
     * @throws BatchException If a batch call as a whole fails, for any reason: getCause() is the ApiException or
     *                        RateLimitException, or e.g. a TokenInvalidException when no valid token was available.
     *                        Failures of single actions are reported in their results instead.
     */
    public function execute(array $options = []): array
    {
        if ($this->actions === []) {
            throw new ValidationException('Add at least one action before executing a batch request.');
        }

        $results = [];
        $chunks = array_chunk($this->actions, self::MAX_ACTIONS_PER_CALL, true);
        foreach ($chunks as $index => $chunk) {
            $keys = array_keys($chunk);
            $actions = array_values($chunk);
            try {
                $responses = $this->service->createBatchRequest($actions, $options);
            } catch (Throwable $e) {
                // Whatever went wrong, the earlier calls have run; always report them.
                $unsent = [];
                foreach (array_slice($chunks, $index + 1) as $later) {
                    array_push($unsent, ...array_keys($later));
                }
                throw new BatchException($e, $results, $keys, $unsent);
            }

            foreach ($keys as $position => $key) {
                $response = $responses[$position] ?? null;
                $results[$key] = is_array($response)
                    ? BatchActionResult::fromResponse($response, $actions[$position])
                    : new BatchActionResult(
                        0,
                        [],
                        ['errors' => [['message' => 'No result returned for this batch action.']]],
                        $actions[$position]
                    );
            }
        }

        return $results;
    }

    /**
     * Move output and pagination parameters given in the style of a normal request out of data and into the
     * action's options, where the batch endpoint expects them.
     *
     * @return array{0: array, 1: array}
     */
    private function normalizeOptions(string $method, array $data, array $options): array
    {
        foreach (['opt_fields' => 'fields', 'opt_expand' => 'expand'] as $from => $to) {
            if (array_key_exists($from, $data)) {
                $value = $data[$from];
                unset($data[$from]);
                if (!isset($options[$to])) {
                    $options[$to] = is_array($value) ? array_values($value) : self::splitList((string) $value);
                }
            }
        }
        unset($data['opt_pretty']);

        if ($method === 'get') {
            foreach (['limit', 'offset'] as $key) {
                if (array_key_exists($key, $data)) {
                    $options[$key] ??= $data[$key];
                    unset($data[$key]);
                }
            }
        }

        if (isset($options['fields']) && is_string($options['fields'])) {
            $options['fields'] = self::splitList($options['fields']);
        }

        return [$data, $options];
    }

    /**
     * Split a comma-separated list, dropping blanks.
     *
     * @return list<string>
     */
    private static function splitList(string $value): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn (string $item): bool => $item !== ''
        ));
    }

    private function nextIndex(): int
    {
        $intKeys = array_filter(array_keys($this->actions), 'is_int');
        return $intKeys === [] ? 0 : max($intKeys) + 1;
    }
}
