<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Revslider_Embed — the one place an SR Anywhere embed line is built.
 *
 * SR Anywhere places a module with one async script tag whose module appears right after the tag:
 *
 *     <script src="https://embed.sliderrevolution.com/i/ek_…/embed.js" async></script>
 *
 * A module key is `ek_…`; a page (a one-page site, a group of modules) is `gk_…` and lives under `/g/`.
 * Everything a visitor's browser loads comes from that one host, so the host is a CONSTANT here, never a
 * setting and never anything a page author typed. An author gives a key (or pastes the whole line, which is
 * reduced to its key); anything that is not a well-formed key on that host is refused and prints nothing.
 *
 * Pure: no I/O, no config — safe to call from a shortcode, a view helper or a test.
 *
 * @api
 */
class Revslider_Embed
{
    /** Where every module is delivered from (fixed — never configurable). */
    const DELIVERY = 'https://embed.sliderrevolution.com';

    /**
     * The embed line's src as a builder rule (Tiger_Cms_Renderer::registerEmbed): module under /i/, page
     * under /g/, the key captured as $1. Anchored to the delivery host; the shortcode re-validates the key.
     */
    const SRC_RULE = '^https://embed\\.sliderrevolution\\.com/(?:i/(ek_[a-z0-9]{6,64})|g/(gk_[a-z0-9]{6,64}))/embed\\.js$';

    /** The shortcode an embed line becomes ($1 = a module key, $2 = a page key; one is always empty). */
    const SHORTCODE_RULE = '[revslider key="$1$2"]';

    /** A module key (`ek_`) or a page/group key (`gk_`): SR Anywhere's own published shape. */
    const KEY_PATTERN = '/^(ek|gk)_[a-z0-9]{6,64}$/';

    /**
     * Whether a value is a well-formed embed key.
     *
     * @param mixed $key
     * @return bool
     */
    public static function isKey($key)
    {
        return is_string($key) && preg_match(self::KEY_PATTERN, $key) === 1;
    }

    /**
     * Reduce what an author gave us to a key: a bare key, or a pasted embed line / URL on the delivery host.
     *
     * @param mixed $input a key, `<script src="…/embed.js" async></script>`, or the bare src URL
     * @return string|null the key, or null when the input is not an SR Anywhere embed
     */
    public static function keyFrom($input)
    {
        if (!is_string($input)) { return null; }
        $input = trim(html_entity_decode($input, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($input === '') { return null; }
        $lower = strtolower($input);
        if (self::isKey($lower)) { return $lower; }

        // A pasted line: take the src. A bare URL: the input itself.
        $src = $input;
        if (stripos($input, '<script') !== false) {
            if (!preg_match('/\bsrc\s*=\s*(["\']?)([^"\'\s>]+)\1/i', $input, $m)) { return null; }
            $src = $m[2];
        }
        if (preg_match('/[\x5c\s\x00-\x1f\x7f]/', $src)) { return null; }

        $parts = parse_url($src);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) { return null; }
        if (strtolower($parts['scheme'] ?? '') !== 'https' || strtolower($parts['host'] ?? '') !== 'embed.sliderrevolution.com') {
            return null;
        }
        if (!preg_match('#^/([ig])/((?:ek|gk)_[a-z0-9]{6,64})/embed\.js$#', strtolower($parts['path'] ?? ''), $m)) {
            return null;
        }
        // The route must match the key's kind: a module under /i/, a page under /g/.
        if (($m[1] === 'i') !== (strncmp($m[2], 'ek_', 3) === 0)) { return null; }
        return $m[2];
    }

    /**
     * The script URL for a key (no HTML).
     *
     * @param string $key
     * @return string|null
     */
    public static function src($key)
    {
        if (!self::isKey($key)) { return null; }
        $route = strncmp($key, 'gk_', 3) === 0 ? 'g' : 'i';
        return self::DELIVERY . '/' . $route . '/' . $key . '/embed.js';
    }

    /**
     * The embed line for a key, or '' when the key is not valid (a bad key prints nothing).
     *
     * An EXTERNAL async script, placed where the module should appear — the module draws itself right after
     * the tag, so it can't be moved into the page footer like an ordinary page script.
     *
     * @param mixed $key a key or a pasted embed line
     * @return string
     */
    public static function tag($key)
    {
        $key = self::keyFrom($key);
        $src = $key === null ? null : self::src($key);
        if ($src === null) { return ''; }
        return '<script src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" async></script>';
    }

    /**
     * The shortcode an author types for a key.
     *
     * @param string $key
     * @return string
     */
    public static function shortcode($key)
    {
        return self::isKey($key) ? '[revslider key="' . $key . '"]' : '';
    }
}
