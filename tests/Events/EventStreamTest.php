<?php

namespace BrightleafDigital\Tests\Events;

use BrightleafDigital\Api\EventsApiService;
use BrightleafDigital\Events\EventStream;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\ValidationException;
use BrightleafDigital\Tests\Support\MockAsana;
use ArrayObject;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class EventStreamTest extends TestCase
{
    /**
     * A fetch callable that plays back $responses (arrays are bodies, ApiExceptions are thrown) and records
     * the sync token of each call.
     *
     * @param list<array|ApiException> $responses
     * @param list<string|null> $tokens
     */
    private static function playback(array $responses, array &$tokens): callable
    {
        return function (?string $sync) use (&$responses, &$tokens): array {
            $tokens[] = $sync;
            $next = array_shift($responses);
            if ($next instanceof ApiException) {
                throw $next;
            }
            return $next ?? ['data' => [], 'sync' => $sync, 'has_more' => false];
        };
    }

    private static function preconditionFailed(string $sync): ApiException
    {
        return new ApiException('Sync token invalid or too old', 412, [], [
            'errors' => [['message' => 'Sync token invalid or too old.']],
            'sync' => $sync,
        ]);
    }

    private static function event(string $gid, string $action = 'changed'): array
    {
        return ['action' => $action, 'resource' => ['gid' => $gid, 'resource_type' => 'task']];
    }

    public function testFirstPollObtainsASyncToken(): void
    {
        $tokens = [];
        $saved = [];
        $stream = new EventStream(self::playback([self::preconditionFailed('s1')], $tokens));
        $stream->onSyncToken(function (string $token) use (&$saved) {
            $saved[] = $token;
        });

        $this->assertSame([], $stream->poll());
        $this->assertSame('s1', $stream->getSyncToken());
        $this->assertFalse($stream->wasReset(), 'starting without a token is not a reset');
        $this->assertSame([null], $tokens);
        $this->assertSame(['s1'], $saved);
    }

    public function testPollFollowsHasMore(): void
    {
        $tokens = [];
        $stream = new EventStream(self::playback([
            ['data' => [self::event('1'), self::event('2')], 'sync' => 's2', 'has_more' => true],
            ['data' => [self::event('3')], 'sync' => 's3', 'has_more' => false],
        ], $tokens), 's1');

        $events = $stream->poll();

        $this->assertSame(['1', '2', '3'], array_map(fn ($e) => $e['resource']['gid'], $events));
        $this->assertSame(['s1', 's2'], $tokens);
        $this->assertSame('s1', $stream->getSyncToken(), 'not committed yet');
        $stream->commit();
        $this->assertSame('s3', $stream->getSyncToken());
    }

    public function testExpiredTokenIsReportedAsReset(): void
    {
        $tokens = [];
        $stream = new EventStream(self::playback([self::preconditionFailed('fresh')], $tokens), 'stale');

        $this->assertSame([], $stream->poll());
        $this->assertTrue($stream->wasReset());
        $this->assertSame('fresh', $stream->getSyncToken());
    }

    public function testResetFlagClearsOnTheNextPoll(): void
    {
        $tokens = [];
        $stream = new EventStream(self::playback([
            self::preconditionFailed('fresh'),
            ['data' => [], 'sync' => 'fresh2', 'has_more' => false],
        ], $tokens), 'stale');

        $stream->poll();
        $stream->poll();

        $this->assertFalse($stream->wasReset());
    }

    public function testOtherErrorsAreRethrown(): void
    {
        $tokens = [];
        $stream = new EventStream(
            self::playback([new ApiException('Forbidden', 403, [], ['errors' => []])], $tokens),
            's1'
        );

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(403);
        $stream->poll();
    }

    public function testA412WithoutSyncTokenIsRethrown(): void
    {
        $tokens = [];
        $stream = new EventStream(self::playback([new ApiException('412', 412, [], [])], $tokens), 's1');

        $this->expectException(ApiException::class);
        $stream->poll();
    }

    public function testHasMoreWithUnchangedTokenDoesNotLoop(): void
    {
        $calls = 0;
        $stream = new EventStream(function () use (&$calls) {
            $calls++;
            return ['data' => [self::event((string) $calls)], 'sync' => 'same', 'has_more' => true];
        }, 'same');

        $this->assertCount(1, $stream->poll());
        $this->assertSame(1, $calls);
    }

    public function testListenHandsEachEventToTheHandlerAndSleepsBetweenPolls(): void
    {
        $tokens = [];
        $sleeps = [];
        $stream = new EventStream(self::playback([
            self::preconditionFailed('s1'),
            ['data' => [self::event('1')], 'sync' => 's2', 'has_more' => false],
            ['data' => [self::event('2'), self::event('3')], 'sync' => 's3', 'has_more' => false],
        ], $tokens));
        $stream->setSleeper(function (int $seconds) use (&$sleeps) {
            $sleeps[] = $seconds;
        });

        $seen = [];
        $handled = $stream->listen(function (array $event, EventStream $s) use (&$seen, $stream) {
            $this->assertSame($stream, $s);
            $seen[] = $event['resource']['gid'];
        }, 15, 3);

        $this->assertSame(3, $handled);
        $this->assertSame(['1', '2', '3'], $seen);
        $this->assertSame([15, 15], $sleeps, 'no sleep after the last poll');
        $this->assertSame([null, 's1', 's2'], $tokens);
    }

    public function testListenStopsWhenHandlerReturnsFalseAndKeepsTheRest(): void
    {
        $tokens = [];
        $stream = new EventStream(self::playback([
            ['data' => [self::event('1'), self::event('2'), self::event('3')], 'sync' => 's2', 'has_more' => false],
            ['data' => [self::event('4')], 'sync' => 's3', 'has_more' => false],
        ], $tokens), 's1');
        $stream->setSleeper(fn () => null);

        $handled = $stream->listen(fn (array $event) => $event['resource']['gid'] !== '2');

        $this->assertSame(2, $handled);
        $remaining = $stream->poll();
        $this->assertSame(['3', '4'], array_map(fn ($e) => $e['resource']['gid'], $remaining));
    }

    public function testServiceStreamPollsTheEventsEndpoint(): void
    {
        $mock = new MockAsana([
            MockAsana::json(412, ['errors' => [['message' => 'Sync token invalid or too old.']], 'sync' => 'tok1']),
            MockAsana::json(200, ['data' => [self::event('9')], 'sync' => 'tok2', 'has_more' => false]),
        ]);
        $events = new EventsApiService($mock->client);

        $stream = $events->stream('123', null, ['opt_fields' => 'action']);
        $this->assertSame([], $stream->poll());
        $this->assertCount(1, $stream->poll());

        $this->assertSame('events', $mock->path(0));
        $this->assertSame(['opt_fields' => 'action', 'resource' => '123'], $mock->query(0));
        $this->assertSame(['opt_fields' => 'action', 'resource' => '123', 'sync' => 'tok1'], $mock->query(1));
        $this->assertSame('tok1', $stream->getSyncToken());
        $this->assertSame('tok2', $stream->commit()->getSyncToken());
    }

    public function testServiceWorkspaceStream(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => [], 'sync' => 'w2', 'has_more' => false])]);
        $events = new EventsApiService($mock->client);

        $stream = $events->workspaceStream('77', 'w1');
        $stream->poll();

        $this->assertSame('workspaces/77/events', $mock->path(0));
        $this->assertSame(['sync' => 'w1'], $mock->query(0));
        $this->assertSame('w2', $stream->getSyncToken());
    }

    public function testServiceStreamValidatesTheGid(): void
    {
        $events = new EventsApiService((new MockAsana())->client);

        $this->expectException(ValidationException::class);
        $events->stream('');
    }

    public function testHandlerFailureKeepsTheTokenAndTheUnhandledEvents(): void
    {
        $tokens = [];
        /** @var ArrayObject<int, string> $saved */
        $saved = new ArrayObject();
        $stream = new EventStream(self::playback([
            [
                'data' => [self::event('1'), self::event('2'), self::event('3')],
                'sync' => 'AFTER_3',
                'has_more' => false,
            ],
            ['data' => [], 'sync' => 'AFTER_3', 'has_more' => false],
        ], $tokens), 'START');
        $stream->onSyncToken(function (string $token) use ($saved) {
            $saved[] = $token;
        });

        try {
            $stream->listen(function (array $event) {
                if ($event['resource']['gid'] === '2') {
                    throw new RuntimeException('handler failed');
                }
            });
            $this->fail('Expected the handler exception');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame('START', $stream->getSyncToken(), 'a restart must re-read events 2 and 3');
        $this->assertSame([], $saved->getArrayCopy());

        $retried = $stream->poll();
        $this->assertSame(['2', '3'], array_map(fn ($e) => $e['resource']['gid'], $retried));
        $stream->commit();
        $this->assertSame('AFTER_3', $stream->getSyncToken());
        $this->assertSame(['AFTER_3'], $saved->getArrayCopy());
    }

    public function testARestartFromTheSavedTokenRedeliversUncommittedEvents(): void
    {
        $server = function (?string $sync): array {
            return $sync === 'START'
                ? ['data' => [self::event('1'), self::event('2')], 'sync' => 'AFTER_2', 'has_more' => false]
                : ['data' => [], 'sync' => $sync, 'has_more' => false];
        };
        $saved = 'START';

        $first = new EventStream($server, $saved);
        $first->onSyncToken(function (string $token) use (&$saved) {
            $saved = $token;
        });
        $this->assertCount(2, $first->poll());
        // The process dies here, before commit().

        $second = new EventStream($server, $saved);
        $this->assertCount(2, $second->poll(), 'both events are delivered again');
    }

    public function testListenCommitsAfterEachFullyHandledPoll(): void
    {
        $tokens = [];
        $saved = [];
        $stream = new EventStream(self::playback([
            ['data' => [self::event('1')], 'sync' => 's2', 'has_more' => false],
            ['data' => [self::event('2')], 'sync' => 's3', 'has_more' => false],
        ], $tokens), 's1');
        $stream->setSleeper(fn () => null);
        $stream->onSyncToken(function (string $token) use (&$saved, $stream) {
            $saved[] = [$token, $stream->getSyncToken()];
        });

        $stream->listen(fn () => null, 0, 2);

        $this->assertSame([['s2', 's2'], ['s3', 's3']], $saved);
    }

    public function testListenStoppingOnTheLastEventCommits(): void
    {
        $tokens = [];
        $stream = new EventStream(self::playback([
            ['data' => [self::event('1')], 'sync' => 's2', 'has_more' => false],
        ], $tokens), 's1');

        $stream->listen(fn () => false);

        $this->assertSame('s2', $stream->getSyncToken());
    }

    public function testEmptyPollsCommitOnTheirOwnOnlyWhenNothingAwaitsCommit(): void
    {
        $tokens = [];
        $stream = new EventStream(self::playback([
            ['data' => [], 'sync' => 's2', 'has_more' => false],
            ['data' => [self::event('1')], 'sync' => 's3', 'has_more' => false],
            ['data' => [], 'sync' => 's4', 'has_more' => false],
        ], $tokens), 's1');

        $stream->poll();
        $this->assertSame('s2', $stream->getSyncToken());

        $stream->poll();
        $stream->poll();
        $this->assertSame('s2', $stream->getSyncToken(), 'event 1 is still unacknowledged');

        $stream->commit();
        $this->assertSame('s4', $stream->getSyncToken());
    }

    public function testCommitRefusesWhilePendingEventsRemain(): void
    {
        $tokens = [];
        $stream = new EventStream(self::playback([
            ['data' => [self::event('1'), self::event('2')], 'sync' => 's2', 'has_more' => false],
        ], $tokens), 's1');
        $stream->listen(fn () => false);

        $this->expectException(LogicException::class);
        $stream->commit();
    }

    public function testFetchedEventsSurviveAFailureLaterInThePoll(): void
    {
        $tokens = [];
        $stream = new EventStream(self::playback([
            ['data' => [self::event('1')], 'sync' => 's2', 'has_more' => true],
            new ApiException('Server error', 500),
            ['data' => [self::event('2')], 'sync' => 's3', 'has_more' => false],
        ], $tokens), 's1');

        try {
            $stream->poll();
            $this->fail('Expected ApiException');
        } catch (ApiException) {
            $this->addToAssertionCount(1);
        }

        $events = $stream->poll();
        $this->assertSame(['1', '2'], array_map(fn ($e) => $e['resource']['gid'], $events));
        $this->assertSame(['s1', 's2', 's2'], $tokens);
    }
}
