<?php

namespace BrightleafDigital\Models;

/**
 * A webhook subscription.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Webhook extends AsanaResource
{
    /**
     * Whether Asana is delivering events to the target.
     */
    public function isActive(): ?bool
    {
        return $this->getBool('active');
    }

    /**
     * The resource the webhook watches.
     */
    public function getResource(): ?AsanaResource
    {
        return $this->related('resource');
    }

    /**
     * URL events are delivered to.
     */
    public function getTarget(): ?string
    {
        return $this->getString('target');
    }

    /**
     * When the webhook was created (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * Last successful delivery (ISO 8601).
     */
    public function getLastSuccessAt(): ?string
    {
        return $this->getString('last_success_at');
    }

    /**
     * Last failed delivery (ISO 8601).
     */
    public function getLastFailureAt(): ?string
    {
        return $this->getString('last_failure_at');
    }

    /**
     * Error from the last failed delivery.
     */
    public function getLastFailureContent(): ?string
    {
        return $this->getString('last_failure_content');
    }

    /**
     * Event filters, as raw arrays.
     */
    public function getFilters(): ?array
    {
        return $this->getArray('filters');
    }
}
