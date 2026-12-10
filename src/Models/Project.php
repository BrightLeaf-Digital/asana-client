<?php

namespace BrightleafDigital\Models;

/**
 * An Asana project.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Project extends AsanaResource
{
    /**
     * Plain-text description.
     */
    public function getNotes(): ?string
    {
        return $this->getString('notes');
    }

    /**
     * Rich-text description.
     */
    public function getHtmlNotes(): ?string
    {
        return $this->getString('html_notes');
    }

    /**
     * Whether the project is archived.
     */
    public function isArchived(): ?bool
    {
        return $this->getBool('archived');
    }

    /**
     * Whether the project is complete.
     */
    public function isCompleted(): ?bool
    {
        return $this->getBool('completed');
    }

    /**
     * When the project was completed (ISO 8601).
     */
    public function getCompletedAt(): ?string
    {
        return $this->getString('completed_at');
    }

    /**
     * Who completed the project.
     */
    public function getCompletedBy(): ?User
    {
        return $this->related('completed_by', User::class);
    }

    /**
     * Color of the project.
     */
    public function getColor(): ?string
    {
        return $this->getString('color');
    }

    /**
     * Icon of the project.
     */
    public function getIcon(): ?string
    {
        return $this->getString('icon');
    }

    /**
     * When the project was created (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * When the project was last modified (ISO 8601).
     */
    public function getModifiedAt(): ?string
    {
        return $this->getString('modified_at');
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
     * Default view: list, board, calendar or timeline.
     */
    public function getDefaultView(): ?string
    {
        return $this->getString('default_view');
    }

    /**
     * Privacy setting of the project.
     */
    public function getPrivacySetting(): ?string
    {
        return $this->getString('privacy_setting');
    }

    /**
     * The project owner.
     */
    public function getOwner(): ?User
    {
        return $this->related('owner', User::class);
    }

    /**
     * The team the project is shared with.
     */
    public function getTeam(): ?Team
    {
        return $this->related('team', Team::class);
    }

    /**
     * The workspace.
     */
    public function getWorkspace(): ?Workspace
    {
        return $this->related('workspace', Workspace::class);
    }

    /**
     * Members of the project.
     *
     * @return list<User>
     */
    public function getMembers(): array
    {
        return $this->relatedList('members', User::class);
    }

    /**
     * Followers of the project.
     *
     * @return list<User>
     */
    public function getFollowers(): array
    {
        return $this->relatedList('followers', User::class);
    }

    /**
     * The latest status update.
     */
    public function getCurrentStatusUpdate(): ?StatusUpdate
    {
        return $this->related('current_status_update', StatusUpdate::class);
    }

    /**
     * Custom field settings, as raw arrays.
     */
    public function getCustomFieldSettings(): ?array
    {
        return $this->getArray('custom_field_settings');
    }

    /**
     * Custom fields with their values on this project.
     *
     * @return list<CustomField>
     */
    public function getCustomFields(): array
    {
        return $this->relatedList('custom_fields', CustomField::class);
    }

    /**
     * Link to the project in Asana.
     */
    public function getPermalinkUrl(): ?string
    {
        return $this->getString('permalink_url');
    }
}
