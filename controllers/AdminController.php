<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Revslider_AdminController — the TigerRevSlider page: SR Anywhere signup link, this site's connection to the
 * owner's own SR Anywhere account, and their modules with ready shortcodes.
 *
 * Thin, per ADMIN.md: `index` renders the shell and everything on it loads from / posts to `/api`
 * (Revslider_Service_Anywhere). `connect` / `callback` are the two legs of SR Anywhere's OAuth consent, which
 * must be browser redirects; the PKCE verifier and state stay in this admin's session. Admin only
 * (configs/acl.ini).
 */
class Revslider_AdminController extends Tiger_Controller_Admin_Action
{
    /** Admin shell comes from the base; keep the explicit cascade hook. */
    public function init()
    {
        parent::init();
    }

    /** The page. */
    public function indexAction()
    {
        $this->view->title       = 'Slider Revolution Anywhere — Tiger Admin';
        $this->view->signupUrl   = Revslider_Anywhere::SIGNUP;
        $this->view->pricingUrl  = Revslider_Anywhere::PRICING;
        $this->view->portalUrl   = Revslider_Anywhere::PORTAL;
        $this->view->oauthOk     = Revslider_Anywhere::oauthAvailable($this->_redirectUri());
        $this->view->canStore    = Revslider_Anywhere::canStore();
        $this->view->csrfForm    = new Revslider_Form_Disconnect();   // one token for every write on the page

        $flash = new Zend_Session_Namespace('RevsliderFlash');
        $this->view->flash = isset($flash->message) ? ['message' => (string) $flash->message, 'type' => (string) $flash->type] : null;
        unset($flash->message, $flash->type);
    }

    /** `/revslider/admin/connect` — send the admin to SR Anywhere's consent page. */
    public function connectAction()
    {
        $this->_helper->layout()->disableLayout();
        $this->_helper->viewRenderer->setNoRender(true);

        $out = Revslider_Anywhere::startOauth($this->_redirectUri());
        if (!$out['ok']) {
            $this->_flash($out['error'], 'error');
            $this->_redirect('/revslider/admin');
            return;
        }
        $ns = new Zend_Session_Namespace('RevsliderOauth');
        $ns->state    = $out['state'];
        $ns->verifier = $out['verifier'];
        $ns->started  = time();
        $this->_redirect($out['url']);
    }

    /** `/revslider/admin/callback` — SR Anywhere sends the admin back here with `code` + `state`. */
    public function callbackAction()
    {
        $this->_helper->layout()->disableLayout();
        $this->_helper->viewRenderer->setNoRender(true);
        $req = $this->getRequest();

        $ns       = new Zend_Session_Namespace('RevsliderOauth');
        $state    = (string) ($ns->state ?? '');
        $verifier = (string) ($ns->verifier ?? '');
        $fresh    = time() - (int) ($ns->started ?? 0) <= 600;
        unset($ns->state, $ns->verifier, $ns->started);   // single use, whatever happens next

        if ((string) $req->getParam('error') !== '') {
            $this->_flash('revslider.error.denied', 'error');
        } elseif ($state === '' || !$fresh || !hash_equals($state, (string) $req->getParam('state'))) {
            $this->_flash('revslider.error.expired', 'error');
        } else {
            try {
                $out = Revslider_Anywhere::finishOauth((string) $req->getParam('code'), $verifier, $this->_redirectUri());
            } catch (Throwable $e) {
                $out = ['ok' => false, 'error' => 'revslider.error.unreachable'];
            }
            $this->_flash($out['ok'] ? 'revslider.admin.connected' : $out['error'], $out['ok'] ? 'success' : 'error');
        }
        $this->_redirect('/revslider/admin');
    }

    /** The OAuth return address (https behind the ALB — Tiger_Application normalises the forwarded scheme). */
    protected function _redirectUri()
    {
        $req = $this->getRequest();
        return $req->getScheme() . '://' . $req->getHttpHost() . '/revslider/admin/callback';
    }

    /** A one-shot message (an i18n key) that survives the redirect. */
    protected function _flash($key, $type)
    {
        $ns = new Zend_Session_Namespace('RevsliderFlash');
        $ns->message = (string) $key;
        $ns->type    = (string) $type;
    }
}
