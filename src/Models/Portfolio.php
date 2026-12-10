<?php

namespace BrightleafDigital\Models;

/**
 * An Asana portfolio.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Portfolio extends AsanaResource
{
    /**
     * Color of the portfolio.
     */
    public function getColor(): ?string
    {
        return $this->getString('color');
    }

    /**
     * Whether the portfolio is archived.
     */
    public function isArchived(): ?bool
    {
        return $this->getBool('archived');
    }

    /**
     * When the portfolio was created (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * Who created the portfolio.
     */
    public function getCreatedBy(): ?User
    {
        return $this->related('created_by', User::class);
    }

    /**
     * Due date (YYYY-MM-DD).
     */
    public function getDueOn(): ?string
    {
        return $this->getString('due_on');
    }

    /**
     * Start date (YYYY-MM-DD).
     */
    public function getStartOn(): ?string
    {
        return $this->getString('start_on');
    }

    /**
     * The portfolio owner.
     */
    public function getOwner(): ?User
    {
        return $this->related('owner', User::class);
    }

    /**
     * The workspace.
     */
    public function getWorkspace(): ?Workspace
    {
        return $this->related('workspace', Workspace::class);
    }

    /**
     * Members of the portfolio.
     *
     * @return list<User>
     */
    public function getMembers(): array
    {
        return $this->relatedList('members', User::class);
    }

    /**
     * The latest status update.
     */
    public function getCurrentStatusUpdate(): ?StatusUpdate
    {
        return $this->related('current_status_update', StatusUpdate::class);
    }

    /**
     * Custom fields with their values on this portfolio.
     *
     * @return list<CustomField>
     */
    public function getCustomFields(): array
    {
        return $this->relatedList('custom_fields', CustomField::class);
    }

    /**
     * Privacy setting of the portfolio.
     */
    public function getPrivacySetting(): ?string
    {
        return $this->getString('privacy_setting');
    }

    /**
     * Link to the portfolio in Asana.
     */
    public function getPermalinkUrl(): ?string
    {
        return $this->getString('permalink_url');
    }
}
