<?php

namespace BrightleafDigital\Api;

use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Utils\ValidationTrait;
use BrightleafDigital\Exceptions\ValidationException;

/**
 * Custom field definitions and settings.
 *
 * Text custom field responses can include read-only html_text_value (string|null), the HTML
 * representation of text_value. display_value remains plain text. Values are written on the
 * owning task, project, portfolio or goal through html_custom_fields, rather than by updating
 * the custom field definition. See https://developers.asana.com/docs/rich-text.
 */
class CustomFieldApiService extends BaseApiService
{
    /**
     * Create a custom field
     * POST /custom_fields
     * Creates a new custom field in a workspace. Every custom field has a type, which determines how values
     * of the custom field are formatted. Custom fields can be simple types like text, number, or dates, or
     * complex types like enum, multi-enum, or people.
     * API Documentation: https://developers.asana.com/reference/createcustomfield
     * @param array $data The data for creating the custom field. Required fields include:
     * - workspace (string): The globally unique ID of the workspace the custom field will
     *   be created in.
     * - name (string): The name of the custom field.
     * - resource_subtype (string): The type of the custom field. Must be one of: "text",
     *   "enum", "multi_enum", "number", "date", "people" or "reference".
     * Optional fields include:
     * - type (string): *Deprecated: New integrations should prefer resource_subtype*
     * - enum_options (array): Array of objects with name and/or color keys. Required for
     *   enum/multi_enum custom fields.
     * - enabled (boolean): Whether the custom field is enabled for all projects in workspace.
     * - description (string): Description of the custom field.
     * - precision (integer): For number custom fields, the number of decimal places to display.
     * - format (string): Text formatting option for custom text fields.
     * - input_restrictions (array): For reference fields, the object types a value may hold: "task",
     *   "project", "portfolio", "goal", "team", "record".
     * Example: ["workspace" => "12345", "name" => "Priority", "resource_subtype" => "enum",
     *           "enum_options" => [["name" => "High", "color" => "red"], ["name" => "Medium"]]]
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,created_by,workspace")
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
     * - body: Decoded response body containing custom field data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the created custom field details including:
     *   - gid: Unique identifier of the created custom field
     *   - resource_type: Always "custom_field"
     *   - name: Name of the custom field
     *   - resource_subtype: The type of the custom field
     *   Additional fields as specified in opt_fields
     *
     * @throws ApiException If the API request fails due to invalid data, insufficient permissions,
     *                          network issues, or rate limiting
     * @throws RateLimitException
     */
    public function createCustomField(
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        return $this->createResource('custom_fields', $data, $options, $responseType);
    }

