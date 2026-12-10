<?php

namespace BrightleafDigital\Api;

use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Utils\ValidationTrait;
use BrightleafDigital\Exceptions\ValidationException;

class TaskApiService extends BaseApiService
{
    /**
     * Get multiple tasks
     * GET /tasks
     * Returns a list of tasks filtered by the specified criteria. This endpoint provides a way to get
     * multiple tasks in a single request according to your search parameters.
     * Rich text in text custom fields is opt-in through opt_fields=custom_fields.html_text_value.
     * html_text_value is read-only and nullable; text_value and display_value remain plain text.
     * API Documentation: https://developers.asana.com/reference/gettasks
     * @param array $options Query parameters to filter and format results:
     *
     * Filtering parameters:
     * - assignee (string): Filter tasks by assignee. Can be 'me', a user ID, or null.
     *   Example: "me" or "12345"
     * - project (string): Filter tasks by project. Can be project ID or null.
     *   Example: "67890"
     * - section (string): Filter tasks by section. Can be section ID or null.
     *   Example: "11111"
     * - workspace (string): Filter tasks by workspace. Can be workspace ID or null.
     *   Example: "22222"
     * - completed_since (string): ISO 8601 timestamp or 'now' for recently completed tasks.
     *   Example: "2024-01-01T00:00:00Z" or "now"
     * - modified_since (string): ISO 8601 timestamp for tasks modified after a time.
     *   Example: "2024-01-01T00:00:00Z"
     * - limit (int): Maximum number of tasks to return. Default is 20, max is 100
     * - offset (string): Offset token for pagination
     * - custom_type (string): Filter by custom type. Pass a custom type GID to return only tasks
     *   of that custom type (an unknown GID returns HTTP 400), or an empty string to return only
     *   tasks with no custom type assigned. Omit to skip custom type filtering.
     *   Until Asana flips the default on 2027-01-13, results that are not filtered by custom type
     *   exclude tasks whose custom type was created by an Asana product, unless the
     *   `include_asana_created_custom_types` feature flag is enabled via
     *   AsanaClient::enableFeatureFlag(). An explicit custom_type filter always returns matching
     *   tasks regardless of the flag
     *
     * Display parameters:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.name,completed,due_on,projects.name").
     *   `custom_type` and `custom_type_status_option` are opt-in and additionally require the
     *   `custom_types:read` scope
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of tasks with fields including:
     *   - gid: Unique identifier of the task
     *   - resource_type: Always "task"
     *   - resource_subtype: "default_task", "milestone", "approval" or "custom"
     *   - name: Name of the task
     *   - assignee: Object containing assignee details
     *   - completed: Boolean indicating if task is completed
     *   - due_on: Due date of the task
     *   - projects: Array of project objects this task belongs to
     *   - workspace: Object containing workspace details
     *   - created_at: Creation timestamp
     *   - modified_at: Last modification timestamp
     *   Additional fields as specified in opt_fields
     *
     * @throws ApiException If the API request fails due to:
     *
     * - Invalid parameter values
     * - Insufficient permissions
     * - Rate limiting
     * - Network connectivity issues
     * @throws RateLimitException
     */
    public function getTasks(array $options, int $responseType = HttpClientInterface::RESPONSE_DATA): array
    {
        return $this->getResources('tasks', $options, $responseType);
    }

    /**
     * Create a task
     * POST /tasks
     * Creates a new task in an Asana workspace or project. The task can be assigned to a specific user,
     * given a due date and notes, and added to projects and tags.
     * API Documentation: https://developers.asana.com/reference/createtask
     * @param array $data Data for creating the task. Supported fields include (but are not limited to):
     *                    Required:
     * - workspace (string): GID of workspace to create task in.
     *   Only required if no project or parent task is specified.
     *                    Optional:
     * - name (string): Name/title of the task
     * - assignee (string|null): GID of user to assign to, or null
     * - completed (bool): Whether the task is completed
     * - due_on (string|null): Due date in YYYY-MM-DD format
     * - due_at (string|null): Due date with time in UTC format
     * - followers (array): Array of user GIDs to add as followers
     * - notes (string): Task description/notes
     * - parent (string|null): GID of parent task for subtasks
     * - memberships (array): Array specifying project/section memberships for task. Format:
     *   [{"project": project_gid, "section": section_gid}]
     *                                         Section_gid is optional - if omitted task will be added to project root
     *                    Example: ["name" => "New task", "workspace" => "12345",
     *                             "memberships" => [["project" => "789", "section" => "101112"]]]
     * - custom_fields (array): Custom field GIDs mapped to values; text values are treated as plain text.
     * - html_custom_fields (array<string, string>): Text custom field GIDs mapped to rich text HTML.
     *   Values must be valid XML wrapped in <body></body> tags. Asana synchronizes the HTML and
     *   plain-text values; display_value remains plain text. Unsupported field types or invalid
     *   rich text are rejected by Asana with HTTP 400 (ApiException).
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     * - opt_pretty: Return formatted JSON
     *   Example: ["opt_fields" => "name,assignee,completed"]
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the created task details including:
     *   - gid: Unique identifier of the created task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed
     * - due_on: Due date of the task
     * - notes: Task description/notes
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If the API request fails due to:
     *
     * - Missing required fields
     * - Invalid field values
     * - Insufficient permissions
     * - Network connectivity issues
     * - Rate limiting
     * @throws RateLimitException
     */
    public function createTask(
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->createResource('tasks', $data, $options, $responseType);
    }

