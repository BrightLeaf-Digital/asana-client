<?php

namespace BrightleafDigital\Api;

use BrightleafDigital\Async\AsyncServiceProxy;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Http\AsyncHttpClientInterface;
use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Pagination\Paginator;
use BrightleafDigital\Utils\ValidationTrait;
use InvalidArgumentException;
use LogicException;
use ReflectionMethod;

/**
 * Base class for all Asana API service classes.
 *
 * This abstract class provides common functionality for making requests to the Asana API,
 * including standardized methods for CRUD operations and access to the API client.
 */
abstract class BaseApiService
{
    use ValidationTrait;

    /**
     * The Asana API client instance.
     *
     * Handles HTTP requests to the Asana API endpoints with proper authentication
     * and request formatting.
     *
     * @var HttpClientInterface
     */
    protected HttpClientInterface $client;

    /**
     * BaseApiService constructor.
     *
     * @param HttpClientInterface $client An instance of the HttpClientInterface responsible for handling API requests.
     */
    public function __construct(HttpClientInterface $client)
    {
        $this->client = $client;
    }

    /**
     * Call this service's methods asynchronously.
     *
     * Each method of the returned proxy takes the same arguments as the method of the same name on this service
     * and returns a Guzzle promise for its result. Combine promises with GuzzleHttp\Promise\Utils (all, unwrap,
     * settle) to run requests concurrently:
     *
     * ```php
     * $promises = [];
     * foreach ($taskGids as $gid) {
     *     $promises[$gid] = $client->tasks()->async()->getTask($gid, ['opt_fields' => 'name']);
     * }
     * $tasks = \GuzzleHttp\Promise\Utils::unwrap($promises);
     * ```
     *
     * @return AsyncServiceProxy
     * @throws LogicException If the HTTP client cannot send asynchronous requests.
     */
    public function async(): AsyncServiceProxy
    {
        if (!$this->client instanceof AsyncHttpClientInterface) {
            throw new LogicException(sprintf(
                'Asynchronous calls need an HTTP client implementing %s; %s does not.',
                AsyncHttpClientInterface::class,
                get_class($this->client)
            ));
        }

        return new AsyncServiceProxy(
            $this,
            function (HttpClientInterface $client): self {
                $copy = clone $this;
                $copy->client = $client;
                return $copy;
            },
            $this->client
        );
    }

    /**
     * Walk every page of one of this service's collection methods.
     *
     * The method is called with $arguments followed by the page's options and RESPONSE_NORMAL, so it must take
     * `array $options` and `int $responseType` parameters, as every collection method in this library does.
     *
     * ```php
     * // All tasks in a project, 100 per request
     * foreach ($client->tasks()->paginate('getTasksByProject', [$projectGid]) as $task) { ... }
     *
     * // At most 500 projects in a workspace, as one array
     * $projects = $client->projects()->paginate('getProjects', [$ws], [], 500)->toArray();
     * ```
     *
     * @param string $method Name of a public collection method of this service, e.g. 'getTasksByProject'.
     * @param array $arguments Arguments that come before $options, in order, e.g. [$projectGid].
     * @param array $options Query options for every page (opt_fields, filters...). `limit` defaults to 100.
     * @param int|null $maxItems Stop after this many items. Null for no limit.
     * @return Paginator
     * @throws InvalidArgumentException If the method does not exist or does not take $options and $responseType,
     *                                  or if $arguments do not match the parameters before $options.
     */
    public function paginate(
        string $method,
        array $arguments = [],
        array $options = [],
        ?int $maxItems = null
    ): Paginator {
        if (!method_exists($this, $method) || in_array($method, ['async', 'paginate'], true)) {
            throw new InvalidArgumentException(sprintf('%s has no method %s().', static::class, $method));
        }

        $reflection = new ReflectionMethod($this, $method);
        $parameterNames = array_map(fn ($parameter) => $parameter->getName(), $reflection->getParameters());
        if (
            !$reflection->isPublic()
            || $reflection->isStatic()
            || !in_array('options', $parameterNames, true)
            || !in_array('responseType', $parameterNames, true)
        ) {
            throw new InvalidArgumentException(sprintf(
                '%s::%s() cannot be paginated: it must be a public method taking $options and $responseType.',
                static::class,
                $method
            ));
        }

        $this->validatePaginateArguments($reflection, $arguments);

        return new Paginator(
            fn (array $pageOptions): array => $this->{$method}(
                ...$arguments,
                options: $pageOptions,
                responseType: HttpClientInterface::RESPONSE_NORMAL
            ),
            $options,
            $maxItems
        );
    }

