<?php

namespace BrightleafDigital\Tests\Coverage;

use PHPUnit\Framework\TestCase;

/**
 * Every operation in Asana's OpenAPI spec is implemented by a service method, or deliberately allow-listed.
 *
 * Compares against the committed tests/Coverage/asana-operations.json, so it needs neither the network nor the
 * docs/openapi clone. `composer spec:coverage` pulls the clone, regenerates that file and runs the same
 * comparison; run it when Asana publishes a new spec.
 */
class ApiCoverageTest extends TestCase
{
    private static ?array $recorded = null;

    private static function recorded(): array
    {
        return self::$recorded ??= (new ServiceRecorder())->recordAll();
    }

    public function testTheCommittedListNamesItsSpecCommit(): void
    {
        $spec = SpecOperations::loadCommitted();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $spec['commit']);
        $this->assertNotFalse(strtotime($spec['commit_date']));
        $this->assertStringContainsString('Asana/openapi', $spec['source']);
        $this->assertNotEmpty($spec['operations']);
    }

    public function testEveryServiceMethodCanBeRecorded(): void
    {
        $this->assertSame([], self::recorded()['failures'], 'add a fixture in ServiceRecorder::FIXTURES');
    }

    public function testEverySpecOperationIsImplementedOrAllowListed(): void
    {
        $report = CoverageReport::compare(SpecOperations::loadCommitted(), self::recorded()['requests']);

        $this->assertSame([], $report['uncovered'], 'spec operations with no service method');
        $this->assertSame([], $report['staleAllowList'], 'allow-listed operations that are implemented');
        $this->assertSame([], $report['unknownRequests'], 'requests that match no spec operation');
        $this->assertSame([], $report['missingScopes'], 'spec scopes with no Scopes constant');
    }

    public function testOnlyCommandAndDeprecatedOperationsAreAllowListed(): void
    {
        $spec = SpecOperations::loadCommitted();
        $report = CoverageReport::compare($spec, self::recorded()['requests']);

        foreach (array_keys($report['allowListed']) as $label) {
            $operationId = strstr($label, ' ', true);
            $operation = current(array_filter(
                $spec['operations'],
                fn (array $op) => $op['operationId'] === $operationId
            ));
            $this->assertIsArray($operation);
            $this->assertTrue(
                $operation['command'] || $operation['deprecated'],
                "$label is allow-listed but is neither a Command nor a deprecated operation"
            );
        }
    }

    public function testEveryServiceMethodMakesASpecRequest(): void
    {
        $requests = self::recorded()['requests'];

        $this->assertGreaterThan(250, count($requests));
        foreach (self::recorded()['helpers'] as $helper) {
            $this->assertArrayNotHasKey($helper, $requests);
        }
    }
}
