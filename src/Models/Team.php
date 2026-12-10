<?php

namespace BrightleafDigital\Models;

/**
 * An Asana team.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Team extends AsanaResource
{
    /**
     * Plain-text description.
     */
    public function getDescription(): ?string
    {
        return $this->getString('description');
    }

    /**
     * Rich-text description.
     */
    public function getHtmlDescription(): ?string
    {
        return $this->getString('html_description');
    }

    /**
     * The organization the team belongs to.
     */
    public function getOrganization(): ?Workspace
    {
        return $this->related('organization', Workspace::class);
    }

    /**
     * Visibility: secret, request_to_join or public.
     */
    public function getVisibility(): ?string
    {
        return $this->getString('visibility');
    }

    /**
     * Link to the team in Asana.
     */
    public function getPermalinkUrl(): ?string
    {
        return $this->getString('permalink_url');
    }
}
