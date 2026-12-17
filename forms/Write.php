<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Revslider_Form_Write — the shared base for every write on the TigerRevSlider admin page.
 *
 * Its only job is ONE CSRF salt for the screen: the page renders a single token and connect/disconnect both
 * validate against it (per-class salts would mint separate tokens and the second action would fail).
 *
 * @api
 */
abstract class Revslider_Form_Write extends Tiger_Form
{
    /** One salt for every TigerRevSlider admin write. */
    protected function csrfSalt(): string
    {
        return 'revslider';
    }
}
