<?php

namespace BrightleafDigital\Api;

use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Utils\ValidationTrait;
use BrightleafDigital\Exceptions\ValidationException;

class TagsApiService extends BaseApiService
{
    /**
     * Get multiple tags
     * GET /tags
     * Returns a list of tags in the specified workspace or organization. Tags are used to help
     * categorize and sort tasks, making them easier to find and manage.
     * API Documentation: https://developers.asana.com/reference/gettags
     *
     * @param string $workspace The unique identifier (GID) of the workspace to get tags from.
     *                          Example: "12345"
     * @param array $options Query parameters to filter and format results:
     *
     * Filtering parameters:
     * - limit (int): Maximum number of tags to return. Default is 20, max is 100
     * - offset (string): Offset token for pagination
     *
     * Display parameters:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,color,notes,workspace,created_at")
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
     * - body: Decoded response body containing tag data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of tags with fields including:
     *   - gid: Unique identifier of the tag
     * - resource_type: Always "tag"
     * - name: Name of the tag
     * - color: Color of the tag
     * - notes: Notes associated with the tag
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If the API request fails due to:
     *
     * - Invalid parameter values
     * - Insufficient permissions
     * - Rate limiting
     * - Network connectivity issues
     * @throws ValidationException
     * @throws RateLimitException
     */
    public function getTags(
        string $workspace,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspace, 'Workspace GID');

        // Include workspace in options
        $options['workspace'] = $workspace;

