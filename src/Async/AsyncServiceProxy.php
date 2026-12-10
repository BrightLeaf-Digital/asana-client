<?php

namespace BrightleafDigital\Async;

use BadMethodCallException;
use BrightleafDigital\Api\BaseApiService;
use BrightleafDigital\Http\AsyncHttpClientInterface;
use BrightleafDigital\Http\HttpClientInterface;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use LogicException;
use ReflectionMethod;

/**
 * Calls any API service method asynchronously.
 *
 * Obtained from {@see BaseApiService::async()}. Every public request method of the service can be called on the
 * proxy with the same arguments; instead of the response array it returns a promise for it:
 *
 * ```php
 * use GuzzleHttp\Promise\Utils;
 *
 * $results = Utils::unwrap([
 *     'task'    => $client->tasks()->async()->getTask('123'),
 *     'project' => $client->projects()->async()->getProject('456'),
 * ]);
 * ```
 *
 * Magic calls read naturally but are invisible to static analysers; {@see self::call()} does the same thing with
 * the method name as a string, which PHPStan and IDEs can check:
 *
 * ```php
 * $promise = $client->tasks()->async()->call('getTask', '123', ['opt_fields' => 'name']);
 * ```
 *
 * The service method's own code runs at call time, against a recorder, to capture the request it would make; only
 * sending it is deferred. So argument validation still runs synchronously (a ValidationException is thrown at call
 * time rather than through the promise), and so does any other work the method does before its request: for
 * example uploadAttachment() opens the file at call time, and that handle stays open until the promise is settled -
 * or indefinitely if it never is. API failures reject the promise with ApiException or RateLimitException.
 *
 * Only methods that make exactly one HTTP request can be proxied; helpers such as
 * WebhooksApiService::verifyWebhookRequest() make none and throw a LogicException.
 */
final class AsyncServiceProxy
{
    /**
     * Methods of the service that are not request methods.
     */
    private const EXCLUDED_METHODS = ['async', 'paginate'];

    private BaseApiService $service;

    /**
     * @var Closure(HttpClientInterface): BaseApiService
     */
    private Closure $cloneWithClient;

    private AsyncHttpClientInterface $client;

    /**
     * @param BaseApiService $service The service whose methods are proxied.
     * @param Closure(HttpClientInterface): BaseApiService $cloneWithClient Returns a copy of the service that
     *                                                                      uses the given HTTP client.
     * @param AsyncHttpClientInterface $client The client that sends the requests.
     */
    public function __construct(BaseApiService $service, Closure $cloneWithClient, AsyncHttpClientInterface $client)
    {
        $this->service = $service;
        $this->cloneWithClient = $cloneWithClient;
        $this->client = $client;
    }

    /**
     * Call a service method asynchronously: `$proxy->getTask('123')`.
     *
     * @param string $name The service method.
     * @param array $arguments Its arguments, as for a synchronous call.
     * @return PromiseInterface Resolves to the same array the synchronous call would return.
     * @throws BadMethodCallException If the service has no such public method.
     * @throws LogicException If the method does not make exactly one HTTP request.
     */
    public function __call(string $name, array $arguments): PromiseInterface
    {
        return $this->call($name, ...$arguments);
    }

    /**
     * Call a service method asynchronously: `$proxy->call('getTask', '123')`.
     *
     * @param string $name The service method.
     * @param mixed ...$arguments Its arguments, as for a synchronous call. Named arguments are supported.
     * @return PromiseInterface Resolves to the same array the synchronous call would return.
     * @throws BadMethodCallException If the service has no such public method.
     * @throws LogicException If the method does not make exactly one HTTP request.
     */
    public function call(string $name, mixed ...$arguments): PromiseInterface
    {
        if (
            in_array($name, self::EXCLUDED_METHODS, true)
            || !method_exists($this->service, $name)
            || !(new ReflectionMethod($this->service, $name))->isPublic()
            || (new ReflectionMethod($this->service, $name))->isStatic()
        ) {
            throw new BadMethodCallException(sprintf(
                '%s has no public request method %s() that can be called asynchronously.',
                get_class($this->service),
                $name
            ));
        }

        $recorder = new RequestRecorder();
        $recordingService = ($this->cloneWithClient)($recorder);
        $recordingService->{$name}(...$arguments);

        $requests = $recorder->getRequests();
        if (count($requests) !== 1) {
            throw new LogicException(sprintf(
                '%s::%s() makes %d HTTP requests; only methods that make exactly one can be called asynchronously.',
                get_class($this->service),
                $name,
                count($requests)
            ));
        }

        $request = $requests[0];
        return $this->client->requestAsync(
            $request['method'],
            $request['uri'],
            $request['options'],
            $request['responseType']
        );
    }
}
