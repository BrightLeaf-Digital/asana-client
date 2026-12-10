<?php

namespace BrightleafDigital\Models;

/**
 * An event from the events API or a webhook delivery.
 *
 * Events have no gid or resource_type, so ModelFactory cannot detect them: wrap them with Event::fromArray() or
 * Event::collection().
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Event extends AsanaResource
{
    /**
     * The user who caused the event.
     */
    public function getUser(): ?User
    {
        return $this->related('user', User::class);
    }

    /**
     * The object the event is about.
     */
    public function getResource(): ?AsanaResource
    {
        return $this->related('resource');
    }

    /**
     * The parent of the object, for added/removed events.
     */
    public function getParent(): ?AsanaResource
    {
        return $this->related('parent');
    }

    /**
     * Deprecated by Asana: the resource type of the object.
     */
    public function getType(): ?string
    {
        return $this->getString('type');
    }

    /**
     * changed, added, removed, deleted or undeleted.
     */
    public function getAction(): ?string
    {
        return $this->getString('action');
    }

    /**
     * When the event happened (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * What changed, for changed events: field, action, new_value, added_value, removed_value.
     */
    public function getChange(): ?array
    {
        return $this->getArray('change');
    }
}
