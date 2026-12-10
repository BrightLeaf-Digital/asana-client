<?php

namespace BrightleafDigital\Api;

use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Utils\ValidationTrait;
use BrightleafDigital\Exceptions\ValidationException;

class UserApiService extends BaseApiService
{
    /**
     * Get multiple users
     * GET /users
     * Returns a list of all users in the organization or workspace accessible to the authenticated user.
     * Access to a user's full profile and other actions is determined by your access control settings.
     * API Documentation: https://developers.asana.com/reference/getusers
     * @param string|null $workspace The unique global ID of the workspace to get users from.
     *                               Either this or $team must have a value.
     *                               Example: "12345"
     * @param string|null $team The unique global ID of the team to get users from.
     *                          Either this or $workspace must have a value.
     *                          Example: "67890"
     * @param array $options Query parameters to filter and format results:
     *
     * Filtering parameters:
     * - limit (int): Maximum number of users to return. Default is 20, max is 100
     * - offset (string): Offset token for pagination
     *
     * Display parameters:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,email,photo,workspaces")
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
     * - body: Decoded response body containing user data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of users with fields including:
     *   - gid: Unique identifier of the user
     * - resource_type: Always "user"
     * - name: Full name of the user
     * - email: Email address of the user
     * - photo: Object containing user's profile photo details
     * - workspaces: Array of workspace objects the user belongs to
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If the API request fails due to authentication, validation,
     *                          network issues, or other API-related errors
     * @throws ValidationException If neither workspace nor team is provided
     * @throws RateLimitException
     */
    public function getUsers(
        ?string $workspace = null,
        ?string $team = null,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        if (!$workspace && !$team) {
            throw new ValidationException('You must provide either a "workspace" or "team".');
        }

        if ($workspace) {
            $this->validateGid($workspace, 'Workspace GID');
            $options['workspace'] = $workspace;
        }
        if ($team) {
            $this->validateGid($team, 'Team GID');
            $options['team'] = $team;
        }

        return $this->getResources('users', $options, $responseType);
    }

    /**
     * Get a user
     * GET /users/{user_gid}
     * Returns the full user record for a single user identified by their GID.
     * Access to a user's full profile and other actions is determined by your access control settings.
     * API Documentation: https://developers.asana.com/reference/getuser
     * @param string $userGid The unique global ID of the user to retrieve. This identifier
     *                        can be found in the user URL or returned from user-related API endpoints.
     *                        Example: "12345" or "me" for the current user
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,email,photo,workspaces,teams")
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
     * - body: Decoded response body containing user data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the user details including:
     *   - gid: Unique identifier of the user
     * - resource_type: Always "user"
     * - name: Full name of the user
     * - email: Email address of the user
     * - photo: Object containing user's profile photo details
     * - workspaces: Array of workspace objects the user belongs to
     * - teams: Array of team objects the user belongs to
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If the API request fails due to authentication, validation,
     *                          network issues, or other API-related errors
     * @throws RateLimitException
     */
    public function getUser(
        string $userGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->getResource('users', $userGid, $options, $responseType);
    }

    /**
     * Get a user's favorites
     * GET /users/{user_gid}/favorites
     * Returns all of a user's favorites in the order they appear in Asana's sidebar.
     * Results are paginated and include projects, tasks, tags, users, portfolios, and goals.
     * API Documentation: https://developers.asana.com/reference/getfavoritesforuser
     *
     * @param string $userGid The unique global ID of the user to retrieve favorites for.
     *                        This identifier can be found in the user URL or returned from user-related API endpoints.
     *                        Use "me" to refer to the current user.
     *                        Example: "12345" or "me"
     * @param array $options Parameters to customize the request:
     *                      Required:
     * - workspace (string): The workspace in which to get favorites.
     *   Example: "12345"
     * - resource_type (string): The resource type of favorites to retrieve.
     *   Possible values: "project", "task", "tag", "user", "portfolio", "project_template"
     *                        Example: "project"
     *                      Optional:
     * - limit (int): Results to return per page. Default: 20, Maximum: 100
     * - offset (string): Offset token for pagination
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,resource_type,resource_subtype")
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
     * - body: Decoded response body containing favorites data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of favorites with fields including:
     *   - gid: Unique identifier of the favorite resource
     * - resource_type: Type of the favorite resource (project, task, tag, user, portfolio, etc.)
     * - resource_subtype: Subtype of the resource if applicable
     * - name: Name of the favorite resource
     *                 Additional fields as specified in opt_fields and depending on resource type
     * @throws ApiException
     * @throws RateLimitException
     */
    public function getUserFavorites(
        string $userGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->client->request('GET', "users/$userGid/favorites", ['query' => $options], $responseType);
    }

