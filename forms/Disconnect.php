<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Revslider_Form_Disconnect — end this site's connection to SR Anywhere (the CSRF token is the whole form).
 *
 * @api
 */
class Revslider_Form_Disconnect extends Revslider_Form_Write
{
    /** @return array the element schema */
    protected function elements(): array
    {
        return [];
    }
}
