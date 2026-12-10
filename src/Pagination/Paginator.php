<?php

namespace BrightleafDigital\Pagination;

use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Models\AsanaResource;
use BrightleafDigital\Models\ModelFactory;
use Generator;
use InvalidArgumentException;
use IteratorAggregate;
use UnexpectedValueException;

/**
 * Lazily walks every page of an Asana collection endpoint.
 *
 * Asana paginates collections with an opaque `offset` token: each page carries
 * `next_page: {offset, path, uri}` until the last one, whose `next_page` is null. The paginator requests the
 * first page with `limit` set, then follows `next_page.offset` until the collection is exhausted, a page comes
 * back empty, or `$maxItems` items have been produced. Pages are only requested as they are consumed.
 *
 * Usually obtained from a service:
 *
 * ```php
 * foreach ($client->tasks()->paginate('getTasksByProject', [$projectGid]) as $task) {
 *     // every task in the project, fetched 100 at a time
 * }
 *
 * $first250 = $client->projects()->paginate('getProjects', [$ws], [], 250)->toArray();
 * ```
 *
 * Each foreach starts again from the first page. To resume a walk later, store {@see self::getNextOffset()} and
 * pass it back as the `offset` option. Offsets mark page boundaries, so resuming starts at the page after the last
 * one fetched: after a `break` in the middle of a page, the rest of that page is not returned again. Stop at a page
 * boundary (iterate {@see self::pages()}) when you need to resume exactly.
 *
 * getNextOffset() and getPagesFetched() describe the most recent walk of this instance; iterating the same
 * Paginator twice at once (nested or interleaved foreach) makes them describe whichever walk fetched last.
 *
 * @implements IteratorAggregate<int, array>
 */
final class Paginator implements IteratorAggregate
{
    public const DEFAULT_PAGE_SIZE = 100;
    public const MAX_PAGE_SIZE = 100;

    /**
     * @var callable(array): array
     */
    private $fetchPage;

    private array $options;
    private ?int $maxItems;
    private ?string $nextOffset = null;
    private int $pagesFetched = 0;

    /**
     * @param callable(array): array $fetchPage Requests one page. Receives the query options (including limit and
     *                                          offset) and returns the full decoded body: `data` plus `next_page`.
     * @param array $options Query options for every page. `limit` defaults to $pageSize; an `offset` starts the
     *                       walk part-way through.
     * @param int|null $maxItems Stop after this many items. Null for no limit.
     * @param int $pageSize Items per page (1-100) when $options has no `limit`.
     * @throws InvalidArgumentException If $pageSize or $maxItems is out of range.
     */
    public function __construct(
        callable $fetchPage,
        array $options = [],
        ?int $maxItems = null,
        int $pageSize = self::DEFAULT_PAGE_SIZE
    ) {
        if ($pageSize < 1 || $pageSize > self::MAX_PAGE_SIZE) {
            throw new InvalidArgumentException('Page size must be between 1 and ' . self::MAX_PAGE_SIZE . '.');
        }
        if ($maxItems !== null && $maxItems < 1) {
            throw new InvalidArgumentException('maxItems must be at least 1, or null for no limit.');
        }

        $options['limit'] ??= $pageSize;

        $this->fetchPage = $fetchPage;
        $this->options = $options;
        $this->maxItems = $maxItems;
    }

    /**
     * Iterate over every item of every page.
     *
     * @return Generator<int, array>
     * @throws ApiException
     * @throws RateLimitException
     */
    public function getIterator(): Generator
    {
        $count = 0;
        foreach ($this->pages() as $page) {
            foreach ($page as $item) {
                yield $count++ => $item;
            }
        }
    }

