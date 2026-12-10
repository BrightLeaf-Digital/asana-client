<?php

namespace BrightleafDigital\Models;

/**
 * A file attached to a task, project or project brief.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Attachment extends AsanaResource
{
    /**
     * When the attachment was created (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * Temporary download URL (expires after a few minutes).
     */
    public function getDownloadUrl(): ?string
    {
        return $this->getString('download_url');
    }

    /**
     * Permanent URL, which requires an Asana login.
     */
    public function getPermanentUrl(): ?string
    {
        return $this->getString('permanent_url');
    }

    /**
     * URL to view the file.
     */
    public function getViewUrl(): ?string
    {
        return $this->getString('view_url');
    }

    /**
     * Where the file is stored: asana, dropbox, gdrive, onedrive, box, vimeo or external.
     */
    public function getHost(): ?string
    {
        return $this->getString('host');
    }

    /**
     * Size in bytes.
     */
    public function getSize(): ?int
    {
        return $this->getInt('size');
    }

    /**
     * Whether the attachment is connected to an app.
     */
    public function isConnectedToApp(): ?bool
    {
        return $this->getBool('connected_to_app');
    }

    /**
     * The object the file is attached to.
     */
    public function getParent(): ?AsanaResource
    {
        return $this->related('parent');
    }
}
