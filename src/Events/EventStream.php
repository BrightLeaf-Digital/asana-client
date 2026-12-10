<?php

namespace BrightleafDigital\Events;

use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;

/**
 * Follows an Asana event stream and keeps its sync token.
 *
 * Asana's events endpoints work by sync token: the first request (with no token) answers 412 Precondition Failed
 * and hands out a token; every later request returns the events since that token plus a new one, and sets
 * `has_more` when more events are waiting. A token that has expired also answers 412 with a fresh token, and the
 * events in between are lost.
 *
 * This class handles all of that. {@see self::poll()} returns every event available now; {@see self::listen()}
 * polls in a loop and hands each event to a callback.
 *
 * ```php
 * $stream = $client->events()->stream($projectGid, $savedSyncToken);
 * $stream->onSyncToken(fn (string $token) => saveSyncToken($token));
 *
 * $stream->listen(function (array $event) {
 *     echo $event['action'], ' ', $event['resource']['resource_type'], PHP_EOL;
 * }, intervalSeconds: 30);
 * ```
 *
 * Obtain one from {@see \BrightleafDigital\Api\EventsApiService::stream()} or
 * {@see \BrightleafDigital\Api\EventsApiService::workspaceStream()}.
 */
final class EventStream
{
    /**
     * Safety limit on has_more follow-ups within one poll.
     */
    public const MAX_PAGES_PER_POLL = 1000;

    /**
     * @var callable(?string): array
     */
    private $fetch;

    private ?string $syncToken;
    private bool $lastPollReset = false;

    /**
     * Events fetched but not yet handed out, because a listen() callback stopped early.
     * @var list<array>
     */
    private array $pending = [];

    /**
     * @var callable(string): void|null
     */
    private $onSyncToken = null;

    /**
     * @var callable(int): void
     */
    private $sleeper;

    /**
     * @param callable(?string): array $fetch Requests events for a sync token (null on the first call) and returns
     *                                        the full decoded body: data, sync and has_more.
     * @param string|null $syncToken Token saved from an earlier run, or null to start from now.
     */
    public function __construct(callable $fetch, ?string $syncToken = null)
    {
        $this->fetch = $fetch;
        $this->syncToken = $syncToken !== '' ? $syncToken : null;
        $this->sleeper = static function (int $seconds): void {
            if ($seconds > 0) {
                sleep($seconds);
            }
        };
    }

    /**
     * Return every event that has happened since the last poll.
     *
     * Follows `has_more` until the stream is drained. The first poll of a stream without a sync token returns no
     * events: it only obtains a token, so later polls report what happens from then on.
     *
     * @phpstan-impure
     * @return list<array> Events, oldest first.
     * @throws ApiException If a request fails for any reason other than an expired or missing sync token.
     * @throws RateLimitException
     */
    public function poll(): array
    {
        $events = $this->pending;
        $this->pending = [];
        $this->lastPollReset = false;

        for ($page = 0; $page < self::MAX_PAGES_PER_POLL; $page++) {
            $previousToken = $this->syncToken;

            try {
                $body = ($this->fetch)($this->syncToken);
            } catch (ApiException $e) {
                $newToken = $e->getResponseData()['sync'] ?? null;
                if ($e->getCode() !== 412 || !is_string($newToken) || $newToken === '') {
                    throw $e;
                }
                // A missing token is the normal way to start; an expired one means events were missed.
                $this->lastPollReset = $previousToken !== null;
                $this->updateSyncToken($newToken);
                return $events;
            }

            foreach (($body['data'] ?? []) as $event) {
                if (is_array($event)) {
                    $events[] = $event;
                }
            }

            if (isset($body['sync']) && is_string($body['sync']) && $body['sync'] !== '') {
                $this->updateSyncToken($body['sync']);
            }

            if (empty($body['has_more']) || $this->syncToken === $previousToken) {
                break;
            }
        }

        return $events;
    }

    /**
     * Poll repeatedly and pass each event to a handler.
     *
     * The handler receives the event array and this stream. If it returns false, listening stops after that
     * event; events of the same poll that were not handled yet are kept and returned first by the next poll() or
     * listen().
     *
     * @param callable(array, EventStream): (bool|void|null) $handler Called once per event.
     * @param int $intervalSeconds Seconds to wait between polls.
     * @param int|null $maxPolls Stop after this many polls. Null to listen until the handler returns false.
     * @phpstan-impure
     * @return int Number of events handled.
     * @throws ApiException
     * @throws RateLimitException
     */
    public function listen(callable $handler, int $intervalSeconds = 30, ?int $maxPolls = null): int
    {
        $handled = 0;
        $polls = 0;

        while ($maxPolls === null || $polls < $maxPolls) {
            $events = $this->poll();
            $polls++;

            foreach ($events as $index => $event) {
                $handled++;
                if ($handler($event, $this) === false) {
                    $this->pending = array_slice($events, $index + 1);
                    return $handled;
                }
            }

            if ($maxPolls !== null && $polls >= $maxPolls) {
                break;
            }
            ($this->sleeper)($intervalSeconds);
        }

        return $handled;
    }

    /**
     * The current sync token. Persist it to resume the stream later without missing events.
     */
    public function getSyncToken(): ?string
    {
        return $this->syncToken;
    }

    /**
     * Whether the last poll found the sync token expired. When true, events between the old token and the new
     * one were lost and should be recovered another way (for example by re-reading the resource).
     */
    public function wasReset(): bool
    {
        return $this->lastPollReset;
    }

    /**
     * Register a callback run with every new sync token, e.g. to persist it.
     *
     * @param callable(string): void $callback
     * @return $this
     */
    public function onSyncToken(callable $callback): self
    {
        $this->onSyncToken = $callback;
        return $this;
    }

    /**
     * Replace the function listen() uses to wait between polls (receives seconds). Mainly for tests and for
     * event loops that wait their own way.
     *
     * @param callable(int): void $sleeper
     * @return $this
     */
    public function setSleeper(callable $sleeper): self
    {
        $this->sleeper = $sleeper;
        return $this;
    }

    private function updateSyncToken(string $token): void
    {
        if ($token === $this->syncToken) {
            return;
        }
        $this->syncToken = $token;
        if ($this->onSyncToken !== null) {
            ($this->onSyncToken)($token);
        }
    }
}
