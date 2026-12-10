<?php

namespace BrightleafDigital\Models;

/**
 * An Asana workspace or organization.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Workspace extends AsanaResource
{
    /**
     * Email domains of the organization.
     *
     * @return list<string>
     */
    public function getEmailDomains(): array
    {
        return $this->getStringList('email_domains');
    }

    /**
     * Whether the workspace is an organization.
     */
    public function isOrganization(): ?bool
    {
        return $this->getBool('is_organization');
    }
}
