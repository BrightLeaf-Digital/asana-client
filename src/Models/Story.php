<?php

namespace BrightleafDigital\Models;

/**
 * A story: a comment or a system-generated activity entry on a task or other object.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Story extends AsanaResource
{
    /**
     * Plain text of the story.
     */
    public function getText(): ?string
    {
        return $this->getString('text');
    }

    /**
     * Rich text of a comment.
     */
    public function getHtmlText(): ?string
    {
        return $this->getString('html_text');
    }

    /**
     * When the story was created (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * Author of the story.
     */
    public function getCreatedBy(): ?User
    {
        return $this->related('created_by', User::class);
    }

    /**
     * comment or system.
     */
    public function getType(): ?string
    {
        return $this->getString('type');
    }

    /**
     * Whether the comment is pinned.
     */
    public function isPinned(): ?bool
    {
        return $this->getBool('is_pinned');
    }

    /**
     * Whether the comment was edited.
     */
    public function isEdited(): ?bool
    {
        return $this->getBool('is_edited');
    }

    /**
     * The object the story is on.
     */
    public function getTarget(): ?Task
    {
        return $this->related('target', Task::class);
    }

    /**
     * Number of likes.
     */
    public function getNumLikes(): ?int
    {
        return $this->getInt('num_likes');
    }

    /**
     * Whether the story is a user comment rather than system activity.
     */
    public function isComment(): bool
    {
        return $this->getType() === 'comment' || $this->getResourceSubtype() === 'comment_added';
    }
}
