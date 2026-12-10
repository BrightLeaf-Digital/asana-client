<?php

namespace BrightleafDigital\Models;

/**
 * An asynchronous job, such as a project duplication.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class Job extends AsanaResource
{
    /**
     * not_started, in_progress, succeeded or failed.
     */
    public function getStatus(): ?string
    {
        return $this->getString('status');
    }

    /**
     * The task created by the job.
     */
    public function getNewTask(): ?Task
    {
        return $this->related('new_task', Task::class);
    }

    /**
     * The project created by the job.
     */
    public function getNewProject(): ?Project
    {
        return $this->related('new_project', Project::class);
    }

    /**
     * The portfolio created by the job.
     */
    public function getNewPortfolio(): ?Portfolio
    {
        return $this->related('new_portfolio', Portfolio::class);
    }

    /**
     * The project template created by the job.
     */
    public function getNewProjectTemplate(): ?AsanaResource
    {
        return $this->related('new_project_template');
    }

    /**
     * Whether the job has finished, successfully or not.
     */
    public function isFinished(): bool
    {
        return in_array($this->getStatus(), ['succeeded', 'failed'], true);
    }
}
