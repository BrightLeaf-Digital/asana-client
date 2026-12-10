<?php

namespace BrightleafDigital\Tests\Coverage;

use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * The operations and OAuth scopes of Asana's OpenAPI spec, as committed in asana-operations.json.
 *
 * The JSON file is generated from a clone of https://github.com/Asana/openapi (defs/asana_oas.yaml) by
 * tests/Coverage/spec-coverage.php, which also checks that the clone is current. The unit test reads only the
 * committed file, so it needs neither the clone nor the network.
 */
final class SpecOperations
{
    public const COMMITTED_FILE = __DIR__ . '/asana-operations.json';
    public const SPEC_REPOSITORY = 'https://github.com/Asana/openapi.git';
    public const SPEC_FILE = 'defs/asana_oas.yaml';

    private const HTTP_METHODS = ['get', 'put', 'post', 'delete', 'patch', 'head', 'options'];

    /**
     * Load the committed operation list.
     *
     * @return array<string, mixed> source, commit, commit_date, operations (operationId, method, path, deprecated,
     *                              command) and scopes.
     */
    public static function loadCommitted(): array
    {
        $json = file_get_contents(self::COMMITTED_FILE);
        if ($json === false) {
            throw new RuntimeException('Cannot read ' . self::COMMITTED_FILE);
        }
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Build the operation list from a spec file.
     *
     * @return array<string, mixed> source, commit, commit_date, operations (operationId, method, path, deprecated,
     *                              command) and scopes.
     */
    public static function fromSpec(string $specFile, string $commit, string $commitDate): array
    {
        $spec = Yaml::parseFile($specFile);

        $operations = [];
        foreach ($spec['paths'] as $path => $node) {
            foreach ($node as $method => $operation) {
                if (!in_array($method, self::HTTP_METHODS, true) || !is_array($operation)) {
                    continue;
                }
                $operations[] = [
                    'operationId' => (string) $operation['operationId'],
                    'method' => strtoupper($method),
                    'path' => (string) $path,
                    'deprecated' => (bool) ($operation['deprecated'] ?? false),
                    'command' => self::isCommandPath((string) $path),
                ];
            }
        }
        usort($operations, fn (array $a, array $b) => [$a['path'], $a['method']] <=> [$b['path'], $b['method']]);

        $scopes = array_keys(
            $spec['components']['securitySchemes']['oauth2']['flows']['authorizationCode']['scopes'] ?? []
        );
        sort($scopes);

        return [
            'source' => self::SPEC_REPOSITORY . ' ' . self::SPEC_FILE,
            'commit' => $commit,
            'commit_date' => $commitDate,
            'operations' => $operations,
            'scopes' => array_map('strval', $scopes),
        ];
    }

    /**
     * The differences that matter between two operation lists: operations added, removed or changed (method,
     * path, deprecated or command flag) and scopes added or removed. The spec commit and its date are not
     * compared, so an upstream commit that leaves the operations alone is no difference.
     *
     * @param array $old The committed list.
     * @param array $new The list generated from the current spec.
     * @return list<string> One line per difference; empty when the lists match.
     */
    public static function diff(array $old, array $new): array
    {
        $index = static function (array $list): array {
            $byId = [];
            foreach ($list['operations'] ?? [] as $operation) {
                $byId[$operation['operationId']] = [
                    'method' => $operation['method'],
                    'path' => $operation['path'],
                    'deprecated' => (bool) $operation['deprecated'],
                    'command' => (bool) $operation['command'],
                ];
            }
            return $byId;
        };
        $before = $index($old);
        $after = $index($new);

        $differences = [];
        foreach (array_diff_key($after, $before) as $id => $operation) {
            $differences[] = "operation added: $id ({$operation['method']} {$operation['path']})";
        }
        foreach (array_diff_key($before, $after) as $id => $operation) {
            $differences[] = "operation removed: $id ({$operation['method']} {$operation['path']})";
        }
        foreach (array_intersect_key($after, $before) as $id => $operation) {
            foreach ($operation as $field => $value) {
                if ($before[$id][$field] !== $value) {
                    $differences[] = sprintf(
                        'operation changed: %s %s %s -> %s',
                        $id,
                        $field,
                        var_export($before[$id][$field], true),
                        var_export($value, true)
                    );
                }
            }
        }

        $oldScopes = $old['scopes'] ?? [];
        $newScopes = $new['scopes'] ?? [];
        foreach (array_diff($newScopes, $oldScopes) as $scope) {
            $differences[] = "scope added: $scope";
        }
        foreach (array_diff($oldScopes, $newScopes) as $scope) {
            $differences[] = "scope removed: $scope";
        }

        return $differences;
    }

    /**
     * Encode a list the way it is committed: stable order, one entry per line.
     */
    public static function encode(array $list): string
    {
        return json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * METHOD and path with every path parameter replaced by {}, e.g. "GET /tasks/{}/tags". Numeric GIDs and "me"
     * (which Asana accepts wherever a user GID is expected) count as parameters.
     */
    public static function normalize(string $method, string $path): string
    {
        $segments = explode('/', trim($path, '/'));
        foreach ($segments as $i => $segment) {
            if (preg_match('/^\{.+}$/', $segment) || preg_match('/^\d+$/', $segment) || $segment === 'me') {
                $segments[$i] = '{}';
            }
        }
        return strtoupper($method) . ' /' . implode('/', $segments);
    }

    /**
     * Operations of the Asana Command product live under /command.
     */
    public static function isCommandPath(string $path): bool
    {
        return str_starts_with($path, '/command/') || $path === '/command';
    }
}
