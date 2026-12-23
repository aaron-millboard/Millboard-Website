<?php

namespace Theme\WordPress;

/**
 * Slow falling snow over the homepage of every site, Christmas 2026.
 *
 * Decoration only: the layer has pointer-events:none, so every click,
 * tap, hover and scroll goes straight through to the page underneath.
 * Hidden for visitors who ask for reduced motion.
 *
 * Shows until 00:00 UK time on 5 Jan 2027, then prints nothing.
 * Temporary: delete this class and its init() line after that date.
 *
 * CSS only and inline on purpose: nothing to build, no script, and
 * nothing for Perfmatters Remove Unused CSS to strip.
 */
class HomepageSnow
{
    private const FLAKES = 36;

    public static function init(): void
    {
        \add_action('wp_footer', [self::class, 'render']);
    }

    /**
     * @param int|null $now Unix time, for testing. Defaults to now.
     */
    public static function active(?int $now = null): bool
    {
        $ends = (new \DateTimeImmutable('2027-01-05 00:00:00', new \DateTimeZone('Europe/London')))->getTimestamp();

        return ($now ?? \time()) < $ends;
    }

    public static function markup(): string
    {
        $flakes = '';
        for ($i = 0; $i < self::FLAKES; $i++) {
            // Fixed spread, not random: the page HTML is cached anyway.
            $left     = ($i * 37) % 100;
            $size     = 10 + ($i % 4) * 4;
            $duration = 35 + ($i * 7) % 30;
            // Negative delay: each flake starts part-way down, so the
            // snow is already falling when the page opens.
            $delay    = -(($i * 13) % $duration);
            $opacity  = 0.55 + ($i % 3) * 0.15;

            $flakes .= '<i style="left:' . $left . '%;width:' . $size . 'px;height:' . $size . 'px;opacity:' . $opacity
                . ';animation-duration:' . $duration . 's;animation-delay:' . $delay . 's"></i>';
        }

        return '<style>'
            . '.homepage-snow{position:fixed;top:0;left:0;width:100%;height:100%;overflow:hidden;pointer-events:none;z-index:9999}'
            . '.homepage-snow i{position:absolute;top:0;background:url("' . self::flake() . '") center/contain no-repeat;'
            . 'animation:homepage-snow-fall linear infinite;will-change:transform}'
            . '@keyframes homepage-snow-fall{from{transform:translate(0,-5vh) rotate(0)}to{transform:translate(4vw,105vh) rotate(180deg)}}'
            . '@media (prefers-reduced-motion:reduce){.homepage-snow{display:none}}'
            . '</style>'
            . '<div class="homepage-snow" aria-hidden="true">' . $flakes . '</div>';
    }

    /**
     * One six-arm snowflake as an inline SVG, so it looks the same on
     * every device (a snowflake character turns into an emoji on phones).
     * Drawn twice: a soft brown edge under the white, which keeps it
     * visible on the pale sections without a CSS filter.
     */
    private static function flake(): string
    {
        $arm  = 'M12 2v20M12 6l-2.5-2.5M12 6l2.5-2.5M12 18l-2.5 2.5M12 18l2.5 2.5';
        $arms = '';
        foreach ([0, 60, 120] as $turn) {
            $arms .= "<path transform='rotate(" . $turn . " 12 12)' d='" . $arm . "'/>";
        }

        $svg = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke-linecap='round'>"
            . "<g stroke='#3c322d' stroke-opacity='.35' stroke-width='3'>" . $arms . '</g>'
            . "<g stroke='#fff' stroke-width='1.5'>" . $arms . '</g></svg>';

        return 'data:image/svg+xml,' . \str_replace(['#', '<', '>'], ['%23', '%3C', '%3E'], $svg);
    }

    public static function render(): void
    {
        if (\is_front_page() && self::active()) {
            echo self::markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup, no input.
        }
    }
}
