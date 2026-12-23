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
            $size     = 3 + ($i % 4) * 1.5;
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
            // The soft grey edge keeps a white flake visible on the pale sections.
            . '.homepage-snow i{position:absolute;top:0;border-radius:50%;background:#fff;box-shadow:0 0 3px rgba(60,50,45,.45);'
            . 'animation:homepage-snow-fall linear infinite;will-change:transform}'
            . '@keyframes homepage-snow-fall{from{transform:translate(0,-5vh)}to{transform:translate(4vw,105vh)}}'
            . '@media (prefers-reduced-motion:reduce){.homepage-snow{display:none}}'
            . '</style>'
            . '<div class="homepage-snow" aria-hidden="true">' . $flakes . '</div>';
    }

    public static function render(): void
    {
        if (\is_front_page() && self::active()) {
            echo self::markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup, no input.
        }
    }
}