    /**
     * Get a task
     * GET /tasks/{task_gid}
     * Returns the complete task record for a single task. The task record includes
     * basic metadata (name, notes, completion status, etc.) along with any custom
     * fields, followers, assignee and more (or less) as requested via opt_fields.
     * Text custom fields include read-only html_text_value (string|null) by default.
     * text_value and display_value remain plain text.
     * API Documentation: https://developers.asana.com/reference/gettask
     * @param string $taskGid The unique global ID of the task to retrieve. This identifier
     *                        can be found in the task URL or returned from task-related API endpoints.
     *                        Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     *                        Common fields include: name, notes, assignee, completed, due_on,
     *                        projects, tags, workspace
     * - opt_pretty (bool): Returns formatted JSON if true
     *   Example: ["opt_fields" => "name,assignee,completed"]
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the task details including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed
     * - due_on: Due date of the task
     * - notes: Task description/notes
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - tags: Array of tag objects associated with the task
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     * - custom_fields: Array of custom field values. For a subtask this reflects the task's full
     *   effective project set (its direct projects plus the entire ancestor chain), so subtasks
     *   nested two or more levels deep may include entries that were previously absent
     * - followers: Array of follower objects
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If invalid task GID provided, insufficient permissions,
     *                          network issues, or rate limiting occurs
     * @throws ValidationException If task GID is empty
     * @throws RateLimitException
     */
    public function getTask(
        string $taskGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->getResource('tasks', $taskGid, $options, $responseType);
    }

    /**
     * Update a task
     * PUT /tasks/{task_gid}
     * Updates the properties of a task. Tasks can be updated to change things like their name,
     * assignee, completion state, due date, and other properties. Some of the properties that can be updated
     * are documented in the parameters section. For a complete list visit the official documentation.
     * Any unspecified fields remain unchanged.
     * API Documentation: https://developers.asana.com/reference/updatetask
     * @param string $taskGid The unique global ID of the task to update. This identifier can
     *                        be found in the task URL or returned from task-related API endpoints.
     *                        Example: "12345"
     * @param array $data The properties of the task to update. Can include:
     * - name (string): Name of the task
     * - assignee (string|null): GID of user to assign or null to unassign
     * - completed (bool): Whether the task is complete
     * - due_on (string|null): Due date in YYYY-MM-DD format
     * - due_at (string|null): Due date with time in UTC format
     * - notes (string): Task description/notes
     * - memberships (array): Array of project/section memberships. Each membership contains:
     * - project (string): GID of the project
     * - section (string, optional): GID of specific section to add task to
     *   Example: [
     *                        ["project" => "123", "section" => "456"],
     *                        ["project" => "789"] // Adds to project root if no section specified
     *                      ]
     *                    Example: ["name" => "Update Task", "completed" => true,
     *                             "memberships" => [["project" => "123", "section" => "456"]]]
     * - custom_fields (array): Custom field GIDs mapped to values; text values are treated as plain text.
     * - html_custom_fields (array<string, string>): Text custom field GIDs mapped to rich text HTML.
     *   Values must be valid XML wrapped in <body></body> tags. Asana synchronizes the HTML and
     *   plain-text values; display_value remains plain text. Unsupported field types or invalid
     *   rich text are rejected by Asana with HTTP 400 (ApiException).
     * @param array $options Optional parameters for the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     * - opt_pretty: Return formatted JSON
     *   Example: ["opt_fields" => "name,assignee,completed"]
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing updated task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the updated task details including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Updated name of the task
     * - assignee: Updated assignee object or null if unassigned
     * - completed: Updated completion status
     * - due_on: Updated due date of the task
     * - notes: Updated task description/notes
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp (updated)
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If invalid task GID provided, malformed data,
     *                         insufficient permissions, or network issues occur
     * @throws ValidationException If task GID is empty
     * @throws RateLimitException
     */
    public function updateTask(
        string $taskGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->updateResource('tasks', $taskGid, $data, $options, $responseType);
    }

    /**
     * Delete a task
     * DELETE /tasks/{task_gid}
     * Deletes a task and moves it to the trash of the user making the delete request.
     * Tasks can be recovered from the trash within 30 days. After 30 days, deleted tasks
     * are permanently removed from the system and cannot be recovered.
     * API Documentation: https://developers.asana.com/reference/deletetask
     * @param string $taskGid The unique global ID of the task to delete/trash.
     *                         This identifier can be found in the task URL or
     *                         returned from task-related API endpoints.
     *                         Example: "12345"
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful deletion
     * @throws ApiException If the API request fails due to:
     *
     * - Invalid task GID
     * - Insufficient permissions to delete/trash the task
     * - Network connectivity issues
     * - Rate limiting
     * @throws ValidationException If task GID is empty
     * @throws RateLimitException
     */
    public function deleteTask(string $taskGid, int $responseType = HttpClientInterface::RESPONSE_DATA): array
    {
        $this->validateGid($taskGid, 'Task GID');

        return $this->deleteResource('tasks', $taskGid, $responseType);
    }