    /**
     * Get users in a team
     * GET /teams/{team_gid}/users
     * Returns the users that are members of the team specified.
     * Team members can view and interact with each other in the team.
     * API Documentation: https://developers.asana.com/reference/getusersforteam
     *
     * @param string $teamGid The unique global ID of the team to get users from.
     *                       This identifier can be found in the team URL or returned from
     *                       team-related API endpoints.
     *                       Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - offset (string): Pagination offset token
     * - limit (int): Maximum number of users to return. Default: 20, Maximum: 100
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,email,photo,workspaces")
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
     * - body: Decoded response body containing user data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of team users with fields including:
     *   - gid: Unique identifier of the user
     * - resource_type: Always "user"
     * - name: Full name of the user
     * - email: Email address of the user
     * - photo: Object containing user's profile photo details
     * - workspaces: Array of workspace objects the user belongs to
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException|ValidationException If the API request fails due to authentication, validation,
     *                          network issues, or other API-related errors
     * @throws RateLimitException
     */
    public function getUsersForTeam(
        string $teamGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($teamGid, 'Team GID');

        return $this->client->request('GET', "teams/$teamGid/users", ['query' => $options], $responseType);
    }

    /**
     * Get users in a workspace or organization
     * GET /workspaces/{workspace_gid}/users
     * Returns the users that are members of a workspace or organization.
     * Each user's ability to interact with tasks and other resources depends on their role
     * and permissions within the workspace.
     * API Documentation: https://developers.asana.com/reference/getusersforworkspace
     *
     * @param string $workspaceGid The unique global ID of the workspace to get users from.
     *                          This identifier can be found in the workspace URL or returned from
     *                          workspace-related API endpoints.
     *                          Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - offset (string): Pagination offset token
     * - limit (int): Maximum number of users to return. Default: 20, Maximum: 100
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,email,photo,workspaces")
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
     * - body: Decoded response body containing user data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of workspace users with fields including:
     *   - gid: Unique identifier of the user
     * - resource_type: Always "user"
     * - name: Full name of the user
     * - email: Email address of the user
     * - photo: Object containing user's profile photo details
     * - workspaces: Array of workspace objects the user belongs to
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException|ValidationException If the API request fails due to authentication, validation,
     *                          network issues, or other API-related errors
     * @throws RateLimitException
     */
    public function getUsersForWorkspace(
        string $workspaceGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');

        return $this->client->request('GET', "workspaces/$workspaceGid/users", ['query' => $options], $responseType);
    }

    /**
     * Get the current user
     * GET /users/me
     * Returns the full user record for the currently authenticated user.
     * A shortcut method that uses "me" as the user identifier.
     * API Documentation: https://developers.asana.com/reference/getuser
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,email,photo,workspaces,teams")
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
     * - body: Decoded response body containing current user data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the current user details including:
     *   - gid: Unique identifier of the current user
     * - resource_type: Always "user"
     * - name: Full name of the current user
     * - email: Email address of the current user
     * - photo: Object containing current user's profile photo details
     * - workspaces: Array of workspace objects the current user belongs to
     * - teams: Array of team objects the current user belongs to
     *                 Additional fields as specified in opt_fields
     *
     * @throws ApiException If the API request fails due to authentication, validation,
     *                          network issues, or other API-related errors
     * @throws RateLimitException
     */
    public function getCurrentUser(array $options = [], int $responseType = HttpClientInterface::RESPONSE_DATA): array
    {
        return $this->getUser('me', $options, $responseType);
    }

