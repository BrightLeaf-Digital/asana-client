<?php

namespace BrightleafDigital\Models;

use ArrayAccess;
use DateTimeImmutable;
use Exception;
use JsonSerializable;
use LogicException;

/**
 * Read-only wrapper around one Asana object.
 *
 * Models are an opt-in layer over the arrays the services return: the services keep returning arrays, and any
 * array can be wrapped when typed access is wanted.
 *
 * ```php
 * $task = Task::fromArray($client->tasks()->getTask($gid));
 * $task->getName();
 * $task->getAssignee()?->getName();
 * $task->getCustomFieldValue('Priority');
 *
 * // or let the resource_type pick the class
 * $model = ModelFactory::make($client->tasks()->getTask($gid));
 * ```
 *
 * Getters return null when a field is absent, which is common: Asana only returns the fields asked for with
 * opt_fields. Every field, including those without a getter, stays reachable through get(), array access
 * (`$task['name']`) and toArray(). Related objects are wrapped in their own models.
 *
 * @implements ArrayAccess<string, mixed>
 */
class AsanaResource implements ArrayAccess, JsonSerializable
{
    /**
     * The raw API data.
     */
    protected array $data;

    final public function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * Wrap API data in this model class.
     *
     * Accepts either the object itself or a response body that still has it under `data`.
     *
     * @param array $data
     * @return static
     */
    public static function fromArray(array $data): static
    {
        if (isset($data['data']) && is_array($data['data']) && !array_is_list($data['data'])) {
            $data = $data['data'];
        }
        return new static($data);
    }

    /**
     * Wrap a list of API objects in this model class.
     *
     * @param array $items
     * @return list<static>
     */
    public static function collection(array $items): array
    {
        $models = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $models[] = new static($item);
            }
        }
        return $models;
    }

    /**
     * The globally unique identifier.
     */
    public function getGid(): ?string
    {
        return $this->getString('gid');
    }

    /**
     * The type of object, e.g. "task".
     */
    public function getResourceType(): ?string
    {
        return $this->getString('resource_type');
    }

    /**
     * The subtype, e.g. "milestone" for a task or "comment_added" for a story.
     */
    public function getResourceSubtype(): ?string
    {
        return $this->getString('resource_subtype');
    }

    /**
     * The object's name. Not every resource type has one.
     */
    public function getName(): ?string
    {
        return $this->getString('name');
    }

    /**
     * Whether the API data contains the field, even with a null value.
     */
    public function has(string $field): bool
    {
        return array_key_exists($field, $this->data);
    }

    /**
     * Raw value of a field.
     *
     * @param string $field
     * @param mixed $default Returned when the field is absent or null.
     * @return mixed
     */
    public function get(string $field, mixed $default = null): mixed
    {
        return $this->data[$field] ?? $default;
    }

    /**
     * A date or date-time field (due_on, created_at...) as a DateTimeImmutable, or null when absent or invalid.
     */
    public function getDateTime(string $field): ?DateTimeImmutable
    {
        $value = $this->getString($field);
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }

    /**
     * The raw API data.
     */
    public function toArray(): array
    {
        return $this->data;
    }

    public function jsonSerialize(): array
    {
        return $this->data;
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->data[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->data[$offset] ?? null;
    }

    /**
     * @throws LogicException Models are read-only.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException(static::class . ' is read-only.');
    }

    /**
     * @throws LogicException Models are read-only.
     */
    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException(static::class . ' is read-only.');
    }

    protected function getString(string $field): ?string
    {
        $value = $this->data[$field] ?? null;
        return is_scalar($value) ? (string) $value : null;
    }

    protected function getBool(string $field): ?bool
    {
        $value = $this->data[$field] ?? null;
        return is_bool($value) ? $value : null;
    }

    protected function getInt(string $field): ?int
    {
        $value = $this->data[$field] ?? null;
        return is_numeric($value) ? (int) $value : null;
    }

    protected function getFloat(string $field): ?float
    {
        $value = $this->data[$field] ?? null;
        return is_numeric($value) ? (float) $value : null;
    }

    protected function getArray(string $field): ?array
    {
        $value = $this->data[$field] ?? null;
        return is_array($value) ? $value : null;
    }

    /**
     * @return list<string>
     */
    protected function getStringList(string $field): array
    {
        return array_values(array_filter($this->getArray($field) ?? [], 'is_string'));
    }

    /**
     * A related object, wrapped in $class, or in the class matching its resource_type when $class is null.
     *
     * @template T of AsanaResource
     * @param string $field
     * @param class-string<T>|null $class
     * @return ($class is null ? AsanaResource|null : T|null)
     */
    protected function related(string $field, ?string $class = null): ?AsanaResource
    {
        $value = $this->getArray($field);
        if ($value === null || $value === []) {
            return null;
        }
        return $class === null ? ModelFactory::make($value) : new $class($value);
    }

    /**
     * A list of related objects, wrapped in $class, or in the class matching each resource_type when null.
     *
     * @template T of AsanaResource
     * @param string $field
     * @param class-string<T>|null $class
     * @return ($class is null ? list<AsanaResource> : list<T>)
     */
    protected function relatedList(string $field, ?string $class = null): array
    {
        $items = $this->getArray($field) ?? [];
        return $class === null ? ModelFactory::collection($items) : $class::collection($items);
    }
}
