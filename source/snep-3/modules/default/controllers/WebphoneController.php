<?php
/**
 * Webphone (WebRTC) — browser softphone via SIP.js over the Asterisk
 * PJSIP websocket transport (transport-ws, port 8088). The browser
 * registers as <extension>-web (see Snep_InterfaceConf) sharing the
 * extension AOR, so calls ring the desk phone and the browser alike.
 */
class WebphoneController extends Zend_Controller_Action {

    public function init() {

        $this->view->key = Snep_Dashboard_Manager::getKey('default', 'webphone', 'index');
    }

    public function indexAction() {

        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Webphone")));
    }
}
