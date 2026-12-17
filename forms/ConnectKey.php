<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Revslider_Form_ConnectKey — connect this site with a key made in SR Anywhere → Settings → Connections.
 *
 * @api
 */
class Revslider_Form_ConnectKey extends Revslider_Form_Write
{
    /** @return array the element schema */
    protected function elements(): array
    {
        return [
            ['password', 'key', [
                'required'   => true,
                'filters'    => ['StringTrim'],
                'validators' => [['Regex', false, ['pattern' => Revslider_Anywhere::CONNECTION_KEY_PATTERN, 'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'revslider.error.key_shape',
                ]]]],
                'attribs'    => ['class' => 'form-control', 'autocomplete' => 'off', 'spellcheck' => 'false'],
            ]],
        ];
    }
}