        return $this->getResources('tags', $options, $responseType);
    }

    /**
     * Create a tag
     * POST /tags
     * Creates a new tag in a workspace. Every tag is required to be created in a specific workspace,
     * and this cannot be changed once set.
     * API Documentation: https://developers.asana.com/reference/createtag
     * @param array $data Data for creating the tag. Supported fields include:
     *                    Required:
     * - workspace (string): The workspace to create the tag in
     *   Optional:
     * - name (string): Name of the tag
     * - color (string): Color of the tag. Either "dark-pink", "dark-green",
     *   "dark-blue", "dark-red", "dark-teal", "dark-brown", "dark-orange",
     *                      "dark-purple", "dark-warm-gray", "light-pink", "light-green", "light-blue",
     *                      "light-red", "light-teal", "light-brown", "light-orange", "light-purple",
     *                      or "light-warm-gray"
     * - notes (string): Free-form textual information associated with the tag
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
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
     * - body: Decoded response body containing tag data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the created tag details including:
     *   - gid: Unique identifier of the created tag
     * - resource_type: Always "tag"
     * - name: Name of the tag
     * - color: Color of the tag
     * - notes: Notes associated with the tag
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If missing required fields, invalid field values,
     *                          insufficient permissions, network issues, or rate limiting occurs
     * @throws RateLimitException
     */
    public function createTag(
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->createResource('tags', $data, $options, $responseType);
    }

    /**
     * Get a tag
     * GET /tags/{tag_gid}
     * Returns the complete tag record for a single tag.
     * API Documentation: https://developers.asana.com/reference/gettag
     *
     * @param string $tagGid The unique global ID of the tag to retrieve. This identifier
     *                       can be found in the tag URL or returned from tag-related API endpoints.
     *                       Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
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
     * - body: Decoded response body containing tag data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the tag details including:
     *   - gid: Unique identifier of the tag
     * - resource_type: Always "tag"
     * - name: Name of the tag
     * - color: Color of the tag
     * - notes: Notes associated with the tag
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws ValidationException If invalid tag GID provided, insufficient permissions,
     *                          network issues, or rate limiting occurs
     * @throws RateLimitException
     */
    public function getTag(
        string $tagGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($tagGid, 'Tag GID');

        return $this->getResource('tags', $tagGid, $options, $responseType);
    }

    /**
     * Update a tag
     * PUT /tags/{tag_gid}
     * Updates the properties of a tag. Only the fields provided in the data block will be updated;
     * any unspecified fields will remain unchanged.
     * API Documentation: https://developers.asana.com/reference/updatetag
     * @param string $tagGid The unique global ID of the tag to update. This identifier can
     *                       be found in the tag URL or returned from tag-related API endpoints.
     *                       Example: "12345"
     * @param array $data The properties of the tag to update. Can include:
     * - name (string): Name of the tag
     * - color (string): Color of the tag. See createTag for allowed values
     * - notes (string): Free-form textual information associated with the tag
     *   Example: ["name" => "Updated Tag", "color" => "light-green"]
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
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
     * - body: Decoded response body containing updated tag data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the updated tag details including:
     *   - gid: Unique identifier of the tag
     * - resource_type: Always "tag"
     * - name: Updated name of the tag
     * - color: Updated color of the tag
     * - notes: Updated notes associated with the tag
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException|ValidationException If invalid tag GID provided, malformed data,
     *                          insufficient permissions, or network issues occur
     * @throws RateLimitException
     */
    public function updateTag(
        string $tagGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($tagGid, 'Tag GID');

        return $this->updateResource('tags', $tagGid, $data, $options, $responseType);
    }

    /**
     * Delete a tag
     * DELETE /tags/{tag_gid}
     * Deletes a tag. This does not remove the tag from any tasks; it only deletes the tag resource itself.
     * API Documentation: https://developers.asana.com/reference/deletetag
     *
     * @param string $tagGid The unique global ID of the tag to delete.
     *                       This identifier can be found in the tag URL
     *                       or returned from tag-related API endpoints.
     *                       Example: "12345"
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
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If invalid tag GID provided, insufficient permissions,
     *                          network issues, or rate limiting occurs
     */
    public function deleteTag(string $tagGid, int $responseType = HttpClientInterface::RESPONSE_DATA): array
    {
        $this->validateGid($tagGid, 'Tag GID');

        return $this->deleteResource('tags', $tagGid, $responseType);
    }

    /**
     * Get tasks from a tag
     * GET /tags/{tag_gid}/tasks
     * Returns the tasks that have this tag. Tasks can have multiple tags, and
     * this endpoint allows retrieving all tasks with a specific tag.
     * API Documentation: https://developers.asana.com/reference/gettasksfortag
     *
     * @param string $tagGid The unique global ID of the tag for which to get tasks.
     *                       This identifier can be found in the tag URL or
     *                       returned from tag-related API endpoints.
     *                       Example: "12345"
     * @param array $options Optional parameters to customize the request:
     *
     * Filtering parameters:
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
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     * - modified_at: Last modification timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If invalid tag GID provided, insufficient permissions,
     *                          network issues, or rate limiting occurs
     */
    public function getTasksForTag(
        string $tagGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($tagGid, 'Tag GID');

        return $this->client->request('GET', "tags/$tagGid/tasks", ['query' => $options], $responseType);
    }

    /**
     * Get tags in a workspace
     * GET /workspaces/{workspace_gid}/tags
     * Returns the tags available in the specified workspace. Tags are used to categorize
     * and label tasks within a workspace.
     * API Documentation: https://developers.asana.com/reference/gettagsforworkspace
     *
     * @param string $workspaceGid The unique global ID of the workspace to get tags from.
     *                             This identifier can be found in the workspace URL or
     *                             returned from workspace-related API endpoints.
     *                             Example: "12345"
     * @param array $options Optional parameters to customize the request:
     *
     * Filtering parameters:
     * - limit (int): Maximum number of tags to return. Default is 20, max is 100
     * - offset (string): Offset token for pagination
     *
     * Display parameters:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,color,notes,workspace,created_at")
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
     * - body: Decoded response body containing tag data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of tags with fields including:
     *   - gid: Unique identifier of the tag
     * - resource_type: Always "tag"
     * - name: Name of the tag
     * - color: Color of the tag
     * - notes: Notes associated with the tag
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If invalid workspace GID provided, insufficient permissions,
     *                          network issues, or rate limiting occurs
     */
    public function getTagsForWorkspace(
        string $workspaceGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');

        return $this->client->request('GET', "workspaces/$workspaceGid/tags", ['query' => $options], $responseType);
    }

    /**
     * Create a tag in a workspace
     * POST /workspaces/{workspace_gid}/tags
     * Creates a new tag in a workspace. This is a shortcut for creating a tag in a specific workspace
     * rather than specifying the workspace in the data.
     * API Documentation: https://developers.asana.com/reference/createtagforworkspace
     *
     * @param string $workspaceGid The unique global ID of the workspace to create the tag in.
     *                             This identifier can be found in the workspace URL or
     *                             returned from workspace-related API endpoints.
     *                             Example: "12345"
     * @param array $data Data for creating the tag. Supported fields include:
     *                    Optional:
     * - name (string): Name of the tag.
     *   Example: "Priority"
     * - color (string): Color of the tag. Either "dark-pink", "dark-green",
     *   "dark-blue", "dark-red", "dark-teal", "dark-brown", "dark-orange",
     *                      "dark-purple", "dark-warm-gray", "light-pink", "light-green", "light-blue",
     *                      "light-red", "light-teal", "light-brown", "light-orange", "light-purple",
     *                      or "light-warm-gray"
     * - notes (string): Free-form textual information associated with the tag.
     *   Example: "High priority tasks"
     *                    Example: ["name" => "Urgent", "color" => "dark-red", "notes" => "Urgent tasks"]
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,color,notes,workspace,created_at")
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
     * - body: Decoded response body containing tag data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the created tag details including:
     *   - gid: Unique identifier of the created tag
     * - resource_type: Always "tag"
     * - name: Name of the tag
     * - color: Color of the tag
     * - notes: Notes associated with the tag
     * - workspace: Object containing workspace details
     * - created_at: Creation timestamp
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If invalid workspace GID provided, malformed data,
     *                          insufficient permissions, or network issues occur
     */
    public function createTagInWorkspace(
        string $workspaceGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');

        return $this->client->request(
            'POST',
            "workspaces/$workspaceGid/tags",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Get a task's tags
     * GET /tasks/{task_gid}/tags
     * Returns compact representations of all of the tags on the task.
     * Required scope: tags:read
     * API Documentation: https://developers.asana.com/reference/gettagsfortask
     *
     * @param string $taskGid The unique global ID of the task.
     *                        Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     * - opt_pretty (bool): Returns formatted JSON if true
     * - limit (int): Results per page, 1-100
     * - offset (string): Offset token from a previous page
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The tags (RESPONSE_DATA), or the full body with `data` and `next_page` (RESPONSE_NORMAL), or
     *               the full response (RESPONSE_FULL).
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If the task GID is empty or not numeric
     */
    public function getTagsForTask(
        string $taskGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($taskGid, 'Task GID');

        return $this->client->request('GET', "tasks/$taskGid/tags", ['query' => $options], $responseType);
    }
}
