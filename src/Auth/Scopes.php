<?php

namespace BrightleafDigital\Auth;

class Scopes
{
    // 🔹 Agents (AI Teammates)
    /**
     * - GET /workspaces/{workspace_gid}/agents
     * - GET /agents/{agent_gid}
     */
    public const AGENTS_READ = 'agents:read';

    // 🔹 Attachments

    /**
     * DELETE /attachments/{attachment_gid}
     */
    public const ATTACHMENTS_DELETE = 'attachments:delete';

    /**
     * - GET /attachments/{attachment_gid}
     * - GET /attachments
     */
    public const ATTACHMENTS_READ = 'attachments:read';

    /**
     * POST /attachments
     */
    public const ATTACHMENTS_WRITE = 'attachments:write';

    // 🔹 Custom Fields
    /**
     * - GET /custom_fields/{custom_field_gid}
     * - GET /workspaces/{workspace_gid}/custom_fields
     */
    public const CUSTOM_FIELDS_READ = 'custom_fields:read';
    /**
     * - POST /custom_fields
     * - PUT /custom_fields/{custom_field_gid}
     * - POST /custom_fields/{custom_field_gid}/enum_options
     * - POST /custom_fields/{custom_field_gid}/enum_options/insert
     * - PUT /enum_options/{enum_option_gid}
     */
    public const CUSTOM_FIELDS_WRITE = 'custom_fields:write';

    // 🔹 Custom Types
    /**
     * - GET /custom_types
     * - GET /custom_types/{custom_type_gid}
     *
     * Also required as a field-level scope for the `custom_type` field on tasks, projects and
     * portfolios, and for `custom_type_status_option` on tasks.
     */
    public const CUSTOM_TYPES_READ = 'custom_types:read';

    /**
     * 🔹 Goals
     * - GET /goals/{goal_gid}/custom_field_settings
     * - GET /goals/{goal_gid}
     * - GET /goals
     * - GET /goals/{goal_gid}/parentGoals
     */
    public const GOALS_READ = 'goals:read';

    /**
     * - POST /goals/{goal_gid}/addCustomFieldSetting
     * - POST /goals/{goal_gid}/removeCustomFieldSetting
     */
    public const GOALS_WRITE = 'goals:write';

    // 🔹 Jobs
    /**
     * GET /jobs/{job_gid}
     */
    public const JOBS_READ = 'jobs:read';

    // 🔹 Meetings
    /**
     * Read access to meeting transcripts.
     *
     * Asana's OpenAPI spec declares this scope, but no published operation requires it yet.
     */
    public const MEETING_TRANSCRIPTS_READ = 'meeting_transcripts:read';

    /**
     * Read access to meeting recaps.
     *
     * Asana's OpenAPI spec declares this scope, but no published operation requires it yet.
     */
    public const MEETINGS_READ = 'meetings:read';

    // 🔹 Notifications
    /**
     * GET /users/{user_gid}/notifications
     */
    public const NOTIFICATIONS_READ = 'notifications:read';

    /**
     * - POST /users/{user_gid}/notifications/markRead
     * - POST /users/{user_gid}/notifications/markUnread
     */
    public const NOTIFICATIONS_WRITE = 'notifications:write';

    // 🔹 Ooo entries
    /**
     * DELETE /ooo_entries/{ooo_entry_gid}
     */
    public const OOO_ENTRIES_DELETE = 'ooo_entries:delete';

    /**
     * - GET /ooo_entries/{ooo_entry_gid}
     * - GET /ooo_entries
     */
    public const OOO_ENTRIES_READ = 'ooo_entries:read';

    /**
     * - PUT /ooo_entries/{ooo_entry_gid}
     * - POST /ooo_entries
     */
    public const OOO_ENTRIES_WRITE = 'ooo_entries:write';

    // 🔹 Portfolios
    /**
     * - GET /portfolios/{portfolio_gid}/custom_field_settings
     * - GET /portfolios
     * - GET /portfolios/{portfolio_gid}
     * - GET /portfolios/{portfolio_gid}/items
     *
     * The `custom_type` field on portfolios additionally requires `custom_types:read`.
     */
    public const PORTFOLIOS_READ = 'portfolios:read';

