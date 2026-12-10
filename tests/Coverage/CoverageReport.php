<?php

namespace BrightleafDigital\Tests\Coverage;

use BrightleafDigital\Auth\Scopes;
use ReflectionClass;

/**
 * Compares the requests the services make, and the Scopes constants, with Asana's spec operations and scopes.
 */
final class CoverageReport
{
    /**
     * Spec operations deliberately not implemented, by operationId, with the reason. Command operations are
     * excluded as a group (see COMMAND_REASON).
     */
    public const NOT_IMPLEMENTED = [
        'getCustomFieldSettingsForTableLegacy' => 'Deprecated by Asana; getCustomFieldSettingsForTable() replaces it.',
    ];

    public const COMMAND_REASON = 'Asana Command is early access: its interface may still change, and it needs a '
        . 'Command licence. Not implemented until it is generally available.';

    /**
     * Requests the services make that are not spec operations, with the reason.
     */
    public const EXTRAS = [
        'GET /scim/Users' => 'SCIM API, documented separately from the REST spec.',
        'GET /scim/Groups' => 'SCIM API, documented separately from the REST spec.',
    ];

    /**
     * @param array{operations: list<array{operationId: string, method: string, path: string, deprecated: bool,
     *     command: bool}>, scopes: list<string>} $spec
     * @param array<string, array{method: string, uri: string}> $requests "Class::method" => request made
     * @return array{
     *     covered: array<string, list<string>>,
     *     uncovered: list<string>,
     *     allowListed: array<string, string>,
     *     staleAllowList: list<string>,
     *     unknownRequests: array<string, string>,
     *     missingScopes: list<string>
     * }
     */
    public static function compare(array $spec, array $requests): array
    {
        $byRequest = [];
        foreach ($requests as $method => $request) {
            $byRequest[SpecOperations::normalize($request['method'], $request['uri'])][] = $method;
        }

        $covered = [];
        $uncovered = [];
        $allowListed = [];
        $staleAllowList = [];
        $specKeys = [];

        foreach ($spec['operations'] as $operation) {
            $key = SpecOperations::normalize($operation['method'], $operation['path']);
            $specKeys[$key] = true;
            $label = $operation['operationId'] . ' (' . $operation['method'] . ' ' . $operation['path'] . ')';
            $reason = $operation['command']
                ? self::COMMAND_REASON
                : (self::NOT_IMPLEMENTED[$operation['operationId']] ?? null);

            if (isset($byRequest[$key])) {
                $covered[$label] = $byRequest[$key];
                if ($reason !== null) {
                    $staleAllowList[] = $label;
                }
            } elseif ($reason !== null) {
                $allowListed[$label] = $reason;
            } else {
                $uncovered[] = $label;
            }
        }

        $unknownRequests = [];
        foreach ($byRequest as $key => $methods) {
            if (!isset($specKeys[$key]) && !isset(self::EXTRAS[$key])) {
                $unknownRequests[$key] = implode(', ', $methods);
            }
        }

        $constants = array_values((new ReflectionClass(Scopes::class))->getConstants());
        $missingScopes = [];
        foreach ($spec['scopes'] as $scope) {
            if (!str_starts_with($scope, 'command_') && !in_array($scope, $constants, true)) {
                $missingScopes[] = $scope;
            }
        }

        return [
            'covered' => $covered,
            'uncovered' => $uncovered,
            'allowListed' => $allowListed,
            'staleAllowList' => $staleAllowList,
            'unknownRequests' => $unknownRequests,
            'missingScopes' => $missingScopes,
        ];
    }

    /**
     * Whether the report shows full coverage.
     */
    public static function isComplete(array $report): bool
    {
        return $report['uncovered'] === []
            && $report['staleAllowList'] === []
            && $report['unknownRequests'] === []
            && $report['missingScopes'] === [];
    }
}
