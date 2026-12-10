<?php

namespace BrightleafDigital\Models;

/**
 * A status update on a project, portfolio or goal.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class StatusUpdate extends AsanaResource
{
    /**
     * Title of the update.
     */
    public function getTitle(): ?string
    {
        return $this->getString('title');
    }

    /**
     * Plain text of the update.
     */
    public function getText(): ?string
    {
        return $this->getString('text');
    }

    /**
     * Rich text of the update.
     */
    public function getHtmlText(): ?string
    {
        return $this->getString('html_text');
    }

    /**
     * on_track, at_risk, off_track, on_hold, complete, achieved, partial, missed or dropped.
     */
    public function getStatusType(): ?string
    {
        return $this->getString('status_type');
    }

    /**
     * Author of the update.
     */
    public function getAuthor(): ?User
    {
        return $this->related('author', User::class);
    }

    /**
     * Who created the update.
     */
    public function getCreatedBy(): ?User
    {
        return $this->related('created_by', User::class);
    }

    /**
     * When the update was created (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * When the update was last modified (ISO 8601).
     */
    public function getModifiedAt(): ?string
    {
        return $this->getString('modified_at');
    }

    /**
     * The project, portfolio or goal the update is on.
     */
    public function getParent(): ?AsanaResource
    {
        return $this->related('parent');
    }
}
