<?php

namespace BrightleafDigital\Models;

/**
 * An Asana goal.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Goal extends AsanaResource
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
     * Status: green, yellow, red, missed, achieved, partial, dropped, or null.
     */
    public function getStatus(): ?string
    {
        return $this->getString('status');
    }

    /**
     * Whether the goal belongs to the workspace rather than a team.
     */
    public function isWorkspaceLevel(): ?bool
    {
        return $this->getBool('is_workspace_level');
    }

    /**
     * The goal owner.
     */
    public function getOwner(): ?User
    {
        return $this->related('owner', User::class);
    }

    /**
     * The team, for team goals.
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
     * The time period of the goal.
     */
    public function getTimePeriod(): ?AsanaResource
    {
        return $this->related('time_period');
    }

    /**
     * The goal metric, as a raw array.
     */
    public function getMetric(): ?array
    {
        return $this->getArray('metric');
    }

    /**
     * Followers of the goal.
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
}
