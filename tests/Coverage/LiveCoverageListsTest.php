<?php

namespace BrightleafDigital\Tests\Coverage;

use BrightleafDigital\Tests\Live\LiveCoverage;
use PHPUnit\Framework\TestCase;

/**
 * Keeps the live suite's lists of excluded and dependent operations in step with the spec: an entry for an
 * operation that was renamed or removed would otherwise hide a gap in the live coverage report.
 */
class LiveCoverageListsTest extends TestCase
{
    /**
     * @return array<string, true> Implemented operations by operationId.
     */
    private static function implemented(): array
    {
        $implemented = [];
        foreach (SpecOperations::loadCommitted()['operations'] as $operation) {
            if (!$operation['command'] && !isset(CoverageReport::NOT_IMPLEMENTED[$operation['operationId']])) {
                $implemented[$operation['operationId']] = true;
            }
        }
        return $implemented;
    }

    public function testExcludedOperationsExistAndHaveAReason(): void
    {
        $implemented = self::implemented();

        foreach (LiveCoverage::EXCLUDED as $operationId => $reason) {
            $this->assertArrayHasKey($operationId, $implemented, "$operationId is not an implemented operation");
            $this->assertNotSame('', trim($reason), "$operationId has no reason");
        }
    }

    public function testDependentOperationsAndTheirPrerequisitesExist(): void
    {
        $implemented = self::implemented();

        foreach (LiveCoverage::REQUIRES as $operationId => $prerequisite) {
            $this->assertArrayHasKey($operationId, $implemented, "$operationId is not an implemented operation");
            $this->assertArrayHasKey($prerequisite, $implemented, "$prerequisite is not an implemented operation");
            $this->assertArrayNotHasKey(
                $operationId,
                LiveCoverage::EXCLUDED,
                "$operationId is both excluded and listed as dependent"
            );
        }
    }

    public function testNothingIsRecordedWithoutALiveRun(): void
    {
        $report = LiveCoverage::report();

        $this->assertSame([], $report['exercised']);
        $this->assertSame(count(self::implemented()), $report['total']);
        $this->assertCount(count(LiveCoverage::EXCLUDED), $report['excluded']);
    }
}
