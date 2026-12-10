<?php

namespace BrightleafDigital\Exceptions;

use BrightleafDigital\Batch\BatchActionResult;
use Throwable;

/**
 * Thrown by BatchRequest::execute() when one of its batch calls fails as a whole.
 *
 * A builder with more than 10 actions sends several batch calls, one after another, and is not atomic: when a later
 * call fails, the actions of the earlier calls have already run. This exception reports exactly what happened, so
 * nothing is retried twice by mistake:
 *
 * - {@see self::getResults()}: results of the calls that completed, keyed like the actions;
 * - {@see self::getFailedKeys()}: actions of the call that failed. Whether they ran is unknown when the failure was a
 *   network error; after an HTTP error response from Asana they normally did not;
 * - {@see self::getUnsentKeys()}: actions of later calls, which were never sent.
 *
 * The original exception is {@see self::getCause()} and getPrevious(). It is usually an ApiException or
 * RateLimitException, whose status code and response data are copied onto this exception; but anything thrown while
 * sending a call is wrapped, including a TokenInvalidException when the token expires between calls and cannot be
 * refreshed. Catch BatchException and inspect getCause() to tell those apart.
 */
class BatchException extends ApiException
{
    /** @var array<string|int, BatchActionResult> */
    private array $results;

    /** @var list<string|int> */
    private array $failedKeys;

    /** @var list<string|int> */
    private array $unsentKeys;

    private Throwable $cause;

    /**
     * @param Throwable $cause The failure of the batch call.
     * @param array<string|int, BatchActionResult> $results Results of the calls that completed.
     * @param list<string|int> $failedKeys Keys of the actions in the call that failed.
     * @param list<string|int> $unsentKeys Keys of the actions that were never sent.
     */
    public function __construct(Throwable $cause, array $results, array $failedKeys, array $unsentKeys)
    {
        $this->results = $results;
        $this->failedKeys = $failedKeys;
        $this->unsentKeys = $unsentKeys;
        $this->cause = $cause;

        parent::__construct(
            sprintf(
                'Batch call failed after %d action(s) completed; %d action(s) in the failed call, %d not sent: %s',
                count($results),
                count($failedKeys),
                count($unsentKeys),
                $cause->getMessage()
            ),
            $cause instanceof ApiException ? (int) $cause->getCode() : 0,
            $cause instanceof ApiException ? $cause->getRequestData() : [],
            $cause instanceof ApiException ? $cause->getResponseData() : [],
            $cause
        );
    }

    /**
     * Results of the actions whose batch calls completed before the failure, keyed like the actions.
     *
     * @return array<string|int, BatchActionResult>
     */
    public function getResults(): array
    {
        return $this->results;
    }

    /**
     * Keys of the actions in the batch call that failed.
     *
     * @return list<string|int>
     */
    public function getFailedKeys(): array
    {
        return $this->failedKeys;
    }

    /**
     * Keys of the actions in later batch calls, which were never sent.
     *
     * @return list<string|int>
     */
    public function getUnsentKeys(): array
    {
        return $this->unsentKeys;
    }

    /**
     * The exception the failed batch call threw: an ApiException (a RateLimitException when Asana rate-limited it)
     * for an API failure, or for example a TokenInvalidException when no valid token was available.
     */
    public function getCause(): Throwable
    {
        return $this->cause;
    }
}
