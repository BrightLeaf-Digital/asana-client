<?php

namespace BrightleafDigital\Tests\Coverage;

use BrightleafDigital\Api\BaseApiService;
use BrightleafDigital\Async\RequestRecorder;
use Closure;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

/**
 * Calls every public method of every API service against a RequestRecorder and reports the request each one makes.
 *
 * Arguments are generated from parameter names and types. A method that rejects every generated combination needs
 * an entry in FIXTURES; one that completes without a request is a helper (webhook verification, builders...) and is
 * reported separately.
 */
final class ServiceRecorder
{
    /**
     * Arguments for methods whose validation the generated arguments cannot satisfy, keyed "Class::method".
     *
     * @var array<string, list<mixed>>
     */
    private const FIXTURES = [
        // resource_type is read from $options, which the generated arguments leave empty.
        'TypeaheadApiService::typeaheadForWorkspace' => ['12345', ['resource_type' => 'task']],
    ];

    /**
     * Values that satisfy the validation of most write methods.
     */
    private const KITCHEN_SINK = [
        'name' => 'Coverage',
        'description' => 'Coverage',
        'item' => '12345',
        'date' => '2026-01-01',
        'title' => 'Coverage',
        'text' => 'Coverage',
        'workspace' => '12345',
        'project' => '12345',
        'team' => '12345',
        'user' => '12345',
        'parent' => '12345',
        'resource' => '12345',
        'target' => 'https://example.test/hook',
        'resource_type' => 'task',
        'resource_subtype' => 'text',
        'type' => 'text',
        'status_type' => 'on_track',
        'color' => 'light-green',
        'due_on' => '2026-01-01',
        'start_on' => '2026-01-01',
        'entered_on' => '2026-01-01',
        'duration_minutes' => 1,
        'members' => '12345',
        'followers' => ['12345'],
        'teams' => ['12345'],
        'emoji' => 'thumbsup',
        'access_level' => 'editor',
        'role' => 'editor',
        'member' => '12345',
        'base_role_type' => 'member',
        'table' => '12345',
        'custom_field' => '12345',
        'time_period' => '12345',
        'supporting_resource' => '12345',
        'contribution_weight' => 1,
        'export_request_parameters' => [['resource_type' => 'task']],
        'organization' => '12345',
        'email' => 'coverage@example.test',
        'query' => 'a',
        'insert_before' => '12345',
        'section' => '12345',
        'tag' => '12345',
        'task' => '12345',
        'task_gid' => '12345',
        'dependencies' => ['12345'],
        'dependents' => ['12345'],
        'start_date' => '2026-01-01',
        'end_date' => '2026-01-02',
        'effort' => ['type' => 'hours', 'value' => 1],
        'assignee' => '12345',
        'approval_status' => 'approved',
        'rate' => 1,
        'currency_code' => 'USD',
        'actions' => [['relative_path' => '/tasks/12345', 'method' => 'get']],
    ];

    /** @var string|null Temporary file for upload methods. */
    private ?string $tempFile = null;

    /**
     * @return array{requests: array<string, array{method: string, uri: string}>, helpers: list<string>,
     *     failures: array<string, string>}
     *     requests: "Class::method" => the request it made; helpers: methods that made none;
     *     failures: methods that could not be called, with the last error.
     */
    public function recordAll(): array
    {
        $requests = [];
        $helpers = [];
        $failures = [];

        foreach (self::serviceClasses() as $class) {
            $reflection = new ReflectionClass($class);
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (
                    $method->isStatic()
                    || $method->isConstructor()
                    || $method->getDeclaringClass()->getName() === BaseApiService::class
                ) {
                    continue;
                }
                $key = $reflection->getShortName() . '::' . $method->getName();
                $result = $this->record($class, $method);
                if (is_array($result)) {
                    $requests[$key] = $result;
                } elseif ($result === null) {
                    $helpers[] = $key;
                } else {
                    $failures[$key] = $result;
                }
            }
        }

