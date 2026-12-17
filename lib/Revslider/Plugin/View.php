<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Revslider_Plugin_View — adds the module's view helpers (`revSlider()`) to the shared view.
 *
 * Runs at routeStartup, after the application has built the view, so the order the module bootstraps
 * in never matters. Idempotent (ZF1 keeps one entry per prefix).
 */
class Revslider_Plugin_View extends Zend_Controller_Plugin_Abstract
{
    /** @var string */
    protected $_dir;

    /** @param string $dir the module's views/helpers directory */
    public function __construct($dir)
    {
        $this->_dir = (string) $dir;
    }

    /** @param Zend_Controller_Request_Abstract $request */
    public function routeStartup(Zend_Controller_Request_Abstract $request)
    {
        self::addTo(Zend_Registry::isRegistered('Tiger_View') ? Zend_Registry::get('Tiger_View') : null, $this->_dir);
        $renderer = Zend_Controller_Action_HelperBroker::getStaticHelper('viewRenderer');
        self::addTo($renderer->view ?? null, $this->_dir);
    }

    /**
     * @param mixed  $view
     * @param string $dir
     * @return void
     */
    public static function addTo($view, $dir)
    {
        if ($view instanceof Zend_View_Interface && method_exists($view, 'addHelperPath')) {
            $view->addHelperPath($dir, 'Revslider_View_Helper_');
        }
    }
}
