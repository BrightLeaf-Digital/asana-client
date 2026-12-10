<?php

namespace BrightleafDigital\Models;

/**
 * A section of a project.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Section extends AsanaResource
{
    /**
     * When the section was created (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * The project the section belongs to.
     */
    public function getProject(): ?Project
    {
        return $this->related('project', Project::class);
    }
}
