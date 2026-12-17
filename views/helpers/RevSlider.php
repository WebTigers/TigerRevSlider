<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * `$this->revSlider('ek_…')` — place an SR Anywhere module in a theme or module view.
 *
 * Echo it where the module should appear: SR Anywhere draws the module right after its script tag. Takes a
 * key (`ek_…` / `gk_…`) or a pasted embed line; anything else returns '' (a bad key prints nothing).
 *
 *     <?= $this->revSlider('ek_h4mqz7kxp2vt6wnra3ce') ?>
 *
 * @api
 */
class Revslider_View_Helper_RevSlider extends Zend_View_Helper_Abstract
{
    /**
     * @param string $key an embed key or a pasted embed line
     * @return string the embed line, or ''
     */
    public function revSlider($key)
    {
        if (!class_exists('Revslider_Embed')) {
            require_once dirname(__DIR__, 2) . '/lib/Revslider/Embed.php';
        }
        return Revslider_Embed::tag($key);
    }
}