    /**
     * Duplicate a task
     * POST /tasks/{task_gid}/duplicate
     * Creates and returns a job that will duplicate a task, copying its properties and memberships
     * to a new task. Fields like assignee, name, notes, projects, etc. can be overridden in the duplicated task.
     * API Documentation: https://developers.asana.com/reference/duplicatetask
     *
     * @param string $taskGid The unique global ID of the task to duplicate.
     *                        This identifier can be found in the task URL or returned from task-related API endpoints.
     *                        Example: "12345"
     * @param array $data Data for the duplicated task. Supported fields include:
     *                    Optional:
     * - name (string): Name of the new duplicated task.
     *   Example: "Duplicated Task Name"
     * - include (string): Comma-separated list of fields to duplicate.
     *   Possible values: "assignee", "attachments", "dates", "dependencies",
     *                      "followers", "notes", "parent", "projects", "subtasks", "tags"
     *                      Example: "assignee,notes,projects"
     *                    Example: ["name" => "Copy of Original Task", "include" => "assignee,notes,projects"]
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "gid,status,new_task.name")
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing job data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the duplication job details including:
     *   - gid: Unique identifier of the duplication job
     * - resource_type: Always "job"
     * - status: Current status of the job ("not_started", "in_progress", "succeeded", "failed")
     * - new_task: Object containing the new duplicated task details once duplication is complete
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function duplicateTask(
        string $taskGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/duplicate",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Roll up subtask dates for a task
     * POST /tasks/{task_gid}/rollup
     * Creates and returns a job that asynchronously reconciles the start and due dates of every parent
     * task in the subtask tree rooted at the given task so they cover their descendants' date range.
     * Runs bottom-up on nested hierarchies and includes completed subtasks. Undated parents are not
     * given dates. Use has_subtasks_date_mismatch (opt_fields) to detect tasks that need a rollup.
     * Requires the tasks:write scope and edit permission on the tasks' scheduling fields.
     * API Documentation: https://developers.asana.com/reference/rolluptask
     *
     * @param string $taskGid The unique global ID of the root task of the subtask tree to roll up.
     *                        Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "status,resource_subtype,dates_rollup_progress")
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type. By default, the job object:
     * - gid: Unique identifier of the rollup job (poll it with JobsApiService::getJob)
     * - resource_type: Always "job"
     * - resource_subtype: "rollup_task"
     * - status: Current status of the job ("not_started", "in_progress", "succeeded", "failed")
     *
     * @throws ApiException If the API request fails (e.g., 403 when the caller lacks edit rights
     *                      on the scheduling fields)
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function rollupTask(
        string $taskGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/rollup",
            ['query' => $options],
            $responseType
        );
    }

    /**
     * Get tasks from a project
     * GET /projects/{project_gid}/tasks
     * Returns compact task records that are contained within the specified project. Tasks can exist
     * in multiple projects at once. By default, tasks included are not sorted and basic task fields
     * are returned. Tasks may be filtered by specifying the query options.
     * Rich text in text custom fields is opt-in through opt_fields=custom_fields.html_text_value.
     * html_text_value is read-only and nullable; text_value and display_value remain plain text.
     * API Documentation: https://developers.asana.com/reference/gettasksforproject
     *
     * @param string $projectGid The unique global ID of the project to get tasks from.
     *                            This identifier can be found in the project URL or
     *                            returned from project-related API endpoints.
     *                            Example: "12345"
     * @param array $options Optional query parameters to customize the request:
     *
     * Filtering parameters:
     * - completed_since (string): ISO 8601 timestamp or 'now' for recently completed tasks
     * - limit (int): Maximum number of tasks to return. Default is 20, max is 100
     * - offset (string): Offset token for pagination
     *
     * Display parameters:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.name,completed,due_on,projects.name")
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of tasks with fields including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed
     * - due_on: Due date of the task
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getTasksByProject(
        string $projectGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($projectGid, 'Project GID');

        return $this->client->request('GET', "projects/$projectGid/tasks", ['query' => $options], $responseType);
    }

    /**
     * Get tasks from a section
     * GET /sections/{section_gid}/tasks
     * Returns a list of tasks in a section. Tasks can be placed into a section within a project.
     * This endpoint allows retrieving all tasks that are currently in a specific section.
     * Rich text in text custom fields is opt-in through opt_fields=custom_fields.html_text_value.
     * html_text_value is read-only and nullable; text_value and display_value remain plain text.
     * API Documentation: https://developers.asana.com/reference/gettasksforsection
     *
     * @param string $sectionGid The unique global ID of the section to query tasks from.
     *                           This identifier can be found in the section URL or
     *                           returned from section-related API endpoints.
     *                           Example: "12345"
     * @param array $options Optional parameters to customize the request:
     *
     * Filtering parameters:
     * - completed_since (string): ISO 8601 timestamp or 'now' for recently completed tasks
     * - limit (int): Maximum number of tasks to return. Default is 20, max is 100
     * - offset (string): Offset token for pagination
     *
     * Display parameters:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.name,completed,due_on,projects.name")
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of tasks with fields including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed
     * - due_on: Due date of the task
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getTasksBySection(
        string $sectionGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($sectionGid, 'Section GID');

        return $this->client->request('GET', "sections/$sectionGid/tasks", ['query' => $options], $responseType);
    }

    /**
     * Get tasks from a tag
     * GET /tags/{tag_gid}/tasks
     * Returns a list of all tasks with the specified tag. Tasks can have multiple tags
     * and this endpoint allows retrieving all tasks associated with a particular tag.
     * Rich text in text custom fields is opt-in through opt_fields=custom_fields.html_text_value.
     * html_text_value is read-only and nullable; text_value and display_value remain plain text.
     * API Documentation: https://developers.asana.com/reference/gettasksfortag
     *
     * @param string $tagGid The global identifier for the tag to query tasks from.
     *                        This identifier can be found in the tag URL or
     *                        returned from tag-related API endpoints.
     *                        Example: "12345"
     * @param array $options Optional parameters to customize the request:
     *
     * Filtering parameters:
     * - completed_since (string): ISO 8601 timestamp or 'now' for recently completed tasks
     * - limit (int): Maximum number of tasks to return. Default is 20, max is 100
     * - offset (string): Offset token for pagination
     *
     * Display parameters:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.name,completed,due_on,projects.name")
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of tasks with fields including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed
     * - due_on: Due date of the task
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - tags: Array of tag objects associated with the task
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getTasksByTag(
        string $tagGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($tagGid, 'Tag GID');

        return $this->client->request('GET', "tags/$tagGid/tasks", ['query' => $options], $responseType);
    }

    /**
     * Get tasks from a user task list
     * GET /user_task_lists/{user_task_list_gid}/tasks
     * Retrieves the compact list of tasks in a user's My Tasks list. The My Tasks list
     * represents the tasks assigned to a user that also appear in their My Tasks list.
     * Users can reorder their My Tasks list and specify custom sections to group tasks.
     * Rich text in text custom fields is opt-in through opt_fields=custom_fields.html_text_value.
     * html_text_value is read-only and nullable; text_value and display_value remain plain text.
     * API Documentation: https://developers.asana.com/reference/gettasksforusertasklist
     *
     * @param string $userTaskListGid The globally unique identifier for the user task list.
     *                                This can be found in the URL of a user's My Tasks list
     *                                or via the user_task_list endpoints.
     *                                Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - opt_pretty (bool): Returns formatted JSON if true
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     * - limit (int): Number of items to return per page (1-100)
     * - offset (string): Offset token for pagination
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of tasks with fields including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed
     * - due_on: Due date of the task
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getTasksByUserTaskList(
        string $userTaskListGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($userTaskListGid, 'User Task List GID');

        return $this->client->request(
            'GET',
            "user_task_lists/$userTaskListGid/tasks",
            ['query' => $options],
            $responseType
        );
    }

    /**
     * Get subtasks from a task
     * GET /tasks/{task_gid}/subtasks
     * Retrieves a compact list of all subtasks associated with the given task. A subtask is a task that
     * represents a breakdown of a larger task and maintains a parent-child relationship with its parent task.
     * Rich text in text custom fields is opt-in through opt_fields=custom_fields.html_text_value.
     * html_text_value is read-only and nullable; text_value and display_value remain plain text.
     * API Documentation: https://developers.asana.com/reference/getsubtasksfortask
     *
     * Subtasks inherit the projects of their ancestor tasks. The projects and memberships fields
     * still return direct memberships only; opt into effective_memberships to see inherited ones.
     *
     * @param string $taskGid The unique global ID of the parent task for which to retrieve subtasks.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param array $options Optional query parameters to customize the request. Supported parameters include:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     * - opt_pretty: Whether to return prettified JSON
     * - limit: The number of objects to return per page. Default: 20, Maximum: 100
     * - offset: Used for pagination, marks the beginning of page
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing subtask data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of subtasks with fields including:
     *   - gid: Unique identifier of the subtask
     * - resource_type: Always "task"
     * - name: Name of the subtask
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if subtask is completed
     * - due_on: Due date of the subtask
     * - parent: Object containing parent task details
     * - projects: Array of project objects this subtask belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getSubtasksFromTask(
        string $taskGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request('GET', "tasks/$taskGid/subtasks", ['query' => $options], $responseType);
    }

    /**
     * Create a subtask
     * POST /tasks/{task_gid}/subtasks
     * Creates and returns a subtask of an existing parent task. Creating a new subtask requires
     * providing the parent task's GID and basic details for the subtask like its name. The subtask
     * will be added to any projects the parent task is in.
     * API Documentation: https://developers.asana.com/reference/createsubtaskfortask
     *
     * @param string $taskGid The unique global ID of the parent task under which to create the subtask.
     *                        This identifier can be found in the task URL or via API responses.
     *                        Example: "12345"
     * @param array $data The data for creating the subtask. Supported fields include:
     *                    Optional:
     * - name (string): The name/title of the subtask.
     *   Example: "My Subtask"
     * - assignee (string): GID of user to assign to.
     *   Example: "67890"
     * - notes (string): Additional notes/description for the subtask.
     *   Example: "Detailed subtask description"
     * - due_on (string): Due date in YYYY-MM-DD format.
     *   Example: "2024-12-31"
     * - completed (boolean): Boolean for completion status.
     *   Example: false
     *                    Example: ["name" => "My Subtask", "assignee" => "67890", "due_on" => "2024-12-31"]
     * - custom_fields (array): Custom field GIDs mapped to values; text values are treated as plain text.
     * - html_custom_fields (array<string, string>): Text custom field GIDs mapped to rich text HTML.
     *   Values must be valid XML wrapped in <body></body> tags. Asana synchronizes the HTML and
     *   plain-text values; display_value remains plain text. Unsupported field types or invalid
     *   rich text are rejected by Asana with HTTP 400 (ApiException).
     * @param array $options Optional parameters to include with the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.name,completed,due_on,parent")
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing subtask data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the created subtask details including:
     *   - gid: Unique identifier of the created subtask
     * - resource_type: Always "task"
     * - name: Name of the subtask
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if subtask is completed
     * - due_on: Due date of the subtask
     * - parent: Object containing parent task details
     * - projects: Array of project objects this subtask belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function createSubtaskForTask(
        string $taskGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/subtasks",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Set the parent of a task
     * POST /tasks/{task_gid}/setParent
     * Changes the parent of a task by specifying a new parent task. Tasks can
     * only have one parent at a time, and a task cannot be made its own parent. Setting parent to null makes
     * the task a top-level task.
     * API Documentation: https://developers.asana.com/reference/setparentfortask
     *
     * @param string $taskGid Global ID of the task whose parent will be changed. Can be found in the
     *                        task URL or via API responses. Example: "12345"
     * @param array $data Data payload specifying the parent task.
     *                    Required:
     * - parent (string|null): GID of the new parent task, or null to make top-level.
     *   Optional:
     * - insert_before (string|null): GID of task to insert before, null for top
     * - insert_after (string|null): GID of task to insert after, null for bottom
     *   Example: ["parent" => "67890"] or
     *                            ["parent" => "67890", "insert_before" => "12345"] or
     *                            ["parent" => null, "insert_after" => "12345"]
     * @param array $options Additional request parameters:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     * - opt_pretty: Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing updated task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the updated task details including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - parent: Object containing parent task details (or null if top-level)
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function setParentForTask(
        string $taskGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/setParent",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Get dependencies from a task
     * GET /tasks/{task_gid}/dependencies
     * Returns a compact list of tasks that this task depends on. A task's dependencies are those tasks that need to be
     * completed before the task itself can be completed. For example, if task A is a dependency of task B, then task B
     * cannot be marked complete until task A is first completed.
     * API Documentation: https://developers.asana.com/reference/getdependenciesfortask
     *
     * @param string $taskGid The unique global ID of the task from which to fetch dependencies.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param array $options Optional query parameters to customize the request. Supported parameters include:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     * - opt_pretty: Whether to return prettified JSON
     * - limit: The number of objects to return per page. Default: 20, Maximum: 100
     * - offset: Used for pagination, marks the beginning of page
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing dependency data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of dependency tasks with fields including:
     *   - gid: Unique identifier of the dependency task
     * - resource_type: Always "task"
     * - name: Name of the dependency task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if dependency task is completed
     * - due_on: Due date of the dependency task
     * - projects: Array of project objects this dependency task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getDependenciesFromTask(
        string $taskGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request('GET', "tasks/$taskGid/dependencies", ['query' => $options], $responseType);
    }

    /**
     * Set dependencies for a task
     * POST /tasks/{task_gid}/addDependencies
     * Marks other tasks as dependencies of this task. Dependencies must be completed before the task
     * can be completed. A task can have multiple dependencies and dependencies can be chained
     * (i.e., a dependency can have its own dependencies). There is a limit of 30 total dependencies
     * and dependents combined per task.
     * API Documentation: https://developers.asana.com/reference/adddependenciesfortask
     *
     * @param string $taskGid The unique global ID of the task to set dependencies for.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param array $data An array containing dependencies to add. Must include:
     * - dependencies (array): Array of task GIDs to set as dependencies.
     *   Each GID must be a string representing a valid task.
     *                      Example: ['1234', '5678']
     *                    Note: There is a limit of 30 total dependencies and dependents combined per task.
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful addition of dependencies
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function setDependenciesForTask(
        string $taskGid,
        array $data,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/addDependencies",
            ['json' => ['data' => $data]],
            $responseType
        );
    }

    /**
     * Unlink dependencies from a task
     * POST /tasks/{task_gid}/removeDependencies
     * Removes the specified dependencies from a task. Dependencies are the tasks that need to be
     * completed before the current task can begin. For example, if task A is a dependency of task B,
     * then task A must be finished before task B can be started. A task can't be dependent on itself
     * or create a circular dependency chain.
     * API Documentation: https://developers.asana.com/reference/removedependenciesfortask
     *
     * @param string $taskGid The unique global ID of the task from which to remove dependencies.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param array $data An array containing dependencies to remove. Must include:
     * - dependencies (array): Array of task GIDs to remove as dependencies.
     *   Each GID must be a string representing a valid task.
     *                      Example: ['1234', '5678']
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful removal of dependencies
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function unlinkDependenciesFromTask(
        string $taskGid,
        array $data,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/removeDependencies",
            ['json' => ['data' => $data]],
            $responseType
        );
    }

    /**
     * Get dependents from a task
     * GET /tasks/{task_gid}/dependents
     * Returns a compact list of tasks that are dependents of this task. A task's dependents
     * are those tasks that depend on this task's completion. For instance, if task B depends on task A,
     * task B cannot be started until task A is completed. In this case, task A would return task B
     * as its dependent.
     * API Documentation: https://developers.asana.com/reference/getdependentsfortask
     *
     * @param string $taskGid The unique global ID of the task from which to fetch dependents.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param array $options Optional query parameters to customize the request. Supported parameters include:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     * - opt_pretty: Whether to return prettified JSON
     * - limit: The number of objects to return per page. Default: 20, Maximum: 100
     * - offset: Used for pagination, marks the beginning of page
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing dependent task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of dependent tasks with fields including:
     *   - gid: Unique identifier of the dependent task
     * - resource_type: Always "task"
     * - name: Name of the dependent task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if dependent task is completed
     * - due_on: Due date of the dependent task
     * - projects: Array of project objects this dependent task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getDependentsFromTask(
        string $taskGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request('GET', "tasks/$taskGid/dependents", ['query' => $options], $responseType);
    }

    /**
     * Set dependents for a task
     * POST /tasks/{task_gid}/addDependents
     * Adds tasks that depend on the completion of this task. These dependent tasks cannot start
     * until this task is completed. Once this task is marked complete, its dependent tasks will be
     * allowed to start. A task can have multiple dependent tasks, and dependencies can be chained
     * to create sequential workflows. Note that there is a limit of 30 total dependencies and
     * dependents combined per task.
     * API Documentation: https://developers.asana.com/reference/adddependentsfortask
     *
     * @param string $taskGid The unique global ID of the task for which to set dependents.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param array $data An array containing dependent tasks to add. Must include:
     * - dependents (array): Array of task GIDs to set as dependents.
     *   Each GID must be a string representing a valid task.
     *                      Example: ['1234', '5678']
     *                    Note: There is a limit of 30 total dependencies and dependents combined per task.
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful addition of dependents
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function setDependentsForTask(
        string $taskGid,
        array $data,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/addDependents",
            ['json' => ['data' => $data]],
            $responseType
        );
    }

    /**
     * Unlink dependents from a task
     * POST /tasks/{task_gid}/removeDependents
     * Removes the specified dependent tasks from a task. This endpoint removes the link between
     * the tasks but does not delete the tasks themselves. Dependent tasks are those that cannot
     * start until the current task is completed. If task B depends on task A, then task A must
     * be completed before task B can begin.
     * API Documentation: https://developers.asana.com/reference/removedependentsfortask
     *
     * @param string $taskGid The unique global ID of the task from which to remove dependents.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param array $data An array containing dependent tasks to remove. Must include:
     * - dependents (array): Array of task GIDs to remove as dependents.
     *   Each GID must be a string representing a valid task.
     *                      Example: ['1234', '5678']
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful removal of dependents
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function unlinkDependentsFromTask(
        string $taskGid,
        array $data,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/removeDependents",
            ['json' => ['data' => $data]],
            $responseType
        );
    }

    /**
     * Add a project to a task
     * POST /tasks/{task_gid}/addProject
     * Associates a task with a project. Tasks can be members of multiple projects at once, and
     * adding a task to a project will automatically add its parent project to the task.
     * API Documentation: https://developers.asana.com/reference/addprojectfortask
     *
     * @param string $taskGid The unique global ID of the task that will be added to the project.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param string $projectGid The unique global ID of the project that the task will be added to.
     *                          This identifier can be found in the project URL or returned from
     *                          project-related API endpoints.
     * @param array $data Optional data array containing additional parameters:
     * - insert_before (string): A task gid within the project to
     *   insert the task before or null to insert at the beginning of the list
     * - insert_after (string): A task gid within the project to
     *   insert the task after or null to insert at the end of the list
     * - section (string): A section gid in the project to add the task to
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful addition of project to task
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function addProjectToTask(
        string $taskGid,
        string $projectGid,
        array $data = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');
        $this->validateGid($projectGid, 'Project GID');

        $data['project'] = $projectGid;
        return $this->client->request(
            'POST',
            "tasks/$taskGid/addProject",
            ['json' => ['data' => $data]],
            $responseType
        );
    }

    /**
     * Remove a project from a task
     * POST /tasks/{task_gid}/removeProject
     * Removes the specified project from a task. The task will no longer be associated with
     * the project, but will remain accessible in other projects and in the user's task list.
     * API Documentation: https://developers.asana.com/reference/removeprojectfortask
     *
     * @param string $taskGid The unique global ID of the task from which to remove the project. This identifier
     *                        can be found in the task URL or returned from task-related API endpoints.
     * @param string $projectGid The unique global ID of the project to remove from the task. This identifier
     *                          can be found in the project URL or returned from project-related API endpoints.
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful removal of project from task
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function removeProjectFromTask(
        string $taskGid,
        string $projectGid,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');
        $this->validateGid($projectGid, 'Project GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/removeProject",
            ['json' => ['data' => ['project' => $projectGid]]],
            $responseType
        );
    }

    /**
     * Add a tag to a task
     * POST /tasks/{task_gid}/addTag
     * Associates a tag with a task. Tags provide a way to organize tasks and make them more searchable.
     * A task can have multiple tags, and adding a tag that is already on the task will not create a duplicate.
     * API Documentation: https://developers.asana.com/reference/addtagfortask
     *
     * @param string $taskGid The unique global ID of the task to which the tag will be added.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param string $tagGid The unique global ID of the tag to add to the task.
     *                       This identifier can be found in the tag URL or returned from
     *                       tag-related API endpoints.
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful addition of tag to task
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function addTagToTask(
        string $taskGid,
        string $tagGid,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');
        $this->validateGid($tagGid, 'Tag GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/addTag",
            ['json' => ['data' => ['tag' => $tagGid]]],
            $responseType
        );
    }

    /**
     * Remove a tag from a task
     * POST /tasks/{task_gid}/removeTag
     * Removes a tag from a task. The task will no longer be associated with the specified tag.
     * Tags provide a way to organize tasks and make them more searchable.
     * API Documentation: https://developers.asana.com/reference/removetagfortask
     *
     * @param string $taskGid The unique global ID of the task from which to remove the tag.
     *                        This identifier can be found in the task URL or returned from
     *                        task-related API endpoints.
     * @param string $tagGid The unique global ID of the tag to remove from the task.
     *                       This identifier can be found in the tag URL or returned from
     *                       tag-related API endpoints.
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful removal of tag from task
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function removeTagFromTask(
        string $taskGid,
        string $tagGid,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');
        $this->validateGid($tagGid, 'Tag GID');

        return $this->client->request(
            'POST',
            "tasks/$taskGid/removeTag",
            ['json' => ['data' => ['tag' => $tagGid]]],
            $responseType
        );
    }

    /**
     * Add followers to a task
     * POST /tasks/{task_gid}/addFollowers
     * Adds one or more followers to a task. A follower in Asana is a user that will receive notifications
     * about any changes or comments made to the task.
     * API Documentation: https://developers.asana.com/reference/addfollowersfortask
     *
     * @param string $taskGid The unique global ID of the task to which followers will be added. This identifier
     *                        can be found in the task URL or returned from task-related API endpoints.
     * @param array $followers An array of user GIDs representing the followers to add to the task.
     *                        Each GID should be a string that uniquely identifies a user in Asana.
     *                        Example: ['12345', '67890']
     * @param array $options Optional query parameters to customize the request. Supported parameters include:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     * - opt_pretty: Whether to return prettified JSON
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful addition of followers to task
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function addFollowersToTask(
        string $taskGid,
        array $followers,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        $data = ['followers' => $followers];
        return $this->client->request(
            'POST',
            "tasks/$taskGid/addFollowers",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Remove followers from a task.
     * POST /tasks/{task_gid}/removeFollowers
     * Removes one or more followers from a task. A follower in Asana is a user that will receive notifications
     * about any changes or comments made to the task.
     * API Documentation: https://developers.asana.com/reference/removefollowerfortask
     *
     * @param string $taskGid The unique global ID of the task from which to remove followers. This identifier
     *                        can be found in the task URL or returned from task-related API endpoints.
     * @param array $followers An array of user GIDs representing the followers to remove from the task.
     *                        Each GID should be a string that uniquely identifies a user in Asana.
     *                        Example: ['12345', '67890']
     * @param array $options Optional query parameters to customize the request. Supported parameters include:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,assignee.status,custom_fields.name")
     * - opt_pretty: Whether to return prettified JSON
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body (empty data object)
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including empty data object
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {}) indicating successful removal of followers from task
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function removeFollowersFromTask(
        string $taskGid,
        array $followers,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        $data = ['followers' => $followers];
        return $this->client->request(
            'POST',
            "tasks/$taskGid/removeFollowers",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Get a task by a given custom ID.
     * GET /workspaces/{workspace_gid}/tasks/custom_id/{custom_id}
     * Fetches a task from a specific workspace using its custom task ID.
     * The `custom_task_id` must be unique within the workspace. If no task matches
     * the provided custom ID, an error will be returned.
     * Text custom fields include read-only html_text_value (string|null) by default.
     * text_value and display_value remain plain text.
     * API Documentation: https://developers.asana.com/reference/gettaskforcustomid
     *
     * @param string $workspaceGid The unique global ID of the workspace where the task is searched.
     * @param string $customId The custom task ID to retrieve.
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the task details including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed
     * - due_on: Due date of the task
     * - notes: Task description/notes
     * - projects: Array of project objects this task belongs to
     * - tags: Array of tag objects associated with the task
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     * - custom_fields: Array of custom field values. For a subtask this reflects the task's full
     *   effective project set (its direct projects plus the entire ancestor chain), so subtasks
     *   nested two or more levels deep may include entries that were previously absent
     * - followers: Array of follower objects
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getTaskByCustomId(
        string $workspaceGid,
        string $customId,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');

        return $this->client->request('GET', "workspaces/$workspaceGid/tasks/custom_id/$customId", [], $responseType);
    }

    /**
     * Search tasks in a workspace.
     * GET /workspaces/{workspace_gid}/tasks/search
     * Executes a search query to retrieve tasks from a specific workspace using
     * the Asana API. This method allows filtering tasks based on a variety of
     * search options, such as assignee, completion status, and due dates.
     * For details about available filters, refer to the Asana API documentation.
     * Rich text in text custom fields is opt-in through opt_fields=custom_fields.html_text_value.
     * html_text_value is read-only and nullable; text_value and display_value remain plain text.
     * API Documentation: https://developers.asana.com/reference/searchtasksforworkspace
     *
     * @param string $workspaceGid The unique global ID of the workspace where the tasks should be searched.
     * @param array $options Optional query parameters to refine the search. Supported keys include:
     * - `text` (string): A full-text search string (e.g., portions of the task name or description).
     *   - `resource_subtype` (string): Filter by task type.
     *     Common values: `default_task`, `milestone`, `section`.
     *     Use `custom` to return only tasks with a Custom Task Type applied. When filtering by `custom`,
     *     the `custom_types.{CUSTOM_TYPE_GID}.custom_type_status_option.gid` parameter becomes available.
     *     Note: `custom_fields.{status_field_gid}.value` cannot be combined with the custom_types filter.
     *   - `custom_types.{CUSTOM_TYPE_GID}.custom_type_status_option.gid` (string): When `resource_subtype=custom`,
     *     filter by a specific Custom Task Type GID and status option GID within that type.
     *     Returns HTTP 400 if `resource_subtype` is not `custom`.
     *     Example: `['resource_subtype' => 'custom', 'custom_types.12345.custom_type_status_option.gid' => '67890']`
     *   - `completed` (bool): Filter by task completion status (`true` for completed, `false` for incomplete tasks).
     *   - `completed_on.after` (string, ISO 8601): Include tasks completed after the given timestamp.
     *   - `completed_on.before` (string, ISO 8601): Include tasks completed before the given timestamp.
     *   - `created_on.after` (string, ISO 8601): Include tasks created after the given timestamp.
     *   - `created_on.before` (string, ISO 8601): Include tasks created before the given timestamp.
     *   - `modified_on.after` (string, ISO 8601): Include tasks modified after the given timestamp.
     *   - `modified_on.before` (string, ISO 8601): Include tasks modified before the given timestamp.
     *   - `due_on.after` (string, ISO 8601): Include tasks with a due date after the given timestamp.
     *   - `due_on.before` (string, ISO 8601): Include tasks with a due date before the given timestamp.
     *   - `due_on` (string, ISO 8601): Include tasks with a specific due date.
     *   - `assignee.any` (array): A list of user GIDs; retrieves tasks assigned to any of the specified users.
     *   - `assignee.not` (array): A list of user GIDs; excludes tasks assigned to any of the specified users.
     *   - `projects.any` (array): A list of project GIDs; retrieves tasks in any of the specified projects.
     *   - `projects.not` (array): A list of project GIDs; excludes tasks in any of the specified projects.
     *     Note: both project filters match projects a task inherits from its ancestor tasks as well
     *     as its direct projects.
     *   - `tags.any` (array): A list of tag GIDs; retrieves tasks tagged with any of the specified tags.
     *   - `tags.not` (array): A list of tag GIDs; excludes tasks tagged with any of the specified tags.
     *   - `opt_fields` (string): A comma-separated list of fields to include in the results.
     * Example Usage:
     * ```
     * $workspaceGid = '123456789'; // Replace with your workspace GID
     * $options = [
     *     'completed' => false, // Retrieve only incomplete tasks
     *     'assignee.any' => ['7891011'], // Filter tasks assigned to specific users
     *     'due_on.before' => '2023-12-31T23:59:59Z', // Tasks due before the end of 2023
     *     'opt_fields' => 'name,due_on,assignee.name', // Include additional task details in the result
     * ];
     * $tasks = $apiService->searchTasks($workspaceGid, $options);
     * foreach ($tasks as $task) {
     *     echo $task['name'] . " is due on " . $task['due_on'] . "\n";
     * }
     * ```
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing task search results
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of matching tasks with fields including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed
     * - due_on: Due date of the task
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - tags: Array of tag objects associated with the task
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function searchTasks(
        string $workspaceGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');

        return $this->client->request(
            'GET',
            "workspaces/$workspaceGid/tasks/search",
            ['query' => $options],
            $responseType
        );
    }

    /**
     * Reassign a task to a different user.
     * PUT /tasks/{task_gid}
     * Changes the assignee of a task to a specified user.
     *
     * @param string $taskGid The unique global ID of the task to be reassigned.
     * @param string $assigneeGid The unique global ID of the user to whom the task should be reassigned.
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing updated task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the updated task details including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing updated assignee details
     * - completed: Boolean indicating if task is completed
     * - due_on: Due date of the task
     * - notes: Task description/notes
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp (updated)
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If the API request fails.
     * @throws ValidationException
     * @throws RateLimitException
     */
    public function reassignTask(
        string $taskGid,
        string $assigneeGid,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');
        $this->validateGid($assigneeGid, 'Assignee GID');

        return $this->updateTask($taskGid, ['assignee' => $assigneeGid], [], $responseType);
    }

