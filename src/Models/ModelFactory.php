<?php

namespace BrightleafDigital\Models;

use InvalidArgumentException;

/**
 * Wraps API data in the model class matching its resource_type.
 *
 * ```php
 * $model = ModelFactory::make($client->tasks()->getTask($gid));          // Task
 * $models = ModelFactory::collection($client->tasks()->getTasksByProject($gid)); // list<Task>
 * ```
 *
 * Objects whose resource_type has no dedicated class, or that carry no resource_type (for example when opt_fields
 * left it out), become a plain {@see AsanaResource}. Register further classes with {@see self::register()}.
 */
final class ModelFactory
{
    /**
     * @var array<string, class-string<AsanaResource>>
     */
    private const DEFAULT_MAP = [
        'attachment' => Attachment::class,
        'custom_field' => CustomField::class,
        'enum_option' => EnumOption::class,
        'goal' => Goal::class,
        'job' => Job::class,
        'portfolio' => Portfolio::class,
        'project' => Project::class,
        'section' => Section::class,
        'status_update' => StatusUpdate::class,
        'story' => Story::class,
        'tag' => Tag::class,
        'task' => Task::class,
        'team' => Team::class,
        'user' => User::class,
        'webhook' => Webhook::class,
        'workspace' => Workspace::class,
    ];

    /**
     * Classes registered at runtime, overriding the defaults.
     * @var array<string, class-string<AsanaResource>>
     */
    private static array $customMap = [];

    /**
     * Wrap one object. Accepts a response body with the object under `data`, too.
     *
     * @param array $data
     * @return AsanaResource
     */
    public static function make(array $data): AsanaResource
    {
        if (isset($data['data']) && is_array($data['data']) && !array_is_list($data['data'])) {
            $data = $data['data'];
        }
        $class = self::classFor(is_string($data['resource_type'] ?? null) ? $data['resource_type'] : null);
        return new $class($data);
    }

    /**
     * Wrap every object of a list. Accepts a response body with the list under `data`, too.
     *
     * @param array $items
     * @return list<AsanaResource>
     */
    public static function collection(array $items): array
    {
        if (isset($items['data']) && is_array($items['data']) && array_is_list($items['data'])) {
            $items = $items['data'];
        }
        $models = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $models[] = self::make($item);
            }
        }
        return $models;
    }

    /**
     * The model class used for a resource_type.
     *
     * @param string|null $resourceType
     * @return class-string<AsanaResource>
     */
    public static function classFor(?string $resourceType): string
    {
        if ($resourceType === null) {
            return AsanaResource::class;
        }
        return self::$customMap[$resourceType] ?? self::DEFAULT_MAP[$resourceType] ?? AsanaResource::class;
    }

    /**
     * Use your own class for a resource_type, e.g. a subclass of Task with project-specific helpers.
     *
     * @param string $resourceType
     * @param string $class Name of a class extending AsanaResource.
     * @throws InvalidArgumentException If $class is not an AsanaResource.
     */
    public static function register(string $resourceType, string $class): void
    {
        if (!is_a($class, AsanaResource::class, true)) {
            throw new InvalidArgumentException($class . ' must extend ' . AsanaResource::class . '.');
        }
        self::$customMap[$resourceType] = $class;
    }

    /**
     * Drop every class registered with register().
     */
    public static function reset(): void
    {
        self::$customMap = [];
    }
}
