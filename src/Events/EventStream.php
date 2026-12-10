<?php

namespace BrightleafDigital\Events;

use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use LogicException;
use Throwable;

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
 * Delivery is at least once, provided you persist the token reported by {@see self::onSyncToken()} (or read from
 * {@see self::getSyncToken()}) and start the next run from it. That token only moves past events once they have been
 * acknowledged: listen() acknowledges a poll's events after the handler has processed all of them; with poll(),
 * call {@see self::commit()} once you have processed what it returned. Events that were handed out but not
 * acknowledged when the process stops are delivered again by the next run, so handlers should tolerate duplicates.
 *
 * ```php
 * $stream = $client->events()->stream($projectGid, $savedSyncToken);
 * $stream->onSyncToken(fn (string $token) => saveSyncToken($token));
 *
 * $stream->listen(function (array $event) {
 *     echo $event['action'], ' ', $event['resource']['resource_type'], PHP_EOL;
 * }, intervalSeconds: 30);
 *
 * // or, polling yourself
 * foreach ($stream->poll() as $event) {
 *     handle($event);
 * }
 * $stream->commit();
 * ```
 *
 * One poll follows `has_more` for at most {@see self::MAX_PAGES_PER_POLL} pages; whatever is left is returned by
 * the next poll.
 *
 * Obtain one from {@see \BrightleafDigital\Api\EventsApiService::stream()} or
 * {@see \BrightleafDigital\Api\EventsApiService::workspaceStream()}.
 */
final class EventStream
{
    /**
     * Limit on has_more follow-ups within one poll. The rest of the stream is fetched by the next poll.
     */
    public const MAX_PAGES_PER_POLL = 1000;

    /**
     * @var callable(?string): array
     */
    private $fetch;

    /**
     * Token the next request is made with: past every event fetched so far.
     */
    private ?string $cursor;

    /**
     * Token safe to persist: past only the events that have been acknowledged.
     */
    private ?string $committedToken;

    /**
     * Whether events handed out by poll() are waiting for commit().
     */
    private bool $awaitingCommit = false;

    private bool $lastPollReset = false;

    /**
     * Events fetched but not yet handed out, because a listen() handler stopped or failed part-way.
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
        $this->cursor = $syncToken !== '' ? $syncToken : null;
        $this->committedToken = $this->cursor;
        $this->sleeper = static function (int $seconds): void {
            if ($seconds > 0) {
                sleep($seconds);
            }
        };
    }

    /**
     * Return every event that has happened since the last poll.
     *
     * Follows `has_more` until the stream is drained (or MAX_PAGES_PER_POLL pages were read). The first poll of a
     * stream without a sync token returns no events: it only obtains a token, so later polls report what happens
     * from then on. Events kept back by an interrupted listen() come first.
     *
     * Call commit() after processing the returned events; until then the persisted token does not move past them.
     * A poll that returns nothing while no events await commit() commits on its own, keeping the token fresh.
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
            $previousToken = $this->cursor;

            try {
                $body = ($this->fetch)($this->cursor);
            } catch (ApiException $e) {
                $newToken = $e->getResponseData()['sync'] ?? null;
                if ($e->getCode() !== 412 || !is_string($newToken) || $newToken === '') {
                    // Keep what this poll already fetched so it is not lost with the exception.
                    $this->pending = $events;
                    throw $e;
                }
                // A missing token is the normal way to start; an expired one means events were missed.
                $this->lastPollReset = $previousToken !== null;
                $this->cursor = $newToken;
                break;
            }

            foreach (($body['data'] ?? []) as $event) {
                if (is_array($event)) {
                    $events[] = $event;
                }
            }

            if (isset($body['sync']) && is_string($body['sync']) && $body['sync'] !== '') {
                $this->cursor = $body['sync'];
            }

            if (empty($body['has_more']) || $this->cursor === $previousToken) {
                break;
            }
        }

        if ($events !== []) {
            $this->awaitingCommit = true;
        } elseif (!$this->awaitingCommit) {
            $this->commit();
        }

        return $events;
    }

    /**
     * Acknowledge every event poll() has returned so far: the persisted sync token moves past them and the
     * onSyncToken callback runs with it.
     *
     * @return $this
     * @throws LogicException If events kept back by an interrupted listen() have not been handed out yet.
     */
    public function commit(): self
    {
        if ($this->pending !== []) {
            throw new LogicException(
                'Cannot commit while events kept back by listen() are pending; poll() or listen() them first.'
            );
        }

        $this->awaitingCommit = false;
        if ($this->cursor !== null && $this->cursor !== $this->committedToken) {
            $this->committedToken = $this->cursor;
            if ($this->onSyncToken !== null) {
                ($this->onSyncToken)($this->committedToken);
            }
        }
        return $this;
    }

    /**
     * Poll repeatedly and pass each event to a handler, committing each poll once all its events were handled.
     *
     * The handler receives the event array and this stream. If it returns false, listening stops after that
     * event. If it throws, listening stops and the exception propagates. Either way the poll is not committed, and
     * the events not handled yet (including the one whose handler threw) are kept and returned first by the next
     * poll() or listen().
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
                try {
                    $result = $handler($event, $this);
                } catch (Throwable $e) {
                    $this->pending = array_slice($events, $index);
                    throw $e;
                }
                $handled++;
                if ($result === false) {
                    $this->pending = array_slice($events, $index + 1);
                    if ($this->pending === []) {
                        $this->commit();
                    }
                    return $handled;
                }
            }

            if ($events !== []) {
                $this->commit();
            }

            if ($maxPolls !== null && $polls >= $maxPolls) {
                break;
            }
            ($this->sleeper)($intervalSeconds);
        }

        return $handled;
    }

    /**
     * The sync token to persist: it covers only acknowledged events, so resuming from it never skips an event.
     */
    public function getSyncToken(): ?string
    {
        return $this->committedToken;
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
     * Register a callback run with every newly committed sync token, e.g. to persist it.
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
}