    /**
     * - POST /portfolios
     * - PUT /portfolios/{portfolio_gid}
     * - POST /portfolios/{portfolio_gid}/addItem
     * - POST /portfolios/{portfolio_gid}/removeItem
     * - POST /portfolios/{portfolio_gid}/addCustomFieldSetting
     * - POST /portfolios/{portfolio_gid}/removeCustomFieldSetting
     */
    public const PORTFOLIOS_WRITE = 'portfolios:write';

    // 🔹 Project portfolio settings

    /**
     * - GET /project_portfolio_settings/{project_portfolio_setting_gid}
     * - GET /projects/{project_gid}/project_portfolio_settings
     * - GET /portfolios/{portfolio_gid}/project_portfolio_settings
     */
    public const PROJECT_PORTFOLIO_SETTINGS_READ = 'project_portfolio_settings:read';

    /**
     * PUT /project_portfolio_settings/{project_portfolio_setting_gid}
     */
    public const PROJECT_PORTFOLIO_SETTINGS_WRITE = 'project_portfolio_settings:write';

    /**
     * 🔹 Project Templates
     * - GET /project_templates/{project_template_gid}
     * - GET /project_templates
     * - GET /teams/{team_gid}/project_templates
     */
    public const PROJECT_TEMPLATES_READ = 'project_templates:read';

    // 🔹 Projects
    /**
     * DELETE /projects/{project_gid}
     */
    public const PROJECTS_DELETE = 'projects:delete';

    /**
     * - GET /projects/{project_gid}/custom_field_settings
     * - GET /projects
     * - GET /projects/{project_gid}
     * - GET /tasks/{task_gid}/projects
     * - GET /teams/{team_gid}/projects
     * - GET /workspaces/{workspace_gid}/projects
     * - GET /projects/{project_gid}/task_counts
     *
     * Also required for the opt-in `effective_memberships` field on tasks, together with
     * `project_sections:read`. The `custom_type` field on projects additionally requires
     * `custom_types:read`.
     */
    public const PROJECTS_READ = 'projects:read';

    /**
     * - POST /project_templates/{project_template_gid}/instantiateProject
     * - POST /projects
     * - PUT /projects/{project_gid}
     * - POST /projects/{project_gid}/duplicate
     * - POST /teams/{team_gid}/projects
     * - POST /workspaces/{workspace_gid}/projects
     * - POST /projects/{project_gid}/addCustomFieldSetting
     * - POST /projects/{project_gid}/removeCustomFieldSetting
     */
    public const PROJECTS_WRITE = 'projects:write';

    // 🔹 Records
    /**
     * DELETE /records/{record_gid}
     */
    public const RECORDS_DELETE = 'records:delete';

    /**
     * - GET /records/{record_gid}
     * - GET /tables/{table_gid}/records
     * - GET /workspaces/{workspace_gid}/records/search
     */
    public const RECORDS_READ = 'records:read';

    /**
     * - POST /records
     * - PUT /records/{record_gid}
     */
    public const RECORDS_WRITE = 'records:write';

    // 🔹 Roles
    /**
     * - GET /roles
     * - GET /roles/{role_gid}
     */
    public const ROLES_READ = 'roles:read';

    /**
     * - POST /roles
     * - PUT /roles/{role_gid}
     */
    public const ROLES_WRITE = 'roles:write';

    /**
     * DELETE /roles/{role_gid}
     */
    public const ROLES_DELETE = 'roles:delete';

    // 🔹 Stories
    /**
     * DELETE /stories/{story_gid}
     */
    public const STORIES_DELETE = 'stories:delete';

    /**
     * - GET /stories/{story_gid}
     * - GET /tasks/{task_gid}/stories
     * - GET /records/{record_gid}/stories
     */
    public const STORIES_READ = 'stories:read';

    /**
     * - PUT /stories/{story_gid}
     * - POST /tasks/{task_gid}/stories
     * - POST /records/{record_gid}/stories
     */
    public const STORIES_WRITE = 'stories:write';

