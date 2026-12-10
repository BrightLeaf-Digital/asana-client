<?php

namespace BrightleafDigital\Models;

/**
 * An Asana user.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class User extends AsanaResource
{
    /**
     * Email address.
     */
    public function getEmail(): ?string
    {
        return $this->getString('email');
    }

    /**
     * Photo URLs keyed by size (image_21x21 ... image_1024x1024).
     */
    public function getPhoto(): ?array
    {
        return $this->getArray('photo');
    }

    /**
     * Workspaces the user belongs to.
     *
     * @return list<Workspace>
     */
    public function getWorkspaces(): array
    {
        return $this->relatedList('workspaces', Workspace::class);
    }

    /**
     * URL of the user's photo in one size, or null.
     *
     * @param string $size One of image_21x21, image_27x27, image_36x36, image_60x60, image_128x128,
     *                     image_1024x1024.
     */
    public function getPhotoUrl(string $size = 'image_128x128'): ?string
    {
        $url = $this->getPhoto()[$size] ?? null;
        return is_string($url) ? $url : null;
    }
}