    /**
     * Get a custom field
     * GET /custom_fields/{custom_field_gid}
     * Returns the complete definition of a custom field's metadata.
     * API Documentation: https://developers.asana.com/reference/getcustomfield
     *
     * @param string $customFieldGid The globally unique identifier for the custom field.
     *                               Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,created_by,workspace,enum_options")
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
     * - body: Decoded response body containing custom field data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the custom field details
     * @throws ApiException If invalid custom field GID provided, permission errors,
     *                          network issues, or rate limiting occurs
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getCustomField(
        string $customFieldGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($customFieldGid, 'Custom field GID');

        return $this->getResource('custom_fields', $customFieldGid, $options, $responseType);
    }

    /**
     * Update a custom field
     * PUT /custom_fields/{custom_field_gid}
     * Updates a custom field's metadata. Updates the name, format, description, or enum_options
     * of a custom field.
     * API Documentation: https://developers.asana.com/reference/updatecustomfield
     *
     * @param string $customFieldGid The globally unique identifier for the custom field to update.
     *                               Example: "12345"
     * @param array $data The properties of the custom field to update. Can include:
     * - name (string): The name of the custom field
     * - description (string): Description of the custom field
     * - enabled (boolean): Whether the custom field is enabled
     * - enum_options (array): Array of objects to set as enum options.
     *   For adding/updating/removing options, see createEnumOption,
     *                      updateEnumOption endpoints instead.
     * - precision (integer): For number custom fields, the number of decimal places
     * - input_restrictions (array): For reference fields, the object types a value may hold: "task",
     *   "project", "portfolio", "goal", "team", "record".
     *   Example: ["name" => "New Name", "description" => "Updated description"]
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,created_by,workspace,enum_options")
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
     * - body: Decoded response body containing custom field data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the updated custom field details
     * @throws ApiException If invalid custom field GID provided, malformed data,
     *                          insufficient permissions, or network issues occur
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function updateCustomField(
        string $customFieldGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($customFieldGid, 'Custom field GID');

        return $this->updateResource('custom_fields', $customFieldGid, $data, $options, $responseType);
    }

    /**
     * Delete a custom field
     * DELETE /custom_fields/{custom_field_gid}
     * Permanently deletes a custom field. Note that the field is permanently deleted and cannot be recovered.
     * This operation is only possible for users with organization admin permissions or for the person who created
     * the custom field.
     * API Documentation: https://developers.asana.com/reference/deletecustomfield
     *
     * @param string $customFieldGid The globally unique identifier for the custom field to delete.
     *                               Example: "12345"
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
     * - Complete decoded JSON response
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object (empty JSON object {})
     * @throws ApiException If the API request fails due to invalid custom field GID, insufficient permissions,
     *                          network connectivity issues, or rate limiting
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function deleteCustomField(
        string $customFieldGid,
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($customFieldGid, 'Custom field GID');

        return $this->deleteResource('custom_fields', $customFieldGid, $responseType);
    }

    /**
     * Get a workspace's custom fields
     * GET /workspaces/{workspace_gid}/custom_fields
     * Returns a list of the compact representation of all custom fields in a workspace.
     * API Documentation: https://developers.asana.com/reference/getcustomfieldsforworkspace
     *
     * @param string $workspaceGid The globally unique identifier for the workspace.
     *                             Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,created_by,resource_subtype")
     * - opt_pretty (bool): Returns formatted JSON if true
     * - limit (int): Results to return per page (1-100)
     * - offset (string): Pagination offset token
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
     * - body: Decoded response body containing custom field list
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of custom fields
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getCustomFieldsForWorkspace(
        string $workspaceGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');

        return $this->client->request(
            'GET',
            "workspaces/$workspaceGid/custom_fields",
            ['query' => $options],
            $responseType
        );
    }

    /**
     * Create an enum option
     * POST /custom_fields/{custom_field_gid}/enum_options
     * Creates an enum option and adds it to the enum custom field. Note that this method only works for custom fields
     * of type 'enum' or 'multi_enum'. This is also the preferred way to add options to an enum custom field
     * instead of using updateCustomField.
     * API Documentation: https://developers.asana.com/reference/createenumoptionforcustomfield
     *
     * @param string $customFieldGid The globally unique identifier for the custom field.
     *                               Example: "12345"
     * @param array $data Data for creating the enum option:
     * - name (string): The name of the enum option
     * - color (string, optional): The color of the enum option (e.g., "blue", "red", "yellow")
     * - enabled (boolean, optional): Whether this enum option is selectable.
     * - insert_before (string, optional): GID of an option to insert before
     * - insert_after (string, optional): GID of an option to insert after
     *   Example: ["name" => "Critical", "color" => "red"]
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,color,enabled")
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
     * - body: Decoded response body containing enum option data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the created enum option
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function createEnumOption(
        string $customFieldGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($customFieldGid, 'Custom field GID');

        return $this->client->request(
            'POST',
            "custom_fields/$customFieldGid/enum_options",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Reorder a custom field's enum
     * POST /custom_fields/{custom_field_gid}/enum_options/insert
     * Moves a particular enum option to be either before or after another specified enum option
     * in the custom field. Reordering enum options is only possible for custom fields of type 'enum'.
     * API Documentation: https://developers.asana.com/reference/insertenumoptionforcustomfield
     *
     * @param string $customFieldGid The globally unique identifier for the custom field.
     *                               Example: "12345"
     * @param array $data Data for reordering the enum option:
     * - enum_option (string): The GID of the enum option to reorder
     * - before_enum_option (string, optional): GID of the enum option to place this one before
     * - after_enum_option (string, optional): GID of the enum option to place this one after
     *   Note: You must specify exactly one of before_enum_option or after_enum_option
     *                    Example: ["enum_option" => "123", "before_enum_option" => "456"]
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,enum_options")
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
     * - body: Decoded response body containing the updated custom field data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - The data object. Asana's spec documents the moved enum option here, but the API currently answers with
     *   an empty object, so read the custom field back (getCustomField) to see the new order
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function reorderEnumOption(
        string $customFieldGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($customFieldGid, 'Custom field GID');

        return $this->client->request(
            'POST',
            "custom_fields/$customFieldGid/enum_options/insert",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Update an enum option
     * PUT /enum_options/{enum_option_gid}
     * Updates an existing enum option. Enum custom fields require at least one enabled option.
     * API Documentation: https://developers.asana.com/reference/updateenumoption
     *
     * @param string $enumOptionGid The globally unique identifier for the enum option.
     *                              Example: "67890"
     * @param array $data Data for updating the enum option:
     * - name (string, optional): The name of the enum option
     * - color (string, optional): The color of the enum option (e.g., "blue", "red", "yellow")
     * - enabled (boolean, optional): Whether the enum option is a selectable value
     *   Example: ["name" => "Updated Name", "color" => "green"]
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "name,color,enabled")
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
     * - body: Decoded response body containing updated enum option data
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data object and other metadata
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data object containing the updated enum option
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function updateEnumOption(
        string $enumOptionGid,
        array $data,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($enumOptionGid, 'Enum option GID');

        return $this->client->request(
            'PUT',
            "enum_options/$enumOptionGid",
            ['json' => ['data' => $data], 'query' => $options],
            $responseType
        );
    }

    /**
     * Get a project's custom fields
     * GET /projects/{project_gid}/custom_field_settings
     * Returns a list of all the custom fields settings on a project, in compact form.
     * Note that, as in other endpoints, custom field settings are distinct from the custom fields
     * themselves. Custom field settings represent a mapping of a custom field to a particular container
     * that the field can be associated with (in this case, a project).
     * API Documentation: https://developers.asana.com/reference/getcustomfieldsettingsforproject
     *
     * @param string $projectGid The globally unique identifier for the project.
     *                           Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "custom_field.name,custom_field.resource_subtype,is_important")
     * - opt_pretty (bool): Returns formatted JSON if true
     * - limit (int): Results to return per page (1-100)
     * - offset (string): Pagination offset token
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
     * - body: Decoded response body containing custom field settings list
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of custom field settings
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getCustomFieldSettingsForProject(
        string $projectGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($projectGid, 'Project GID');

        return $this->client->request(
            'GET',
            "projects/$projectGid/custom_field_settings",
            ['query' => $options],
            $responseType
        );
    }

    /**
     * Get a portfolio's custom fields
     * GET /portfolios/{portfolio_gid}/custom_field_settings
     * Returns a list of all the custom fields settings on a portfolio, in compact form.
     * Note that, as in other endpoints, custom field settings are distinct from the custom fields
     * themselves. Custom field settings represent a mapping of a custom field to a particular container
     * that the field can be associated with (in this case, a portfolio).
     * API Documentation: https://developers.asana.com/reference/getcustomfieldsettingsforportfolio
     *
     * @param string $portfolioGid The globally unique identifier for the portfolio.
     *                             Example: "12345"
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include in the response
     *   (e.g., "custom_field.name,custom_field.resource_subtype,is_important")
     * - opt_pretty (bool): Returns formatted JSON if true
     * - limit (int): Results to return per page (1-100)
     * - offset (string): Pagination offset token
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
     * - body: Decoded response body containing custom field settings list
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array and pagination info
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the list of custom field settings
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException
     */
    public function getCustomFieldSettingsForPortfolio(
        string $portfolioGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($portfolioGid, 'Portfolio GID');

        return $this->client->request(
            'GET',
            "portfolios/$portfolioGid/custom_field_settings",
            ['query' => $options],
            $responseType
        );
    }
}
