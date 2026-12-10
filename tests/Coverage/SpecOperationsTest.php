<?php

namespace BrightleafDigital\Tests\Coverage;

use PHPUnit\Framework\TestCase;

/**
 * The drift check compares operations and scopes, not the spec commit they were read from.
 */
class SpecOperationsTest extends TestCase
{
    private static function committed(): array
    {
        return SpecOperations::loadCommitted();
    }

    public function testOnlyMetadataDifferingIsNoDifference(): void
    {
        $new = self::committed();
        $new['commit'] = str_repeat('a', 40);
        $new['commit_date'] = '2030-01-01T00:00:00Z';

        $this->assertSame([], SpecOperations::diff(self::committed(), $new));
    }

    public function testAnAddedOperationIsADifference(): void
    {
        $new = self::committed();
        $new['operations'][] = [
            'operationId' => 'getNewThing',
            'method' => 'GET',
            'path' => '/new_things',
            'deprecated' => false,
            'command' => false,
        ];

        $this->assertSame(
            ['operation added: getNewThing (GET /new_things)'],
            SpecOperations::diff(self::committed(), $new)
        );
    }

    public function testARemovedOperationIsADifference(): void
    {
        $new = self::committed();
        $removed = array_shift($new['operations']);

        $this->assertSame(
            ["operation removed: {$removed['operationId']} ({$removed['method']} {$removed['path']})"],
            SpecOperations::diff(self::committed(), $new)
        );
    }

    public function testAChangedDeprecatedFlagIsADifference(): void
    {
        $new = self::committed();
        $new['operations'][0]['deprecated'] = !$new['operations'][0]['deprecated'];

        $differences = SpecOperations::diff(self::committed(), $new);

        $this->assertCount(1, $differences);
        $this->assertStringContainsString($new['operations'][0]['operationId'] . ' deprecated', $differences[0]);
    }

    public function testAChangedPathIsADifference(): void
    {
        $new = self::committed();
        $new['operations'][0]['path'] .= '/moved';

        $this->assertCount(1, SpecOperations::diff(self::committed(), $new));
    }

    public function testAnAddedOrRemovedScopeIsADifference(): void
    {
        $added = self::committed();
        $added['scopes'][] = 'new_things:read';
        $removed = self::committed();
        array_pop($removed['scopes']);

        $this->assertSame(['scope added: new_things:read'], SpecOperations::diff(self::committed(), $added));
        $this->assertCount(1, SpecOperations::diff(self::committed(), $removed));
    }
}
