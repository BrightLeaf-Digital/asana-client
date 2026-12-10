<?php

namespace BrightleafDigital\Api;

use BrightleafDigital\Batch\BatchRequest;
use BrightleafDigital\Http\HttpClientInterface;
use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Utils\ValidationTrait;
use BrightleafDigital\Exceptions\ValidationException;

class BatchApiService extends BaseApiService
{
    /**
     * Start a batch with the high-level builder.
     *
     * The builder accepts any number of actions, splits them into calls of 10 (Asana's limit), and returns one
     * BatchActionResult per action keyed the way you chose:
     *
     * ```php
     * $batch = $client->batch()->builder();
     * $batch->get('/tasks/123', ['opt_fields' => 'name'], key: 'task');
     * $batch->post('/tasks', ['name' => 'New task', 'workspace' => '456'], key: 'created');
     * $results = $batch->execute();
     * $name = $results['task']->getData()['name'];
     * ```
     *
     * @return BatchRequest
     */
    public function builder(): BatchRequest
    {
        return new BatchRequest($this);
    }

    /**
     * Submit a batch request
     * POST /batch
     * Submits multiple API requests in a single HTTP call. Each action in the batch
     * represents an individual API request. The batch API returns a response for each
     * action in the same order they were submitted.
     * API Documentation: https://developers.asana.com/reference/createbatchrequest
     * @param array $actions An array of actions to execute in the batch. Each action is
     *                       an associative array with the following fields:
     *                       Required:
     * - relative_path (string): The API endpoint path (e.g., "/tasks/12345").
     * - method (string): The HTTP method (get, post, put, delete).
     *   Optional:
     * - data (array): The request body for post/put requests, or query
     *   parameters for get requests (aside from options and pagination
     *                         which go in the options array).
     * - options (array): Query parameters for the request.
     * - fields (array): Array of fields to include in the response.
     * - limit (int): Maximum number of items to return.
     * - offset (string): Offset token for pagination.
     *   Example:
     *                       [
     *                           [
     *                               "relative_path" => "/tasks/12345",
     *                               "method" => "get",
     *                           ],
     *                           [
     *                               "relative_path" => "/tasks",
     *                               "method" => "post",
     *                               "data" => ["name" => "New Task", "workspace" => "67890"],
     *                           ],
     *                       ]
     * @param array $options Optional parameters to customize the request:
     * - opt_fields (string): A comma-separated list of fields to include
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array The response data based on the specified response type:
     *
     * If $responseType is HttpClientInterface::RESPONSE_FULL:
     * - status: HTTP status code
     * - reason: Response status message
     * - headers: Response headers
     * - body: Decoded response body containing batch results
     * - raw_body: Raw response body
     * - request: Original request details
     *
     * If $responseType is HttpClientInterface::RESPONSE_NORMAL:
     * - Complete decoded JSON response including data array
     *
     * If $responseType is HttpClientInterface::RESPONSE_DATA (default):
     * - Just the data array containing the batch results, where each result has:
     * - status_code: HTTP status code for the individual request
     * - headers: Response headers for the individual request
     * - body: Decoded response body for the individual request
     * @throws ValidationException If actions array is empty or actions are missing
     *                                  required fields (relative_path, method)
     * @throws ApiException If insufficient permissions, network issues, or rate limiting occurs
     * @throws RateLimitException
     */
    public function createBatchRequest(
        array $actions,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateActions($actions);

        return $this->createResource('batch', ['actions' => $actions], $options, $responseType);
    }

    /**
     * Validate the batch actions array.
     * Ensures the actions array is non-empty and each action contains
     * the required fields: relative_path and method.
     * @param array $actions The actions array to validate.
     * @throws ValidationException If actions is empty or any action is missing required fields.
     */
    private function validateActions(array $actions): void
    {
        if (empty($actions)) {
            throw new ValidationException(
                'Actions array must not be empty for batch request.'
            );
        }

        foreach ($actions as $index => $action) {
            if (!is_array($action)) {
                throw new ValidationException(
                    sprintf(
                        'Each action must be an array, invalid action at index %d.',
                        $index
                    )
                );
            }

            $missingFields = [];

            if (
                !isset($action['relative_path']) || !is_string($action['relative_path'])
                || trim($action['relative_path']) === ''
            ) {
                $missingFields[] = 'relative_path';
            }

            if (
                !isset($action['method']) || !is_string($action['method'])
                || trim($action['method']) === ''
            ) {
                $missingFields[] = 'method';
            }

            if (!empty($missingFields)) {
                throw new ValidationException(
                    sprintf(
                        'Action at index %d is missing required field(s): %s',
                        $index,
                        implode(', ', $missingFields)
                    )
                );
            }
        }
    }
}
