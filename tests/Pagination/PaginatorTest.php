<?php

namespace BrightleafDigital\Tests\Pagination;

use BrightleafDigital\Api\EventsApiService;
use BrightleafDigital\Api\ProjectApiService;
use BrightleafDigital\Api\ScimApiService;
use BrightleafDigital\Api\TaskApiService;
use BrightleafDigital\Models\Task;
use BrightleafDigital\Pagination\Paginator;
use BrightleafDigital\Tests\Support\MockAsana;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class PaginatorTest extends TestCase
{
    /**
     * A fake collection of $total items served $limit at a time with offset tokens "o<n>".
     *
     * @param list<array> $calls Receives the options of each call.
     */
    private static function fakeEndpoint(int $total, array &$calls): callable
    {
        return function (array $options) use ($total, &$calls): array {
            $calls[] = $options;
            $start = isset($options['offset']) ? (int) substr($options['offset'], 1) : 0;
            $limit = (int) $options['limit'];
            $items = [];
            for ($i = $start; $i < min($total, $start + $limit); $i++) {
                $items[] = ['gid' => (string) $i];
            }
            $next = $start + $limit < $total ? ['offset' => 'o' . ($start + $limit)] : null;
            return ['data' => $items, 'next_page' => $next];
        };
    }

    public function testIteratesAcrossAllPages(): void
    {
        $calls = [];
        $paginator = new Paginator(self::fakeEndpoint(250, $calls), ['project' => '1']);

        $gids = array_map(fn (array $item) => $item['gid'], $paginator->toArray());

        $this->assertSame(array_map('strval', range(0, 249)), $gids);
        $this->assertCount(3, $calls);
        $this->assertSame(['project' => '1', 'limit' => 100], $calls[0]);
        $this->assertSame(['project' => '1', 'limit' => 100, 'offset' => 'o100'], $calls[1]);
        $this->assertSame('o200', $calls[2]['offset']);
        $this->assertNull($paginator->getNextOffset());
        $this->assertSame(3, $paginator->getPagesFetched());
    }

    public function testKeysAreSequentialAcrossPages(): void
    {
        $calls = [];
        $paginator = new Paginator(self::fakeEndpoint(5, $calls), [], null, 2);

        $this->assertSame([0, 1, 2, 3, 4], array_keys(iterator_to_array($paginator)));
    }

    public function testPagesAreFetchedLazily(): void
    {
        $calls = [];
        $paginator = new Paginator(self::fakeEndpoint(1000, $calls));

        foreach ($paginator as $index => $item) {
            if ($index === 150) {
                break;
            }
        }

        $this->assertCount(2, $calls);
        $this->assertSame('o200', $paginator->getNextOffset());
    }

    public function testMaxItemsStopsEarlyAndShrinksTheLastPage(): void
    {
        $calls = [];
        $paginator = new Paginator(self::fakeEndpoint(1000, $calls), [], 130);

        $items = $paginator->toArray();

        $this->assertCount(130, $items);
        $this->assertCount(2, $calls);
        $this->assertSame(30, $calls[1]['limit']);
        $this->assertSame('o130', $paginator->getNextOffset(), 'can resume where it stopped');
    }

    public function testExplicitLimitAndOffsetAreKept(): void
    {
        $calls = [];
        $paginator = new Paginator(self::fakeEndpoint(10, $calls), ['limit' => 4, 'offset' => 'o4']);

        $this->assertCount(6, $paginator->toArray());
        $this->assertSame(['limit' => 4, 'offset' => 'o4'], $calls[0]);
    }

    public function testPagesYieldsEachPage(): void
    {
        $calls = [];
        $paginator = new Paginator(self::fakeEndpoint(5, $calls), [], null, 2);

        $sizes = array_map('count', iterator_to_array($paginator->pages(), false));

        $this->assertSame([2, 2, 1], $sizes);
    }

    public function testEachIterationStartsOver(): void
    {
        $calls = [];
        $paginator = new Paginator(self::fakeEndpoint(3, $calls));

        $this->assertCount(3, $paginator->toArray());
        $this->assertCount(3, $paginator->toArray());
        $this->assertCount(2, $calls);
    }

    public function testOffsetIsReadFromPathWhenMissing(): void
    {
        $responses = [
            ['data' => [['gid' => '1']], 'next_page' => ['path' => '/tasks?limit=1&offset=abc']],
            ['data' => [['gid' => '2']], 'next_page' => null],
        ];
        $calls = [];
        $paginator = new Paginator(function (array $options) use (&$responses, &$calls) {
            $calls[] = $options;
            return array_shift($responses);
        });

        $this->assertCount(2, $paginator->toArray());
        $this->assertSame('abc', $calls[1]['offset']);
    }

    public function testStopsOnEmptyPageEvenWithNextPage(): void
    {
        $calls = 0;
        $paginator = new Paginator(function () use (&$calls) {
            $calls++;
            return ['data' => [], 'next_page' => ['offset' => 'more']];
        });

        $this->assertSame([], $paginator->toArray());
        $this->assertSame(1, $calls);
    }

    public function testStopsWhenTheSameOffsetRepeats(): void
    {
        $calls = 0;
        $paginator = new Paginator(function () use (&$calls) {
            $calls++;
            return ['data' => [['gid' => (string) $calls]], 'next_page' => ['offset' => 'same']];
        });

        $this->assertCount(2, $paginator->toArray());
        $this->assertSame(2, $calls);
    }

    public function testNonPaginatedResponsesGiveOnePage(): void
    {
        $paginator = new Paginator(fn () => ['data' => [['gid' => '1'], ['gid' => '2']]]);

        $this->assertCount(2, $paginator->toArray());
        $this->assertNull($paginator->getNextOffset());
    }

    public function testMapAndModels(): void
    {
        $paginator = new Paginator(fn () => ['data' => [
            ['gid' => '1', 'resource_type' => 'task', 'name' => 'A'],
            ['gid' => '2', 'resource_type' => 'task', 'name' => 'B'],
        ]]);

        $this->assertSame(['A', 'B'], iterator_to_array($paginator->map(fn ($t) => $t['name']), false));

        $models = iterator_to_array($paginator->models(), false);
        $this->assertContainsOnlyInstancesOf(Task::class, $models);
        $this->assertSame('B', $models[1]->getName());
    }

    public function testInvalidPageSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Paginator(fn () => [], [], null, 101);
    }

    public function testInvalidMaxItems(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Paginator(fn () => [], [], 0);
    }

    public function testServicePaginateWalksARealEndpoint(): void
    {
        $mock = new MockAsana([
            MockAsana::json(200, ['data' => [['gid' => '1'], ['gid' => '2']], 'next_page' => [
                'offset' => 'tok2', 'path' => '/projects/9/tasks?limit=2&offset=tok2', 'uri' => 'https://x',
            ]]),
            MockAsana::json(200, ['data' => [['gid' => '3']], 'next_page' => null]),
        ]);
        $tasks = new TaskApiService($mock->client);

        $items = $tasks->paginate('getTasksByProject', ['9'], ['opt_fields' => 'name', 'limit' => 2])->toArray();

        $this->assertSame([['gid' => '1'], ['gid' => '2'], ['gid' => '3']], $items);
        $this->assertSame('projects/9/tasks', $mock->path(0));
        $this->assertSame(['opt_fields' => 'name', 'limit' => '2'], $mock->query(0));
        $this->assertSame(['opt_fields' => 'name', 'limit' => '2', 'offset' => 'tok2'], $mock->query(1));
    }

    public function testServicePaginateWithNullableLeadingArguments(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => [['gid' => '1']], 'next_page' => null])]);
        $projects = new ProjectApiService($mock->client);

        $this->assertCount(1, $projects->paginate('getProjects', ['5'])->toArray());
        $this->assertSame(['limit' => '100', 'workspace' => '5'], $mock->query(0));
    }

    public function testServicePaginateRejectsUnknownMethod(): void
    {
        $tasks = new TaskApiService((new MockAsana())->client);

        $this->expectException(InvalidArgumentException::class);
        $tasks->paginate('getAllTheThings');
    }

    public function testServicePaginateRejectsMethodsWithoutOptions(): void
    {
        $events = new EventsApiService((new MockAsana())->client);

        $this->expectException(InvalidArgumentException::class);
        $events->paginate('stream', ['1']);
    }

    public function testScimListsAreRefusedInsteadOfReturningNothing(): void
    {
        $mock = new MockAsana([MockAsana::json(200, [
            'schemas' => ['urn:ietf:params:scim:api:messages:2.0:ListResponse'],
            'totalResults' => 250,
            'startIndex' => 1,
            'itemsPerPage' => 100,
            'Resources' => [['id' => '1', 'userName' => 'a@example.test']],
        ])]);
        $scim = new ScimApiService($mock->client);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('SCIM');
        $scim->paginate('getUsers')->toArray();
    }

    public function testSingleResourceReadsAreRefused(): void
    {
        $paginator = new Paginator(fn () => ['data' => ['gid' => '1', 'name' => 'Not a list']]);

        $this->expectException(UnexpectedValueException::class);
        $paginator->toArray();
    }

    public function testBodiesWithoutDataAreRefused(): void
    {
        $paginator = new Paginator(fn () => ['something' => 'else']);

        $this->expectException(UnexpectedValueException::class);
        $paginator->toArray();
    }

    public function testServicePaginateRejectsTooManyArguments(): void
    {
        $tasks = new TaskApiService((new MockAsana())->client);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('takes 1 argument(s) before $options ($projectGid), but paginate() was given 2');
        $tasks->paginate('getTasksByProject', ['9', ['opt_fields' => 'name']]);
    }

    public function testServicePaginateRejectsMissingRequiredArguments(): void
    {
        $tasks = new TaskApiService((new MockAsana())->client);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('requires $projectGid');
        $tasks->paginate('getTasksByProject');
    }

    public function testServicePaginateRejectsNamedOptions(): void
    {
        $tasks = new TaskApiService((new MockAsana())->client);

        $this->expectException(InvalidArgumentException::class);
        $tasks->paginate('getTasksByProject', ['projectGid' => '9', 'options' => []]);
    }

    public function testServicePaginateAcceptsNamedLeadingArguments(): void
    {
        $mock = new MockAsana([MockAsana::json(200, ['data' => [['gid' => '1']], 'next_page' => null])]);
        $projects = new ProjectApiService($mock->client);

        $this->assertCount(1, $projects->paginate('getProjects', ['team' => '3'])->toArray());
        $this->assertSame(['limit' => '100', 'team' => '3'], $mock->query(0));
    }

    public function testResumingAfterABreakMidPageStartsAtTheNextPage(): void
    {
        $calls = [];
        $endpoint = self::fakeEndpoint(10, $calls);
        $first = new Paginator($endpoint, ['limit' => 4]);

        foreach ($first as $index => $item) {
            if ($index === 1) {
                break;
            }
        }

        $resumed = new Paginator($endpoint, ['limit' => 4, 'offset' => $first->getNextOffset()]);
        $gids = array_column($resumed->toArray(), 'gid');

        $this->assertSame(['4', '5', '6', '7', '8', '9'], $gids, 'items 2 and 3 of the first page are skipped');
    }

    public function testResumingFromAPageBoundaryLosesNothing(): void
    {
        $calls = [];
        $endpoint = self::fakeEndpoint(10, $calls);
        $first = new Paginator($endpoint, ['limit' => 4]);

        foreach ($first->pages() as $page) {
            break;
        }

        $resumed = new Paginator($endpoint, ['limit' => 4, 'offset' => $first->getNextOffset()]);
        $this->assertSame('4', $resumed->toArray()[0]['gid']);
    }
}
