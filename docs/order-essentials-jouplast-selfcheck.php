<?php

/**
 * Self-check for the French Jouplast pedestal lookup in OrderEssentials. No
 * WordPress needed:
 *
 *   php docs/order-essentials-jouplast-selfcheck.php
 *
 * Exits non-zero and says which case failed. docs/ is in .deployignore.
 *
 * The four "matrix" cases are the FR engine's own sampled lines from the
 * "Line items" tab of Millboard-Calculator-Matrix-2026-07-31 (Ken Thompson):
 * the pedestal it emitted for that subframe and FFL. The rest are band edges.
 */

namespace {
    // Stand-in for WooCommerce: a stable fake id per SKU.
    function wc_get_product_id_by_sku($sku)
    {
        return crc32((string) $sku) % 100000 + 1;
    }

    function apply_filters($hook, $value)
    {
        return $value;
    }
}

namespace {
    require getenv('MB_CLASS') ?: __DIR__ . '/../Theme/WooCommerce/OrderEssentials.php';

    $class = '\\Theme\\WooCommerce\\OrderEssentials';
    $lookup = new ReflectionMethod($class, 'lookup_jouplast');
    $lookup->setAccessible(true);
    $reqs = new ReflectionMethod($class, 'get_jouplast_requirements');
    $reqs->setAccessible(true);

    $fail = 0;
    $check = static function (string $name, $got, $want) use (&$fail) {
        if ($got !== $want) {
            $fail++;
            echo "FAIL $name: got " . var_export($got, true) . ', want ' . var_export($want, true) . "\n";
        }
    };

    // [config, FFL, expected SKU or null, expected risers per pedestal]
    $cases = [
        // matrix rows
        ['ds51', 120, 'PIH040060-FR', 0],   // pedestal 37mm
        ['ds51', 200, 'PIH080140-FR', 0],   // 117mm
        ['ds99', 200, 'PIH050080-FR', 0],   // 69mm
        ['ds51', 300, 'PH140230-FR', 0],    // 217mm
        // edges, on pp50 (pedestal = FFL - 82)
        ['pp50', 89, null, 0],              // 7mm, below every band
        ['pp50', 90, 'PIH008020-FR', 0],    // 8
        ['pp50', 102, 'PIH008020-FR', 0],   // 20, first match wins
        ['pp50', 112, 'PIH020030L-FR', 0],  // 30
        ['pp50', 113, 'PIH040060-FR', 0],   // 31, the calculator's 40/60 (Stefan to rule)
        ['pp50', 142, 'PIH040060-FR', 0],   // 60, first match wins over 50/80
        ['pp50', 143, 'PIH050080-FR', 0],   // 61
        ['pp50', 312, 'PH140230-FR', 0],    // 230
        ['pp50', 313, 'PH140230-FR', 1],    // 231, one riser
        ['pp50', 372, 'PH140230-FR', 1],    // 290
        ['pp50', 373, 'PH140230-FR', 2],    // 291
        ['pp125', 199, 'PIH040060-FR', 0],  // 42 (pp125 deducts 125)
        ['none', 300, null, 0],             // no Jouplast config
    ];

    foreach ($cases as [$config, $ffl, $sku, $risers]) {
        $m = $lookup->invoke(null, $config, $ffl);
        $check("$config FFL $ffl sku", $m ? $m['band'][2] : null, $sku);
        $check("$config FFL $ffl risers", $m ? $m['risers'] : 0, $risers);
    }

    // Quantities: 50 m2 of pp50 residential at FFL 120 (38mm) = 325 pedestals,
    // 29.55 bags of 11 before the step rounds up.
    $r = $reqs->invoke(null, 'pp50', 120, 50.0, false);
    $check('pp50 bags', round($r[wc_get_product_id_by_sku('PIH040060-FR')] ?? 0, 4), round(325 / 11, 4));
    $check('pp50 no risers', isset($r[wc_get_product_id_by_sku('PIH060FIX-FR')]), false);

    // 20 m2 of ds99 commercial at FFL 450 (319mm): 76 pedestals of 140/230,
    // 2 risers each = 152 risers = 2.53 bags of 60.
    $r = $reqs->invoke(null, 'ds99', 450, 20.0, true);
    $check('ds99 bags', round($r[wc_get_product_id_by_sku('PH140230-FR')] ?? 0, 4), round(76 / 11, 4));
    $check('ds99 riser bags', round($r[wc_get_product_id_by_sku('PIH060FIX-FR')] ?? 0, 4), round(152 / 60, 4));

    echo $fail ? "$fail failed\n" : "all passed\n";
    exit($fail ? 1 : 0);
}