    // 🔹 Tables
    /**
     * DELETE /tables/{table_gid}
     */
    public const TABLES_DELETE = 'tables:delete';

    /**
     * - GET /tables/{table_gid}
     * - GET /tables/{table_gid}/custom_field_settings
     * - GET /workspaces/{workspace_gid}/tables
     */
    public const TABLES_READ = 'tables:read';

    /**
     * - POST /tables
     * - PUT /tables/{table_gid}
     * - POST /tables/{table_gid}/addCustomFieldSetting
     * - POST /tables/{table_gid}/removeCustomFieldSetting
     */
    public const TABLES_WRITE = 'tables:write';

    // 🔹 Tags
    /**
     * - GET /tags
     * - GET /tags/{tag_gid}
     * - GET /tasks/{task_gid}/tags
     * - GET /workspaces/{workspace_gid}/tags
     */
    public const TAGS_READ = 'tags:read';
    /**
     * - POST /tags
     * - PUT /tags/{tag_gid}
     * - POST /workspaces/{workspace_gid}/tags
     */
    public const TAGS_WRITE = 'tags:write';

    // 🔹 Task custom types
    /**
     * Read access to task custom types.
     *
     * @deprecated Asana lists this scope as deprecated and available only to apps already using it.
     */
    public const TASK_CUSTOM_TYPES_READ = 'task_custom_types:read';

    // 🔹 Task templates
    /**
     * - GET /task_templates
     * - GET /task_templates/{task_template_gid}
     */
    public const TASK_TEMPLATES_READ = 'task_templates:read';

    // 🔹 Project Sections
    /**
     * Field-level scope for the `memberships` and `effective_memberships` fields on tasks.
     * Required alongside `projects:read` to access task membership data.
     */
    public const PROJECT_SECTIONS_READ = 'project_sections:read';

    // 🔹 Tasks
    /**
     * DELETE /tasks/{task_gid}
     */
    public const TASKS_DELETE = 'tasks:delete';

    /**
     * - GET /tasks
     * - GET /tasks/{task_gid}
     * - GET /projects/{project_gid}/tasks
     * - GET /sections/{section_gid}/tasks
     * - GET /tags/{tag_gid}/tasks
     * - GET /user_task_lists/{user_task_list_gid}/tasks
     * - GET /tasks/{task_gid}/subtasks
     * - GET /tasks/{task_gid}/dependencies
     * - GET /tasks/{task_gid}/dependents
     * - GET /workspaces/{workspace_gid}/tasks/custom_id/{custom_id}
     * - GET /workspaces/{workspace_gid}/tasks/search
     * - GET /user_task_lists/{user_task_list_gid}
     * - GET /users/{user_gid}/user_task_list
     *
     * The `custom_type` and `custom_type_status_option` fields additionally require
     * `custom_types:read`.
     */
    public const TASKS_READ = 'tasks:read';

    /**
     * - POST /sections/{section_gid}/addTask
     * - POST /tasks
     * - PUT /tasks/{task_gid}
     * - POST /tasks/{task_gid}/duplicate
     * - POST /tasks/{task_gid}/subtasks
     * - POST /tasks/{task_gid}/setParent
     * - POST /tasks/{task_gid}/addDependencies
     * - POST /tasks/{task_gid}/removeDependencies
     * - POST /tasks/{task_gid}/addDependents
     * - POST /tasks/{task_gid}/removeDependents
     * - POST /tasks/{task_gid}/addProject
     * - POST /tasks/{task_gid}/removeProject
     * - POST /tasks/{task_gid}/addTag
     * - POST /tasks/{task_gid}/removeTag
     * - POST /tasks/{task_gid}/addFollowers
     * - POST /tasks/{task_gid}/removeFollowers
     */
    public const TASKS_WRITE = 'tasks:write';

    /**
     * 🔹 Team Memberships
     * - GET /team_memberships/{team_membership_gid}
     * - GET /team_memberships
     * - GET /teams/{team_gid}/team_memberships
     * - GET /users/{user_gid}/team_memberships
     */
    public const TEAM_MEMBERSHIPS_READ = 'team_memberships:read';

