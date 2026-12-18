<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Revslider_Bootstrap — TigerRevSlider: place Slider Revolution Anywhere modules on any Tiger page.
 *
 * A thin wrapper. The site owner builds and publishes modules in THEIR OWN SR Anywhere account; this module
 * only puts the embed line where it belongs:
 *   - the `[revslider key="ek_…"]` shortcode, for CMS pages, layouts and partials (html, markdown, builder);
 *   - the `$this->revSlider('ek_…')` view helper, for a theme or a module's own .phtml view;
 *   - an admin page that links out to SR Anywhere's signup, connects THIS site to the owner's account
 *     (read-only) and lists their modules with a ready-to-copy shortcode.
 * Visitors load modules straight from SR Anywhere; nothing passes through Tiger or WebTigers.
 */
class Revslider_Bootstrap extends Zend_Application_Module_Bootstrap
{
    /** Load the module's library classes (no autoloader resource type for lib/). */
    protected function _initRevsliderLib()
    {
        require_once __DIR__ . '/lib/Revslider/Embed.php';
        require_once __DIR__ . '/lib/Revslider/Anywhere.php';
        require_once __DIR__ . '/lib/Revslider/Plugin/View.php';
    }

    /** `[revslider key="ek_…"]` — the module's embed line, or nothing for a key that isn't one. */
    protected function _initRevsliderShortcode()
    {
        if (!class_exists('Tiger_Cms_Renderer')) { return; }
        Tiger_Cms_Renderer::registerShortcode('revslider', static function ($attrs) {
            $attrs = is_array($attrs) ? $attrs : [];
            return Revslider_Embed::tag($attrs['key'] ?? ($attrs['id'] ?? ''));
        });
        // A pasted SR Anywhere line in the page builder becomes the shortcode instead of being stripped
        // (Tiger 1.86+; older cores simply don't have the hook).
        if (method_exists('Tiger_Cms_Renderer', 'registerEmbed')) {
            Tiger_Cms_Renderer::registerEmbed('revslider', Revslider_Embed::SRC_RULE, Revslider_Embed::SHORTCODE_RULE);
        }
    }

    /**
     * The `revSlider()` view helper, on every view (themes, other modules, phtml CMS pages). Added from a
     * front-controller plugin because the shared view may be built after this bootstrap runs.
     */
    protected function _initRevsliderViewHelper()
    {
        Zend_Controller_Front::getInstance()->registerPlugin(new Revslider_Plugin_View(__DIR__ . '/views/helpers'));
    }

    /** The admin page (admin+, ACL-filtered). */
    protected function _initRevsliderNav()
    {
        if (!class_exists('Tiger_Admin_Nav')) { return; }
        Tiger_Admin_Nav::register([
            'key'      => 'revslider',
            'label'    => 'revslider.nav.label',
            'icon'     => 'fa-images',
            'href'     => '/revslider/admin',
            'resource' => 'Revslider_AdminController',
            'order'    => 42,
        ]);
    }
}