    /**
     * Iterate page by page. Each value is the `data` list of one page.
     *
     * With $maxItems set, the last page is cut so the total never exceeds it.
     *
     * @return Generator<int, array>
     * @throws ApiException
     * @throws RateLimitException
     * @throws UnexpectedValueException If a response has no list under `data`, i.e. the endpoint is not an Asana
     *                                  collection (for example the SCIM lists, which page with startIndex/count).
     */
    public function pages(): Generator
    {
        $options = $this->options;
        $remaining = $this->maxItems;
        $seenOffsets = [];
        $this->pagesFetched = 0;
        $this->nextOffset = null;

        while (true) {
            if ($remaining !== null && $remaining < (int) $options['limit']) {
                $options['limit'] = $remaining;
            }

            $body = ($this->fetchPage)($options);
            $this->pagesFetched++;

            if (!isset($body['data']) || !is_array($body['data']) || !array_is_list($body['data'])) {
                throw new UnexpectedValueException(
                    'The paginated endpoint did not return a list under "data". Paginator only walks Asana '
                    . 'collections (data + next_page); endpoints such as single-resource reads or the SCIM lists, '
                    . 'which page with startIndex/count, cannot be paginated with it.'
                );
            }
            $items = $body['data'];
            $this->nextOffset = self::extractOffset($body);

            if ($remaining !== null && count($items) > $remaining) {
                $items = array_slice($items, 0, $remaining);
            }

            if ($items !== []) {
                yield $items;
            }

            if ($remaining !== null) {
                $remaining -= count($items);
            }

            if (
                $items === []
                || $this->nextOffset === null
                || ($remaining !== null && $remaining <= 0)
                || isset($seenOffsets[$this->nextOffset])
            ) {
                return;
            }

            $seenOffsets[$this->nextOffset] = true;
            $options['offset'] = $this->nextOffset;
        }
    }

    /**
     * Fetch every remaining page and return all items in one list.
     *
     * @return array
     * @throws ApiException
     * @throws RateLimitException
     */
    public function toArray(): array
    {
        return iterator_to_array($this->getIterator(), false);
    }

    /**
     * Iterate over the items with a callback applied to each.
     *
     * @param callable(array): mixed $callback
     * @return Generator<int, mixed>
     * @throws ApiException
     * @throws RateLimitException
     */
    public function map(callable $callback): Generator
    {
        foreach ($this->getIterator() as $key => $item) {
            yield $key => $callback($item);
        }
    }

    /**
     * Iterate over the items as model objects (Task, Project, User...), chosen by each item's resource_type.
     *
     * @return Generator<int, AsanaResource>
     * @throws ApiException
     * @throws RateLimitException
     */
    public function models(): Generator
    {
        return $this->map([ModelFactory::class, 'make']);
    }

    /**
     * The offset of the page after the last one fetched, or null when the walk reached the end.
     *
     * After stopping early (break, maxItems), pass it as the `offset` option to carry on from there. It points at a
     * page boundary: items left unread in the current page after a `break` are not returned by the resumed walk.
     * Shared by every walk of this instance.
     */
    public function getNextOffset(): ?string
    {
        return $this->nextOffset;
    }

    /**
     * Number of pages requested by the most recent walk of this instance.
     */
    public function getPagesFetched(): int
    {
        return $this->pagesFetched;
    }

    /**
     * Read the next-page offset from a response body: `next_page.offset`, or the offset query parameter of
     * `next_page.path` / `next_page.uri` when the token is only given there.
     */
    private static function extractOffset(array $body): ?string
    {
        $nextPage = $body['next_page'] ?? null;
        if (!is_array($nextPage)) {
            return null;
        }

        if (isset($nextPage['offset']) && is_string($nextPage['offset']) && $nextPage['offset'] !== '') {
            return $nextPage['offset'];
        }

        foreach (['path', 'uri'] as $key) {
            if (isset($nextPage[$key]) && is_string($nextPage[$key])) {
                $query = parse_url($nextPage[$key], PHP_URL_QUERY);
                if (is_string($query)) {
                    parse_str($query, $params);
                    if (isset($params['offset']) && is_string($params['offset']) && $params['offset'] !== '') {
                        return $params['offset'];
                    }
                }
            }
        }

        return null;
    }
}
