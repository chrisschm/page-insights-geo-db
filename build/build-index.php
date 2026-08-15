<?php

declare(strict_types=1);

// Runs the unmodified CountryIndexBuilder pipeline from
// chrisschm/grav-plugin-page-insights (checked out read-only into
// plugin-src/ by the workflow) against the live RIR/NRO source, and writes
// the result to dist/ for the workflow to publish as a release asset.
//
// Deliberately just requires the three source files directly rather than
// going through the plugin's own Composer autoloader/vendor tree (which
// isn't checked out here) - these three classes have no dependencies
// beyond each other and core PHP, by design (see their own doc comments in
// grav-plugin-page-insights: "no HTTP, no file I/O" for RirStatsParser,
// "pure text-in/ranges-out").

require __DIR__ . '/../plugin-src/classes/Geolocation/Ip.php';
require __DIR__ . '/../plugin-src/classes/Geolocation/RirStatsParser.php';
require __DIR__ . '/../plugin-src/classes/Geolocation/CountryIndexBuilder.php';

use Grav\Plugin\PageInsights\Geolocation\CountryIndexBuilder;

$distDir = __DIR__ . '/../dist';
if (!is_dir($distDir) && !mkdir($distDir, 0755, true) && !is_dir($distDir)) {
    fwrite(STDERR, "Unable to create dist/ directory\n");
    exit(1);
}

$outputPath = $distDir . '/geo-country-index.bin';

try {
    $result = (new CountryIndexBuilder())->build($outputPath);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Build failed: ' . $e->getMessage() . "\n");
    exit(1);
}

$summary = sprintf(
    "Built %s UTC from the RIPE/NRO combined RIR delegated-stats snapshot " .
    "(source date: %s).\n\n" .
    "- IPv4 entries: %d\n" .
    "- IPv6 entries: %d\n" .
    "- File size: %s\n\n" .
    "Format: PIGC1 (see CountryIndexBuilder.php's class doc comment in the " .
    "plugin repo for the exact byte layout). Built by this repo's " .
    "build-geo-db.yml workflow, unmodified page-insights source code.\n",
    gmdate('Y-m-d H:i:s', $result['builtAt']),
    $result['sourceDate'] ?? 'unknown',
    $result['ipv4Entries'],
    $result['ipv6Entries'],
    format_bytes($result['fileSize'])
);

file_put_contents($distDir . '/release-notes.md', $summary);

fwrite(STDOUT, $summary);

function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $kb = $bytes / 1024;
    if ($kb < 1024) {
        return sprintf('%.1f KB', $kb);
    }

    return sprintf('%.1f MB', $kb / 1024);
}
