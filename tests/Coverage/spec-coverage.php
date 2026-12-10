<?php

/**
 * Bring the bundled Asana OpenAPI spec up to date and check the library covers it.
 *
 * Usage: composer spec:coverage [-- --check] [-- --no-fetch]
 *
 *   1. docs/openapi must be a clone of https://github.com/Asana/openapi (it is gitignored). The script fetches
 *      origin and fast-forwards to origin/master, unless --no-fetch is given.
 *   2. It refuses to go on if the clone is missing or still behind origin/master.
 *   3. It regenerates tests/Coverage/asana-operations.json from defs/asana_oas.yaml. With --check it does not
 *      write the file but fails if the committed file differs from the spec.
 *   4. It records every service method's request and compares them with the spec, the same comparison the unit
 *      test ApiCoverageTest makes against the committed file.
 *
 * Exits 0 only when the clone is current, the committed list matches it and every operation is covered or
 * deliberately allow-listed.
 */

use BrightleafDigital\Tests\Coverage\CoverageReport;
use BrightleafDigital\Tests\Coverage\ServiceRecorder;
use BrightleafDigital\Tests\Coverage\SpecOperations;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? [];
$check = in_array('--check', $arguments, true);
$fetch = !in_array('--no-fetch', $arguments, true);
$clone = $root . '/docs/openapi';

$fail = static function (string $message): never {
    fwrite(STDERR, 'NOT COVERED: ' . $message . PHP_EOL);
    exit(1);
};
$git = static function (string $arguments) use ($clone): array {
    exec('git -C ' . escapeshellarg($clone) . ' ' . $arguments . ' 2>&1', $output, $status);
    return [$status, trim(implode("\n", $output))];
};

if (!is_dir($clone . '/.git')) {
    $fail("docs/openapi is missing. Clone it with:\n  git clone " . SpecOperations::SPEC_REPOSITORY . ' docs/openapi');
}

if ($fetch) {
    [$status, $output] = $git('fetch --quiet origin master');
    if ($status !== 0) {
        $fail("could not fetch docs/openapi from origin:\n$output");
    }
    [$status, $output] = $git('merge --ff-only --quiet origin/master');
    if ($status !== 0) {
        $fail("could not fast-forward docs/openapi to origin/master:\n$output");
    }
}

[$status, $behind] = $git('rev-list --count HEAD..origin/master');
if ($status !== 0 || (int) $behind > 0) {
    $fail($status !== 0 ? "cannot compare docs/openapi with origin/master:\n$behind"
        : "docs/openapi is $behind commit(s) behind origin/master; run without --no-fetch or pull it.");
}

[, $commit] = $git('rev-parse HEAD');
[, $date] = $git('log -1 --format=%cI');
$fresh = SpecOperations::fromSpec($clone . '/' . SpecOperations::SPEC_FILE, $commit, $date);
$freshJson = SpecOperations::encode($fresh);
$committedJson = is_file(SpecOperations::COMMITTED_FILE) ? file_get_contents(SpecOperations::COMMITTED_FILE) : '';

if ($committedJson !== $freshJson) {
    $committed = $committedJson !== '' ? json_decode($committedJson, true) : ['operations' => [], 'scopes' => []];
    $ids = fn (array $list) => array_column($list['operations'], 'operationId');
    $added = array_diff($ids($fresh), $ids($committed));
    $removed = array_diff($ids($committed), $ids($fresh));
    $summary = sprintf(
        "operations added: %s\noperations removed: %s\nscopes added: %s",
        $added === [] ? 'none' : implode(', ', $added),
        $removed === [] ? 'none' : implode(', ', $removed),
        implode(', ', array_diff($fresh['scopes'], $committed['scopes'])) ?: 'none'
    );
    if ($check) {
        $fail("tests/Coverage/asana-operations.json does not match the spec at $commit.\n$summary");
    }
    file_put_contents(SpecOperations::COMMITTED_FILE, $freshJson);
    echo "Updated tests/Coverage/asana-operations.json to spec commit $commit; commit it.\n$summary\n";
}

$recorded = (new ServiceRecorder())->recordAll();
if ($recorded['failures'] !== []) {
    $lines = [];
    foreach ($recorded['failures'] as $method => $error) {
        $lines[] = "  $method: $error";
    }
    $fail("some service methods could not be recorded (add a fixture in ServiceRecorder):\n" . implode("\n", $lines));
}

$report = CoverageReport::compare($fresh, $recorded['requests']);
$operations = count($fresh['operations']);
printf(
    "Spec %s (%s): %d operations, %d covered, %d allow-listed, %d uncovered.\n",
    substr($commit, 0, 7),
    $date,
    $operations,
    count($report['covered']),
    count($report['allowListed']),
    count($report['uncovered'])
);
$sections = [
    'uncovered' => 'Uncovered',
    'staleAllowList' => 'Allow-listed but implemented',
    'missingScopes' => 'Missing scopes',
];
foreach ($sections as $key => $title) {
    if ($report[$key] !== []) {
        echo "$title:\n  " . implode("\n  ", $report[$key]) . "\n";
    }
}
foreach ($report['unknownRequests'] as $request => $methods) {
    echo "Not in the spec: $request ($methods)\n";
}

if (!CoverageReport::isComplete($report)) {
    $fail('see above.');
}
echo "Covered.\n";
