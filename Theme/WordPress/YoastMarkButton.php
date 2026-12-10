<?php

namespace Theme\WordPress;

/**
 * Stops Yoast SEO 29.0 crashing the block editor.
 *
 * Yoast 29.0's externals-components.js renders `window.yoast.analysisReport.MarkButton` for the
 * highlight (eye) button beside each SEO check, but its analysisReport package does not export
 * MarkButton. Once a post has enough text to analyse (roughly 60 words) React is handed `undefined`
 * as a component and the editor shows "unexpected error" (Minified React error #130). Seen on
 * production (WordPress 7.2) on 10 Dec 2026, on pages, posts and case studies alike.
 *
 * This supplies Yoast's own eye toggle before externals-components runs, and only when MarkButton
 * is missing, so it does nothing once Yoast ships the component.
 *
 * Remove this when `window.yoast.analysisReport.MarkButton` exists in the editor without it.
 */
class YoastMarkButton
{
    public static function init()
    {
        \add_action('enqueue_block_editor_assets', [__CLASS__, 'enqueue'], 9999);
    }

    public static function enqueue()
    {
        \wp_add_inline_script(
            'yoast-seo-externals-components',
            '(function(y){if(y&&y.analysisReport&&!y.analysisReport.MarkButton&&y.componentsNew){y.analysisReport.MarkButton=y.componentsNew.IconButtonToggle;}})(window.yoast);',
            'before'
        );
    }
}
