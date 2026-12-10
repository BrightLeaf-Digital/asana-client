<?php

namespace BrightleafDigital\Models;

/**
 * An Asana tag.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Tag extends AsanaResource
{
    /**
     * Color of the tag.
     */
    public function getColor(): ?string
    {
        return $this->getString('color');
    }

    /**
     * Description of the tag.
     */
    public function getNotes(): ?string
    {
        return $this->getString('notes');
    }

    /**
     * When the tag was created (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * The workspace.
     */
    public function getWorkspace(): ?Workspace
    {
        return $this->related('workspace', Workspace::class);
    }

    /**
     * Followers of the tag.
     *
     * @return list<User>
     */
    public function getFollowers(): array
    {
        return $this->relatedList('followers', User::class);
    }

    /**
     * Link to the tag in Asana.
     */
    public function getPermalinkUrl(): ?string
    {
        return $this->getString('permalink_url');
    }
}