    /**
     * Check that paginate()'s $arguments fill exactly the parameters before $options, so a mistake is reported
     * when paginate() is called rather than as a PHP Error on the first page.
     *
     * @throws InvalidArgumentException
     */
    private function validatePaginateArguments(ReflectionMethod $reflection, array $arguments): void
    {
        $leading = [];
        foreach ($reflection->getParameters() as $parameter) {
            if ($parameter->getName() === 'options') {
                break;
            }
            $leading[] = $parameter;
        }
        $leadingNames = array_map(fn ($parameter) => $parameter->getName(), $leading);
        $where = static::class . '::' . $reflection->getName() . '()';

        $positional = array_filter($arguments, 'is_int', ARRAY_FILTER_USE_KEY);
        $named = array_diff_key($arguments, $positional);

        if (count($positional) > count($leading)) {
            throw new InvalidArgumentException(sprintf(
                '%s takes %d argument(s) before $options (%s), but paginate() was given %d. Pass query options '
                . 'as paginate()\'s third argument.',
                $where,
                count($leading),
                $leading === [] ? 'none' : '$' . implode(', $', $leadingNames),
                count($positional)
            ));
        }

        foreach (array_keys($named) as $name) {
            if (!in_array($name, $leadingNames, true)) {
                throw new InvalidArgumentException(sprintf(
                    'paginate() cannot pass the named argument $%s to %s; only parameters before $options can be '
                    . 'given.',
                    $name,
                    $where
                ));
            }
        }

        foreach ($leading as $position => $parameter) {
            $given = $position < count($positional) || array_key_exists($parameter->getName(), $named);
            if (!$given && !$parameter->isOptional()) {
                throw new InvalidArgumentException(sprintf(
                    '%s requires $%s; pass it in paginate()\'s $arguments.',
                    $where,
                    $parameter->getName()
                ));
            }
        }
    }

    /**
     * Standard GET request for a collection of resources.
     *
     * @param string $endpoint The API endpoint (e.g., 'tasks', 'projects').
     * @param array $options Query parameters for filtering, pagination, and formatting.
     * @param int $responseType The type of response to return (FULL, NORMAL, or DATA).
     *
     * @return array The response data.
     * @throws ApiException
     * @throws RateLimitException
     */
    protected function getResources(
        string $endpoint,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->client->request('GET', $endpoint, ['query' => $options], $responseType);
    }

    /**
     * Standard GET request for a single resource by its GID.
     *
     * @param string $endpoint The API endpoint (e.g., 'tasks', 'projects').
     * @param string $resourceGid The unique global ID of the resource.
     * @param array $options Query parameters for formatting results.
     * @param int $responseType The type of response to return (FULL, NORMAL, or DATA).
     *
     * @return array The response data.
     * @throws ApiException
     * @throws RateLimitException
     */
    protected function getResource(
        string $endpoint,
        string $resourceGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->client->request('GET', "$endpoint/$resourceGid", ['query' => $options], $responseType);
    }

    /**
     * Standard POST request to create a new resource.
     *
     * @param string $endpoint The API endpoint.
     * @param array $data The data for creating the resource.
     * @param array $options Query parameters for formatting results.
     * @param int $responseType The type of response to return.
     *
     * @return array The response data.
     * @throws ApiException
     * @throws RateLimitException
     */
    protected function createResource(
        string $endpoint,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->client->request(
            'POST',
            $endpoint,
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Standard PUT request to update an existing resource.
     *
     * @param string $endpoint The API endpoint.
     * @param string $resourceGid The unique global ID of the resource to update.
     * @param array $data The properties of the resource to update.
     * @param array $options Query parameters for formatting results.
     * @param int $responseType The type of response to return.
     *
     * @return array The response data.
     * @throws ApiException
     * @throws RateLimitException
     */
    protected function updateResource(
        string $endpoint,
        string $resourceGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->client->request(
            'PUT',
            "$endpoint/$resourceGid",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Standard DELETE request for a resource.
     *
     * @param string $endpoint The API endpoint.
     * @param string $resourceGid The unique global ID of the resource to delete.
     * @param int $responseType The type of response to return.
     *
     * @return array The response data.
     * @throws ApiException
     * @throws RateLimitException
     */
    protected function deleteResource(
        string $endpoint,
        string $resourceGid,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->client->request('DELETE', "$endpoint/$resourceGid", [], $responseType);
    }
}