    /**
     * 🔹 Teams
     * - GET /teams/{team_gid}/custom_field_settings
     * - GET /teams/{team_gid}
     * - GET /workspaces/{workspace_gid}/teams
     * - GET /users/{user_gid}/teams
     */
    public const TEAMS_READ = 'teams:read';

    // 🔹Time tracking categories

    /**
     * DELETE /time_tracking_categories/{time_tracking_category_gid}
     */
    public const TIME_TRACKING_CATEGORIES_DELETE = 'time_tracking_categories:delete';

    /**
     * - GET /time_tracking_categories/{time_tracking_category_gid}
     * - GET /time_tracking_categories/{time_tracking_category_gid}/time_tracking_entries
     * - GET /time_tracking_categories
     */
    public const TIME_TRACKING_CATEGORIES_READ = 'time_tracking_categories:read';

    /**
     * - PUT /time_tracking_categories/{time_tracking_category_gid}
     * - POST /time_tracking_categories
     */
    public const TIME_TRACKING_CATEGORIES_WRITE = 'time_tracking_categories:write';

    // 🔹 Time Periods
    /**
     * Field-level scope to access the `time_period` field on goals and the full TimePeriod object.
     * - GET /time_periods/{time_period_gid}
     * - GET /time_periods
     */
    public const TIME_PERIODS_READ = 'time_periods:read';

    /**
     * 🔹Time tracking entries
     * - GET /tasks/{task_gid}/time_tracking_entries
     * - GET /time_tracking_entries/{time_tracking_entry_gid}
     * - GET /time_tracking_entries
     */
    public const TIME_TRACKING_READ = 'time_tracking_entries:read';

    // 🔹 Timesheet approval statuses
    /**
     * - GET /timesheet_approval_statuses/{timesheet_approval_status_gid}
     * - GET /timesheet_approval_statuses
     */
    public const TIMESHEET_APPROVAL_STATUSES_READ = 'timesheet_approval_statuses:read';

    /**
     * - PUT /timesheet_approval_statuses/{timesheet_approval_status_gid}
     * - POST /timesheet_approval_statuses
     */
    public const TIMESHEET_APPROVAL_STATUSES_WRITE = 'timesheet_approval_statuses:write';

    /**
     * 🔹 Typeahead
     * GET /workspaces/{workspace_gid}/typeahead
     */
    public const WORKSPACE_TYPEAHEAD_READ = 'workspaces.typeahead:read';

    /**
     * 🔹 Users
     * - GET /users
     * - GET /users/{user_gid}
     * - GET /users/{user_gid}/favorites
     * - GET /teams/{team_gid}/users
     * - GET /workspaces/{workspace_gid}/users
     * - GET /workspaces/{workspace_gid}/users/{user_gid}
     */
    public const USERS_READ = 'users:read';

    // 🔹 Webhooks
    /**
     * DELETE /webhooks/{webhook_gid}
     */
    public const WEBHOOKS_DELETE = 'webhooks:delete';

    /**
     * - GET /webhooks
     * - GET /webhooks/{webhook_gid}
     */
    public const WEBHOOKS_READ = 'webhooks:read';
    /**
     * - POST /webhooks
     * - PUT /webhooks/{webhook_gid}
     */
    public const WEBHOOKS_WRITE = 'webhooks:write';

    /**
     * 🔹 Workspaces
     * - GET /workspaces
     * - GET /workspaces/{workspace_gid}
     */
    public const WORKSPACES_READ = 'workspaces:read';

    // 🔹 OpenID Connect
    /**
     * Provides access to OpenID Connect ID tokens and the OpenID Connect user info endpoint.
     */
    public const OPENID = 'openid';

    /**
     * Provides access to the user's email through the OpenID Connect user info endpoint.
     */
    public const EMAIL = 'email';

    /**
     * Provides access to the user's name and profile photo through the OpenID Connect user info endpoint.
     */
    public const PROFILE = 'profile';

    // 🔹 Full access
    /**
     * Access to every endpoint in the API reference. Asana assumes this scope when an authorization request names
     * no scopes; request it explicitly to keep a full-access app working if that default ever changes.
     */
    public const DEFAULT = 'default';
}
