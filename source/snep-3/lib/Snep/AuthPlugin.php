<?php
/**
 *  This file is part of SNEP.
 *  Para território Brasileiro leia LICENCA_BR.txt
 *  All other countries read the following disclaimer
 *
 *  SNEP is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU Lesser General Public License as
 *  published by the Free Software Foundation, either version 3 of
 *  the License, or (at your option) any later version.
 *
 *  SNEP is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU Lesser General Public License for more details.
 *
 *  You should have received a copy of the GNU Lesser General Public License
 *  along with SNEP.  If not, see <http://www.gnu.org/licenses/lgpl.txt>.
 */

/**
 * Classe para controle de login
 *
 * @see Snep_Auth
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2011 OpenS Tecnologia
 * @author    Iago Uilian Berndt <iagouilian@gmail.com>
 *
 */
class Snep_AuthPlugin extends Zend_Controller_Plugin_Abstract{

    public function __construct() {}

    /**
     * Verifica se o usuaria esta logado
     */
    public function preDispatch(Zend_Controller_Request_Abstract $request){

    	$auth = Zend_Auth::getInstance();
      $action = $this->getRequest()->getActionName();
      $controller = $this->getRequest()->getControllerName();
      $module = $this->getRequest()->getModuleName();

      // push/*: app Android sem sessao do painel; a autenticacao
      // e feita no controller pelas credenciais SIP do ramal.
      $isPushRegister = ($controller === 'push' && in_array($action, array('register', 'transfer'), true));
      if (!$auth->hasIdentity() && !$isPushRegister && ($action != "redefine" && $action != "recuperation")) {
	    	$request->setModuleName("default");
	    	$request->setControllerName("auth");
	    	$request->setActionName("login");
      }

      // Force a password change while the default password is still in use.
      if ($auth->hasIdentity() && !empty($_SESSION['must_change_password'])) {
          $config = Zend_Registry::get('config');
          $forceValue = isset($config->system->force_password_change) ? strtolower((string) $config->system->force_password_change) : '';
          $force = !in_array($forceValue, array('', '0', 'false', 'no', 'off'), true);
          if ($force) {
              $allowed = ($controller === 'users' && $action === 'edit')
                      || $controller === 'auth' || $controller === 'error';
              if (!$allowed) {
                  $redirector = Zend_Controller_Action_HelperBroker::getStaticHelper('Redirector');
                  $redirector->gotoSimpleAndExit('edit', 'users', 'default', array('id' => $_SESSION['id_user']));
              }
          }
      }
    }

}
