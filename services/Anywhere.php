<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Revslider_Service_Anywhere — the `/api` surface of TigerRevSlider. Admin only.
 *
 * Reads the site's own SR Anywhere connection (account + module list) and turns a pasted embed line into the
 * shortcode an author places. Placing a module never needs any of it: `[revslider key="ek_…"]` works on a site
 * that never connected. The connection belongs to the site owner's own SR Anywhere account — Tiger stores its
 * token sealed and never shares, relays or proxies it.
 *
 * @api
 */
class Revslider_Service_Anywhere extends Tiger_Service_Service
{
    /**
     * Where this site stands: connected or not, the account summary when connected, and the SR Anywhere links
     * an admin needs (signup, pricing, portal).
     *
     * @param  array $params none
     * @apiRequest none
     * @return void
     */
    public function status(array $params): void
    {
        if (!$this->_isAllowed('status')) { $this->_error('core.api.error.not_allowed'); return; }

        $rec  = Revslider_Anywhere::connection();
        $data = [
            'connected' => $rec !== null,
            'kind'      => $rec['kind'] ?? null,
            'canStore'  => Revslider_Anywhere::canStore(),
            'links'     => [
                'signup'  => Revslider_Anywhere::SIGNUP,
                'pricing' => Revslider_Anywhere::PRICING,
                'portal'  => Revslider_Anywhere::PORTAL,
            ],
            'account'   => null,
        ];
        if ($rec !== null) {
            $data['account'] = Revslider_Anywhere::account();
            $data['owner']   = $rec['owner'] ?? '';
        }
        $this->_success($data, 'core.api.success');
    }

    /**
     * The connected account's modules and pages, each with its embed key and ready shortcode.
     *
     * @param  array $params none
     * @apiRequest none
     * @return void
     */
    public function modules(array $params): void
    {
        if (!$this->_isAllowed('modules')) { $this->_error('core.api.error.not_allowed'); return; }

        $out = Revslider_Anywhere::modules();
        if (!$out['ok']) { $this->_error($out['error']); return; }
        $this->_success(['modules' => $out['modules'], 'pages' => $out['pages']], 'core.api.success');
    }

    /**
     * Turn a pasted SR Anywhere embed line (or URL, or key) into its key and shortcode. Anything that is not
     * an SR Anywhere embed is refused.
     *
     * @param  array $params `embed`
     * @apiRequest none
     * @apiParam string embed The embed line from SR Anywhere's Publish screen, its src URL, or a bare key.
     * @return void
     */
    public function parse(array $params): void
    {
        if (!$this->_isAllowed('parse')) { $this->_error('core.api.error.not_allowed'); return; }

        $key = Revslider_Embed::keyFrom((string) ($params['embed'] ?? ''));
        if ($key === null) { $this->_error('revslider.error.not_embed'); return; }
        $this->_success([
            'key'       => $key,
            'shortcode' => Revslider_Embed::shortcode($key),
            'helper'    => "<?= \$this->revSlider('" . $key . "') ?>",
        ], 'core.api.success');
    }

    /**
     * Connect this site to the owner's SR Anywhere account with a connection key (`sra_con_…`). The key is
     * checked with SR Anywhere first and stored sealed.
     *
     * @param  array $params `key`, `_csrf` (session callers)
     * @apiRequest Revslider_Form_ConnectKey
     * @return void
     */
    public function connectKey(array $params): void
    {
        if (!$this->_isAllowed('connectKey')) { $this->_error('core.api.error.not_allowed'); return; }

        $form = new Revslider_Form_ConnectKey();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }

        try {
            $out = Revslider_Anywhere::connectWithKey((string) $form->getValue('key'));
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
            return;
        }
        if (!$out['ok']) { $this->_error($out['error']); return; }
        $this->_success(['connected' => true, 'account' => $out['account'] ?? null], 'revslider.admin.connected');
    }

    /**
     * Disconnect this site from SR Anywhere. Modules already placed keep playing — they never used the
     * connection. An OAuth grant is also ended at SR Anywhere (best effort).
     *
     * @param  array $params `_csrf` (session callers)
     * @apiRequest none
     * @apiCsrf Revslider_Form_Disconnect
     * @return void
     */
    public function disconnect(array $params): void
    {
        if (!$this->_isAllowed('disconnect')) { $this->_error('core.api.error.not_allowed'); return; }

        $form = new Revslider_Form_Disconnect();
        if (!$form->isValid($params)) { $this->_formErrors($form); return; }

        try {
            $out = Revslider_Anywhere::disconnect();
        } catch (Throwable $e) {
            $this->_error(APPLICATION_ENV !== 'production' ? $e->getMessage() : 'core.api.error.general');
            return;
        }
        $this->_success(['connected' => false, 'revoked' => $out['revoked']],
            $out['revoked'] ? 'revslider.admin.disconnected' : 'revslider.admin.disconnected_key');
    }
}