    /**
     * Get the current user's favorites
     * GET /users/me/favorites
     * Returns all favorites for the currently authenticated user.
     * A shortcut method that uses "me" as the user identifier.
     * API Documentation: https://developers.asana.com/reference/getfavoritesforuser
     * @param array $options Optional parameters to customize the request:
     *                      Required:
     * - workspace (string): The workspace in which to get favorites.
     *   Example: "12345"
     * - resource_type (string): The resource type of favorites to retrieve.
     *   Possible values: "project", "task", "tag", "user", "portfolio", "goal"
     *                        Example: "project"
     *                      Optional:
     * - limit (int): Results to return per page. Default: 20, Maximum: 100
     * - offset (string): Offset token for pagination
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,resource_type,resource_subtype")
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
     * - body: Decoded response body containing current user's favorites data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of current user's favorites with fields including:
     *   - gid: Unique identifier of the favorite resource
     * - resource_type: Type of the favorite resource (project, task, tag, user, portfolio, etc.)
     * - resource_subtype: Subtype of the resource if applicable
     * - name: Name of the favorite resource
     *                 Additional fields as specified in opt_fields and depending on resource type
     *
     * @throws ApiException If the API request fails due to authentication, validation,
     *                          network issues, or other API-related errors
     * @throws RateLimitException
     */
    public function getCurrentUserFavorites(
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->getUserFavorites('me', $options, $responseType);
    }

    /**
     * Update a user
     * PUT /users/{user_gid}
     * Updates the fields given in $data (currently the user's custom field values) and leaves the rest unchanged.
     * Returns the complete updated user record.
     * API Documentation: https://developers.asana.com/reference/updateuser
     *
     * @param string $userGid A user GID, "me", or the user's email address.
     * @param array $data Fields to update:
     * - custom_fields (array): Map of custom field GID to value (text, enum option GID, number, date...)
     * - html_custom_fields (array): Map of text custom field GID to rich text wrapped in <body></body>
     * @param array $options Optional parameters to customize the request:
     * - workspace (string): The workspace to filter results on
     * - opt_fields (string): A comma-separated list of fields to include in the response
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The updated user, shaped by $responseType.
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If the user GID is invalid
     */
    public function updateUser(
        string $userGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateUserGid($userGid);

        return $this->updateResource('users', $userGid, $data, $options, $responseType);
    }

    /**
     * Get a user in a workspace or organization
     * GET /workspaces/{workspace_gid}/users/{user_gid}
     * Returns the full user record for the user in the given workspace or organization.
     * Required scope: users:read
     * API Documentation: https://developers.asana.com/reference/getuserforworkspace
     *
     * @param string $workspaceGid The unique global ID of the workspace or organization.
     * @param string $userGid A user GID, "me", or the user's email address.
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
     * @return array The user, shaped by $responseType.
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If the workspace GID or user GID is invalid
     */
    public function getUserForWorkspace(
        string $workspaceGid,
        string $userGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');
        $this->validateUserGid($userGid);

        return $this->client->request(
            'GET',
            "workspaces/$workspaceGid/users/$userGid",
            ['query' => $options],
            $responseType
        );
    }

    /**
     * Update a user in a workspace or organization
     * PUT /workspaces/{workspace_gid}/users/{user_gid}
     * Updates the fields given in $data for the user in the given workspace or organization and leaves the rest
     * unchanged.
     * API Documentation: https://developers.asana.com/reference/updateuserforworkspace
     *
     * @param string $workspaceGid The unique global ID of the workspace or organization.
     * @param string $userGid A user GID, "me", or the user's email address.
     * @param array $data Fields to update:
     * - custom_fields (array): Map of custom field GID to value (text, enum option GID, number, date...)
     * - html_custom_fields (array): Map of text custom field GID to rich text wrapped in <body></body>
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
     * @return array The updated user, shaped by $responseType.
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If the workspace GID or user GID is invalid
     */
    public function updateUserForWorkspace(
        string $workspaceGid,
        string $userGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');
        $this->validateUserGid($userGid);

        return $this->client->request(
            'PUT',
            "workspaces/$workspaceGid/users/$userGid",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }
}
