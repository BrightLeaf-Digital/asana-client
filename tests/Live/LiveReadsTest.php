<?php

namespace BrightleafDigital\Tests\Live;

use BrightleafDigital\AsanaClient;
use BrightleafDigital\Exceptions\ApiException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Read-only requests against data that already exists in the workspace: users, teams, memberships, listings and
 * searches. Nothing is created or changed, and nothing read is printed.
 *
 * Each case is one or two requests. A request Asana refuses for the workspace's plan or the token's scopes
 * (HTTP 402/403) skips its case; LiveCoverage reports those operations as refused.
 */
class LiveReadsTest extends LiveTestCase
{
    /**
     * @return array<string, array{callable(AsanaClient, string, string, ?string): mixed}>
     */
    public static function reads(): array
    {
        $first = ['limit' => 1];

        return [
            'workspace' => [fn ($c, $ws) => $c->workspaces()->getWorkspace($ws)],
            'users of the workspace' => [fn ($c, $ws) => $c->users()->getUsersForWorkspace($ws, $first)],
            'users in the workspace (workspace service)' => [
                fn ($c, $ws) => $c->workspaces()->getUsersInWorkspace($ws, $first),
            ],
            'users filtered by workspace' => [fn ($c, $ws) => $c->users()->getUsers($ws, null, $first)],
            'user by gid' => [fn ($c, $ws, $me) => $c->users()->getUser($me)],
            'user in the workspace' => [fn ($c, $ws, $me) => $c->users()->getUserForWorkspace($ws, $me)],
            'favorites of the user' => [
                fn ($c, $ws, $me) => $c->users()->getUserFavorites(
                    $me,
                    ['resource_type' => 'project', 'workspace' => $ws]
                ),
            ],
            'favorites of the current user' => [
                fn ($c, $ws) => $c->users()->getCurrentUserFavorites(
                    ['resource_type' => 'project', 'workspace' => $ws]
                ),
            ],
            'teams of the workspace' => [fn ($c, $ws) => $c->teams()->getTeamsForWorkspace($ws, $first)],
            'teams in the workspace (workspace service)' => [
                fn ($c, $ws) => $c->workspaces()->getTeamsInWorkspace($ws, $first),
            ],
            'teams of the user' => [fn ($c, $ws) => $c->teams()->getTeamsForUser('me', $ws, $first)],
            'team' => [fn ($c, $ws, $me, $team) => $c->teams()->getTeam(self::need($team))],
            'users of the team' => [fn ($c, $ws, $me, $team) => $c->users()->getUsersForTeam(self::need($team))],
            'team memberships of the team' => [
                function ($c, $ws, $me, $team) {
                    $memberships = $c->teamMemberships()->getTeamMembershipsForTeam(self::need($team), ['limit' => 1]);
                    return $memberships === []
                        ? $memberships
                        : $c->teamMemberships()->getTeamMembership($memberships[0]['gid']);
                },
            ],
            'team memberships filtered by team' => [
                fn ($c, $ws, $me, $team) => $c->teamMemberships()->getTeamMemberships(
                    ['team' => self::need($team), 'limit' => 1]
                ),
            ],
            'team memberships of the user' => [
                fn ($c, $ws) => $c->teamMemberships()->getTeamMembershipsForUser('me', $ws, $first),
            ],
            'custom field settings of the team' => [
                fn ($c, $ws, $me, $team) => $c->customFieldSettings()->getCustomFieldSettingsForTeam(self::need($team)),
            ],
            'project templates of the team' => [
                fn ($c, $ws, $me, $team) => $c->projectTemplates()->getProjectTemplatesForTeam(self::need($team)),
            ],
            'projects of the team' => [
                fn ($c, $ws, $me, $team) => $c->projects()->getProjectsForTeam(self::need($team), $first),
            ],
            'workspace memberships of the user' => [
                function ($c) {
                    $memberships = $c->workspaceMemberships()->getWorkspaceMembershipsForUser('me', ['limit' => 1]);
                    return $memberships === []
                        ? $memberships
                        : $c->workspaceMemberships()->getWorkspaceMembership($memberships[0]['gid']);
                },
            ],
            'workspace memberships of the workspace' => [
                fn ($c, $ws) => $c->workspaceMemberships()->getWorkspaceMembershipsForWorkspace($ws, $first),
            ],
            'projects filtered by workspace' => [fn ($c, $ws) => $c->projects()->getProjects($ws, null, $first)],
            'projects of the workspace' => [fn ($c, $ws) => $c->projects()->getProjectsForWorkspace($ws, $first)],
            'projects in the workspace (workspace service)' => [
                fn ($c, $ws) => $c->workspaces()->getProjectsInWorkspace($ws, $first),
            ],
            'project search' => [
                fn ($c, $ws) => $c->projects()->searchProjects($ws, ['text' => self::NAME_PREFIX, 'limit' => 1]),
            ],
            'tags filtered by workspace' => [fn ($c, $ws) => $c->tags()->getTags($ws, $first)],
            'tags of the workspace' => [fn ($c, $ws) => $c->tags()->getTagsForWorkspace($ws, $first)],
            'custom fields of the workspace' => [
                fn ($c, $ws) => $c->customFields()->getCustomFieldsForWorkspace($ws, $first),
            ],
            'custom types of the workspace' => [
                function ($c, $ws) {
                    $types = $c->customTypes()->getCustomTypesForWorkspace($ws, ['limit' => 1]);
                    return $types === [] ? $types : $c->customTypes()->getCustomType($types[0]['gid']);
                },
            ],
            'time periods' => [
                function ($c, $ws) {
                    $periods = $c->timePeriods()->getTimePeriods($ws, ['limit' => 1]);
                    return $periods === [] ? $periods : $c->timePeriods()->getTimePeriod($periods[0]['gid']);
                },
            ],
            'portfolios of the user' => [fn ($c, $ws, $me) => $c->portfolios()->getPortfolios($ws, $me, $first)],
            'portfolio memberships of the user' => [
                fn ($c, $ws) => $c->portfolioMemberships()->getPortfolioMemberships(
                    ['user' => 'me', 'workspace' => $ws, 'limit' => 1]
                ),
            ],
            'goals of the workspace' => [fn ($c, $ws) => $c->goals()->getGoals(['workspace' => $ws, 'limit' => 1])],
            'project templates of the workspace' => [
                // An organization lists templates per team; a plain workspace lists them for the workspace.
                fn ($c, $ws, $me, $team) => $c->projectTemplates()->getProjectTemplates(
                    ($team !== null ? ['team' => $team] : ['workspace' => $ws]) + ['limit' => 1]
                ),
            ],
            'webhooks' => [fn ($c, $ws) => $c->webhooks()->getWebhooks($ws, $first)],
            'typeahead' => [
                fn ($c, $ws) => $c->typeahead()->typeaheadForWorkspace(
                    $ws,
                    ['resource_type' => 'user', 'query' => 'a', 'count' => 1]
                ),
            ],
            'task search' => [
                fn ($c, $ws) => $c->tasks()->searchTasks($ws, ['text' => self::NAME_PREFIX, 'limit' => 1]),
            ],
            'tasks assigned to the user' => [
                fn ($c, $ws) => $c->tasks()->getTasks(
                    ['assignee' => 'me', 'workspace' => $ws, 'completed_since' => 'now', 'limit' => 1]
                ),
            ],
            'user task list and its tasks' => [
                function ($c, $ws) {
                    $list = $c->userTaskLists()->getUserTaskListForUser('me', $ws);
                    $c->userTaskLists()->getUserTaskList($list['gid']);
                    return $c->tasks()->getTasksByUserTaskList(
                        $list['gid'],
                        ['completed_since' => 'now', 'limit' => 1]
                    );
                },
            ],
            'notifications of the user' => [fn ($c, $ws) => $c->notifications()->getNotifications($ws, 'me', $first)],
            'agents of the workspace' => [fn ($c, $ws) => $c->agents()->getAgentsInWorkspace($ws, $first)],
            'AI Studio runs' => [fn ($c, $ws) => $c->aiStudio()->getAiStudioRuns($ws, $first)],
            'AI Studio seats' => [fn ($c, $ws) => $c->aiStudio()->getAiStudioSeats($ws, $first)],
            'roles' => [
                function ($c, $ws) {
                    $roles = $c->roles()->getRoles($ws, ['limit' => 1]);
                    return $roles === [] ? $roles : $c->roles()->getRole($roles[0]['gid']);
                },
            ],
            'time tracking categories' => [
                fn ($c, $ws) => $c->timeTrackingCategories()->getTimeTrackingCategories($ws, $first),
            ],
            'time tracking entries of the user' => [
                fn ($c, $ws) => $c->timeTrackingEntries()->getTimeTrackingEntries(
                    ['user' => 'me', 'workspace' => $ws, 'limit' => 1]
                ),
            ],
            'timesheet approval statuses' => [
                fn ($c, $ws) => $c->timesheetApprovalStatuses()->getTimesheetApprovalStatuses(
                    ['workspace' => $ws, 'user' => 'me', 'limit' => 1]
                ),
            ],
            'allocations of the user' => [
                fn ($c, $ws, $me) => $c->allocations()->getAllocations(
                    ['assignee' => $me, 'workspace' => $ws, 'limit' => 1]
                ),
            ],
            'out-of-office entries of the user' => [
                fn ($c, $ws) => $c->oooEntries()->getOooEntries(['user' => 'me', 'workspace' => $ws, 'limit' => 1]),
            ],
            'tables of the workspace' => [fn ($c, $ws) => $c->tables()->getTablesForWorkspace($ws, $first)],
            'record search' => [
                fn ($c, $ws) => $c->records()->searchRecords($ws, ['text' => self::NAME_PREFIX, 'limit' => 1]),
            ],
            'audit log events' => [fn ($c, $ws) => $c->auditLog()->getAuditLogEvents($ws, $first)],
        ];
    }

    /**
     * @param callable(AsanaClient, string, string, ?string): mixed $read
     */
    #[DataProvider('reads')]
    public function testRead(callable $read): void
    {
        try {
            $result = $read(self::client(), self::workspaceGid(), self::userGid(), self::teamGid());
        } catch (ApiException $e) {
            if (in_array($e->getCode(), [402, 403], true)) {
                $this->markTestSkipped("Not available to this workspace or token (HTTP {$e->getCode()}).");
            }
            throw $e;
        }

        $this->assertIsArray($result);
    }

    /**
     * The team, or skip the case when the signed-in user belongs to none.
     */
    private static function need(?string $team): string
    {
        if ($team === null) {
            self::markTestSkipped('The signed-in user belongs to no team in this workspace.');
        }
        return $team;
    }
}