    /**
     * Get overdue tasks in a workspace.
     * GET /workspaces/{workspace_gid}/tasks/search
     * Retrieves tasks whose due date is before today (`due_on.before`) and that are not completed.
     * This is useful for identifying tasks that have missed their deadlines. Task search needs a paid Asana plan.
     * API Documentation: https://developers.asana.com/reference/searchtasksforworkspace
     *
     * @param string $workspaceGid The unique global ID of the workspace to search in.
     * @param array|null $assigneeGids Optionally filter tasks by a specific assignee's GID.
     * @param array $options Additional query parameters to refine the search. Supported keys include:
     * - `projects.any` (array): Filter tasks that belong to specific project(s) (optional).
     *   - `tags.any` (array): Filter tasks that have specific tag(s) (optional).
     *   - `opt_fields` (string): A comma-separated list of fields to include in the result (e.g., `name,due_on`).
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing overdue task data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of overdue tasks with fields including:
     *   - gid: Unique identifier of the task
     * - resource_type: Always "task"
     * - name: Name of the task
     * - assignee: Object containing assignee details
     * - completed: Boolean indicating if task is completed (always false for overdue tasks)
     * - due_on: Due date of the task (past date)
     * - projects: Array of project objects this task belongs to
     * - effective_memberships: Opt-in, read-only. The union of direct and inherited project
     *   memberships. Each entry contains project, section and is_inherited. Request it through
     *   opt_fields; requires the projects:read and/or project_sections:read scopes
     * - tags: Array of tag objects associated with the task
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If the API request fails due to connectivity issues or invalid query parameters.
     * @throws ValidationException
     * @throws RateLimitException
     */
    public function getOverdueTasks(
        string $workspaceGid,
        ?array $assigneeGids = null,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');

        // The search endpoint takes a plain date here (yyyy-mm-dd) and rejects a timestamp, so "overdue" means due
        // before today.
        $options['due_on.before'] = date('Y-m-d');
        // Sent as text: a PHP false would be encoded as 0 in the query string.
        $options['completed'] = 'false';

        // If assignees are given, only their tasks; the search endpoint takes a comma-separated list.
        if ($assigneeGids) {
            $options['assignee.any'] = implode(',', $assigneeGids);
        }

        // Ensure any other search filters are properly merged into the options array
        return $this->searchTasks($workspaceGid, $options, $responseType);
    }
}
