<?php
/**
 * Self-check for Theme\WordPress\HomepageSnow. No WordPress needed:
 *   php docs/homepage-snow-selfcheck.php            runs the checks
 *   php docs/homepage-snow-selfcheck.php --markup   prints the overlay HTML
 */

require __DIR__ . '/../Theme/WordPress/HomepageSnow.php';

use Theme\WordPress\HomepageSnow;

$html = HomepageSnow::markup();

if (in_array('--markup', $argv, true)) {
    echo $html;
    exit(0);
}

$london = new DateTimeZone('Europe/London');
$at     = static fn(string $when): int => (new DateTimeImmutable($when, $london))->getTimestamp();

$checks = [
    'on at Christmas'                  => HomepageSnow::active($at('2026-12-25 12:00:00')) === true,
    'on at 23:59:59 on 4 Jan'          => HomepageSnow::active($at('2027-01-04 23:59:59')) === true,
    'off at 00:00 on 5 Jan'            => HomepageSnow::active($at('2027-01-05 00:00:00')) === false,
    // The invariant: the layer must never take a click.
    'layer ignores the pointer'        => strpos($html, '.homepage-snow{position:fixed;') !== false
        && strpos($html, 'pointer-events:none') !== false,
    'hidden from assistive technology' => strpos($html, 'aria-hidden="true"') !== false,
    'off for reduced motion'           => strpos($html, 'prefers-reduced-motion:reduce){.homepage-snow{display:none}') !== false,
    'no script'                        => stripos($html, '<script') === false,
    '36 flakes'                        => substr_count($html, '<i style=') === 36,
];

$failed = array_keys(array_filter($checks, static fn(bool $ok): bool => !$ok));
foreach ($checks as $name => $ok) {
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $name . PHP_EOL;
}
exit($failed ? 1 : 0);
