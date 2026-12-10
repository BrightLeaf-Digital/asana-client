<?php

namespace BrightleafDigital\Api;

use BrightleafDigital\Exceptions\ApiException;
use BrightleafDigital\Exceptions\RateLimitException;
use BrightleafDigital\Exceptions\ValidationException;
use BrightleafDigital\Http\HttpClientInterface;

/**
 * AI Studio usage: credit utilization per run, and seat allocations.
 *
 * Both lists are paginated; use paginate('getAiStudioRuns', [$workspaceGid]) to walk every page.
 */
class AiStudioApiService extends BaseApiService
{
    /**
     * Get AI Studio credit utilization
     * GET /workspaces/{workspace_gid}/ai_studio/runs
     * Returns one row per AI Studio run (rule execution) in the workspace, oldest first, so incremental consumers
     * can poll forward. Each row says what ran, who it is attributed to, the model used and the credits consumed.
     * Credit data is available from 2025-01-08 onward.
     * API Documentation: https://developers.asana.com/reference/getaistudioruns
     *
     * @param string $workspaceGid The unique global ID of the workspace or organization.
     * @param array $options Optional parameters to customize the request:
     * - start_at (string): ISO 8601 date-time, inclusive lower bound on when the run's usage was recorded.
     *   Defaults to the 2025-01-08 floor.
     * - end_at (string): ISO 8601 date-time, exclusive upper bound on when the usage was recorded.
     *   Defaults to the time of the request.
     * - division_gid (string): Limit to one division; defaults to the organization's first licensed division.
     * - limit (int): Results per page, 1-100
     * - offset (string): Offset token from a previous page
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array Run rows (gid, rule, automation, rule_owner, triggered_by, triggering_container, division,
     *               run_started_at, run_completed_at, status, model, credits_used, credit_source), shaped by
     *               $responseType.
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If the workspace GID is empty or not numeric
     */
    public function getAiStudioRuns(
        string $workspaceGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');

        return $this->client->request(
            'GET',
            "workspaces/$workspaceGid/ai_studio/runs",
            ['query' => $options],
            $responseType
        );
    }

    /**
     * Get AI Studio seats
     * GET /workspaces/{workspace_gid}/ai_studio/seats
     * Returns a point-in-time snapshot of AI Studio seat allocations: who has access, at what license tier, and
     * the state of each seat.
     * API Documentation: https://developers.asana.com/reference/getaistudioseats
     *
     * @param string $workspaceGid The unique global ID of the workspace or organization.
     * @param array $options Optional parameters to customize the request:
     * - state (string): Only seats in this state: "active" or "revoked"
     * - division_gid (string): Limit to one division; defaults to the organization's first licensed division.
     * - limit (int): Results per page, 1-100
     * - offset (string): Offset token from a previous page
     * - opt_pretty (bool): Returns formatted JSON if true
     *
     * @param int $responseType The type of response to return:
     *
     * - HttpClientInterface::RESPONSE_FULL (1): Full response with status, headers, etc.
     * - HttpClientInterface::RESPONSE_NORMAL (2): Complete decoded JSON body
     * - HttpClientInterface::RESPONSE_DATA (3): Only the data subset (default)
     *
     * @return array Seats (gid, user, license, state, assigned_at, revoked_at, assigned_by), shaped by
     *               $responseType.
     *
     * @throws ApiException
     * @throws RateLimitException
     * @throws ValidationException If the workspace GID is empty or not numeric
     */
    public function getAiStudioSeats(
        string $workspaceGid,
        array $options = [],
        int $responseType = HttpClientInterface::RESPONSE_DATA
    ): array {
        $this->validateGid($workspaceGid, 'Workspace GID');

        return $this->client->request(
            'GET',
            "workspaces/$workspaceGid/ai_studio/seats",
            ['query' => $options],
            $responseType
        );
    }
}