        if ($this->tempFile !== null) {
            @unlink($this->tempFile);
        }

        return ['requests' => $requests, 'helpers' => $helpers, 'failures' => $failures];
    }

    /**
     * Every concrete API service class.
     *
     * @return list<class-string<BaseApiService>>
     */
    public static function serviceClasses(): array
    {
        $classes = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/Api/*ApiService.php') ?: [] as $file) {
            $class = 'BrightleafDigital\\Api\\' . basename($file, '.php');
            if (is_subclass_of($class, BaseApiService::class) && !(new ReflectionClass($class))->isAbstract()) {
                $classes[] = $class;
            }
        }
        sort($classes);
        return $classes;
    }

    /**
     * @param class-string<BaseApiService> $class
     * @return array{method: string, uri: string}|string|null The request, an error message, or null for a helper
     *                                                        that made no request.
     */
    private function record(string $class, ReflectionMethod $method): array|string|null
    {
        $key = (new ReflectionClass($class))->getShortName() . '::' . $method->getName();
        $attempts = isset(self::FIXTURES[$key])
            ? [self::FIXTURES[$key]]
            : [
                $this->arguments($method, false, false),
                $this->arguments($method, false, true),
                $this->arguments($method, true, false),
                $this->arguments($method, true, true),
            ];

        $error = 'no attempt made';
        foreach ($attempts as $arguments) {
            $recorder = new RequestRecorder();
            $service = new $class($recorder);
            try {
                $service->{$method->getName()}(...$arguments);
            } catch (Throwable $e) {
                $error = get_class($e) . ': ' . $e->getMessage();
                continue;
            }
            $sent = $recorder->getRequests();
            if ($sent === []) {
                return null;
            }
            if (count($sent) > 1) {
                return 'makes ' . count($sent) . ' requests';
            }
            return ['method' => $sent[0]['method'], 'uri' => $sent[0]['uri']];
        }
        return $error;
    }

    /**
     * @return list<mixed>
     */
    private function arguments(ReflectionMethod $method, bool $fillOptional, bool $kitchenSink): array
    {
        $arguments = [];
        foreach ($method->getParameters() as $parameter) {
            $leaveDefault = !$fillOptional || in_array($parameter->getName(), ['options', 'responseType'], true);
            if ($parameter->isOptional() && $leaveDefault) {
                break;
            }
            $arguments[] = $this->valueFor($parameter, $kitchenSink);
        }
        return $arguments;
    }

    private function valueFor(ReflectionParameter $parameter, bool $kitchenSink): mixed
    {
        $name = $parameter->getName();
        $type = $parameter->getType();
        $typeName = $type instanceof ReflectionNamedType ? $type->getName() : 'mixed';

        return match (true) {
            $typeName === 'array' && str_ends_with(strtolower($name), 'gids') => ['12345'],
            $typeName === 'array' && $name === 'headers' => [],
            $typeName === 'array' && $name === 'actions' => [['relative_path' => '/tasks/12345', 'method' => 'get']],
            $typeName === 'array' => $kitchenSink ? self::KITCHEN_SINK : [],
            $typeName === 'int' => 1,
            $typeName === 'float' => 1.0,
            $typeName === 'bool' => true,
            $name === 'filePath' => $this->tempFile(),
            $name === 'fileName' => 'coverage.txt',
            $name === 'fileContents', $name === 'payload', $name === 'body' => 'coverage',
            $name === 'signature' => 'signature',
            $name === 'secret' => 'secret',
            stripos($name, 'email') !== false => 'coverage@example.test',
            (bool) preg_match('/(date|On)$/', $name) => '2026-01-01',
            default => '12345',
        };
    }

    private function tempFile(): string
    {
        if ($this->tempFile === null) {
            $this->tempFile = (string) tempnam(sys_get_temp_dir(), 'asana-coverage');
            file_put_contents($this->tempFile, 'coverage');
        }
        return $this->tempFile;
    }
}
