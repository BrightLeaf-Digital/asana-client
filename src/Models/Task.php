<?php

namespace BrightleafDigital\Models;

/**
 * An Asana task.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Task extends AsanaResource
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
     * Whether the task is complete.
     */
    public function isCompleted(): ?bool
    {
        return $this->getBool('completed');
    }

    /**
     * When the task was completed (ISO 8601).
     */
    public function getCompletedAt(): ?string
    {
        return $this->getString('completed_at');
    }

    /**
     * Who completed the task.
     */
    public function getCompletedBy(): ?User
    {
        return $this->related('completed_by', User::class);
    }

    /**
     * Due date (YYYY-MM-DD).
     */
    public function getDueOn(): ?string
    {
        return $this->getString('due_on');
    }

    /**
     * Due date and time (ISO 8601).
     */
    public function getDueAt(): ?string
    {
        return $this->getString('due_at');
    }

    /**
     * Start date (YYYY-MM-DD).
     */
    public function getStartOn(): ?string
    {
        return $this->getString('start_on');
    }

    /**
     * Start date and time (ISO 8601).
     */
    public function getStartAt(): ?string
    {
        return $this->getString('start_at');
    }

    /**
     * When the task was created (ISO 8601).
     */
    public function getCreatedAt(): ?string
    {
        return $this->getString('created_at');
    }

    /**
     * When the task was last modified (ISO 8601).
     */
    public function getModifiedAt(): ?string
    {
        return $this->getString('modified_at');
    }

    /**
     * The assignee.
     */
    public function getAssignee(): ?User
    {
        return $this->related('assignee', User::class);
    }

    /**
     * The section in the assignee's My Tasks.
     */
    public function getAssigneeSection(): ?Section
    {
        return $this->related('assignee_section', Section::class);
    }

    /**
     * Approval status, for approval tasks.
     */
    public function getApprovalStatus(): ?string
    {
        return $this->getString('approval_status');
    }

    /**
     * The parent task, for subtasks.
     */
    public function getParent(): ?Task
    {
        return $this->related('parent', Task::class);
    }

    /**
     * Projects the task is in.
     *
     * @return list<Project>
     */
    public function getProjects(): array
    {
        return $this->relatedList('projects', Project::class);
    }

    /**
     * Tags on the task.
     *
     * @return list<Tag>
     */
    public function getTags(): array
    {
        return $this->relatedList('tags', Tag::class);
    }

    /**
     * Followers of the task.
     *
     * @return list<User>
     */
    public function getFollowers(): array
    {
        return $this->relatedList('followers', User::class);
    }

    /**
     * Tasks this task depends on.
     *
     * @return list<Task>
     */
    public function getDependencies(): array
    {
        return $this->relatedList('dependencies', Task::class);
    }

    /**
     * Tasks that depend on this task.
     *
     * @return list<Task>
     */
    public function getDependents(): array
    {
        return $this->relatedList('dependents', Task::class);
    }

    /**
     * The workspace.
     */
    public function getWorkspace(): ?Workspace
    {
        return $this->related('workspace', Workspace::class);
    }

    /**
     * Custom fields with their values on this task.
     *
     * @return list<CustomField>
     */
    public function getCustomFields(): array
    {
        return $this->relatedList('custom_fields', CustomField::class);
    }

    /**
     * Project and section memberships, as raw arrays of {project, section}.
     */
    public function getMemberships(): ?array
    {
        return $this->getArray('memberships');
    }

    /**
     * Number of subtasks.
     */
    public function getNumSubtasks(): ?int
    {
        return $this->getInt('num_subtasks');
    }

    /**
     * Number of likes.
     */
    public function getNumLikes(): ?int
    {
        return $this->getInt('num_likes');
    }

    /**
     * Whether the current user liked the task.
     */
    public function isLiked(): ?bool
    {
        return $this->getBool('liked');
    }

    /**
     * Time tracked on the task, in minutes.
     */
    public function getActualTimeMinutes(): ?float
    {
        return $this->getFloat('actual_time_minutes');
    }

    /**
     * Link to the task in Asana.
     */
    public function getPermalinkUrl(): ?string
    {
        return $this->getString('permalink_url');
    }

    /**
     * A custom field on this task, matched by GID or by name (GID is tried first).
     */
    public function getCustomField(string $gidOrName): ?CustomField
    {
        foreach ($this->getCustomFields() as $field) {
            if ($field->getGid() === $gidOrName) {
                return $field;
            }
        }
        foreach ($this->getCustomFields() as $field) {
            if ($field->getName() === $gidOrName) {
                return $field;
            }
        }
        return null;
    }

    /**
     * The value of a custom field on this task, matched by GID or name. See CustomField::getValue() for the
     * type returned for each field type. Null when the field is absent or empty.
     */
    public function getCustomFieldValue(string $gidOrName): mixed
    {
        return $this->getCustomField($gidOrName)?->getValue();
    }

    /**
     * Whether the task is a milestone.
     */
    public function isMilestone(): bool
    {
        return $this->getResourceSubtype() === 'milestone';
    }
}
