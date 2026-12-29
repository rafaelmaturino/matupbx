<?php
/*
 *  This file is part of SNEP.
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

require_once 'Zend/Controller/Action.php';

/**
 * Authentication Controller
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2014 OpenS Tecnologia
 * @author    Opens Tecnologia <desenvolvimento@opens.com.br>
 */
class AuthController extends Zend_Controller_Action {

    /**
     * loginAction - Login on system
     */
    public function loginAction() {


        $this->view->headTitle($this->view->translate("Login"));
        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Login")));
        $this->view->hideMenu = true;
        $this->view->PAGE = "{$this->getFrontController()->getBaseUrl()}/{$this->getRequest()->getModuleName()}/{$this->getRequest()->getControllerName()}/redefine";

        $config = Zend_Registry::get('config');
        $this->view->language = $config->system->language;
        if (isset($_GET["recuperation"])) {
            $this->view->message = $this->view->translate("Password successfully recovered");
            $this->view->msgclass = 'sucess';
        }



         if (isset($_GET["indexChooseLanguage"])) {

            $configFile = Snep_Config::getConfigFile();
            $config = new Zend_Config_Ini($configFile, null, true);
            $config->system->language = $_GET["indexChooseLanguage"];
            $writer = new Zend_Config_Writer_Ini(array('config' => $config,
                'filename' => $configFile));
            $writer->write();

            Snep_Locale::setExtensionsLanguage($_GET["indexChooseLanguage"]) ;

            $this->_redirect('/');

         }


        // If you are already logged
        $auth = Zend_Auth::getInstance();
        if ($auth->hasIdentity()) {
            $this->_redirect('/');
        }

        if ($this->_request->isPost()) {

            // Filter information of user
            $f = new Zend_Filter_StripTags();
            $username = $f->filter($this->_request->getPost('user'));
            $password = $this->_request->getPost('password');

            $case = Snep_Acl::getCaseSensitive($username);

            if (empty($username) || empty($case)) {
                $this->view->message = $this->view->translate("Please enter a username");
                $this->view->msgclass = 'failure';
            } else {
                $db = Zend_Registry::get('db');

                $user = Snep_Auth_Manager::getUser($username);
                $authenticated = ($user && Snep_Auth_Manager::verifyPassword($password, $user['password']));

                if (!$authenticated) {
                    $this->view->message = $this->view->translate('User or password invalid');
                    $this->view->msgclass = 'failure';
                } else {
                    // Ask for a password change while the default password is in use
                    if (Snep_Auth_Manager::verifyPassword('CHANGEME_ADMIN_PASSWORD', $user['password'])) {
                        $_SESSION['must_change_password'] = true;
                    }

                    // Transparent migration from legacy MD5 hashes
                    if (Snep_Auth_Manager::needsRehash($user['password'])) {
                        Snep_Auth_Manager::setPassword($username, $password);
                    }

                    $auth = Zend_Auth::getInstance();
                    $auth->getStorage()->write($username);
                    Zend_Session::regenerateId();

                        $extension = $db->query($db->select()->from('users', array('id', 'name'))
                                ->where('name = ?', $username))->fetchObject();
                        $_SESSION["ENCRYPTION_KEY"] = md5($password);
                        // Retaining the old verifica.php
                        $_SESSION['id_user'] = $extension->id;
                        $_SESSION['name_user'] = $username;
                        $_SESSION['active_user'] = $extension->name;
                        $_SESSION['http_authorization'] = Snep_Usuario::encrypt("{$username}:{$password}", $_SESSION["ENCRYPTION_KEY"]);
                        $_SESSION['vinculos_user'] = "";

                        $registered = $db->query("SELECT uuid,registered_itc,noregister FROM itc_register")->fetch();

                        $_SESSION['registered'] = $registered['registered_itc'];
                        $_SESSION['uuid'] = $registered['uuid'];
                        $_SESSION['noregister'] = $registered['noregister'];

                        if(!isset($_SESSION['uuid'])){

                            $v4uuid = self::v4();
                            $_SESSION['uuid'] = $v4uuid;
                            Snep_Auth_Manager::adduuid($v4uuid);

                        }

                        $this->_redirect('/');
                }
            }
        }

        $layout = Zend_Layout::getMvcInstance();
        $layout->setLayout('login');

    }

    /**
     * v4 - Create hash uuidV4
     */
    public static function v4() {

        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',

          // 32 bits for "time_low"
          mt_rand(0, 0xffff), mt_rand(0, 0xffff),

          // 16 bits for "time_mid"
          mt_rand(0, 0xffff),

          // 16 bits for "time_hi_and_version",
          // four most significant bits holds version number 4
          mt_rand(0, 0x0fff) | 0x4000,

          // 16 bits, 8 bits for "clk_seq_hi_res",
          // 8 bits for "clk_seq_low",
          // two most significant bits holds zero and one for variant DCE1.1
          mt_rand(0, 0x3fff) | 0x8000,

          // 48 bits for "node"
          mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }

    /**
     * recuperationAction - Recuperation of password
     */
    public function recuperationAction() {

        $this->view->headTitle($this->view->translate("Password Recovery"));
        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Password Recovery")));
        $this->view->hideMenu = true;

        $layout = Zend_Layout::getMvcInstance();
        $layout->setLayout('login');

        if (isset($_GET['param'])) {
            $this->view->msgclass = 'sucess';
            $this->view->message = $this->view->translate("We've sent an access code to the email:" ). base64_decode($_GET['param']);
        }

        if ($this->_request->isPost()) {

            $data = array();
            $data['user'] = $_POST['username'];
            $data['password'] = $_POST['password'];
            $data['newpassword'] = $_POST['newpassword'];
            $data['code'] = $_POST['code'];


            if (Snep_Auth_Manager::getUser($data['user']) == false) {
                $this->view->msgclass = 'failure';
                $this->view->message = $this->view->translate("User not registered");
            } else {

                if ($data['password'] != $data['newpassword']) {
                    $this->view->msgclass = 'failure';
                    $this->view->message = $this->view->translate("Passwords do not match");
                } else {
                    $recuperation = Snep_Auth_Manager::getPassword($data['user']);

                    $codeOk = false;
                    if ($recuperation && $recuperation['attempts'] < 5) {
                        $stored = (string) $recuperation['code'];
                        $hashed = hash('sha256', (string) $data['code']);
                        $matchHash = function_exists('hash_equals')
                                ? hash_equals($stored, $hashed) : $stored === $hashed;
                        // Legacy plain-text codes (pre-hardening) are still accepted once.
                        $matchPlain = function_exists('hash_equals')
                                ? hash_equals($stored, (string) $data['code']) : $stored === (string) $data['code'];
                        $codeOk = $matchHash || $matchPlain;
                    }

                    if (!$codeOk) {
                        if ($recuperation) {
                            Snep_Auth_Manager::registerFailedAttempt($recuperation['id']);
                        }
                        $this->view->msgclass = 'failure';
                        $this->view->message = $this->view->translate("Code invalid");
                    } else {
                        $date = date("Y-m-d H:i:s");
                        $expiration = $recuperation["expiration"];
                        if (strtotime($date) > strtotime($expiration)) {
                            $this->view->msgclass = 'failure';
                            $this->view->message = $this->view->translate("Time of validity of the code was expired");
                        } else {

                            Snep_Auth_Manager::getUpdatePass($data);
                            Snep_Auth_Manager::deleteCode($recuperation['user_id']);
                            $this->_redirect("auth/login?recuperation=yes");
                        }
                    }
                }
            }
        }
    }

    /**
     * refefineAction - Redefine password
     */
    public function redefineAction() {

        $this->view->headTitle($this->view->translate("Password Recovery"));
        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Password Recovery")));
        $this->view->hideMenu = true;
        $this->view->msgclass = 'failure';

        $layout = Zend_Layout::getMvcInstance();
        $layout->setLayout('login');

        if ($this->_request->isPost()) {

            $username = $_POST["username"];

            $user = Snep_Auth_Manager::getUser($username);
            $date = date("Y-m-d H:i:s");

            if ($user == false) {
                $this->view->message = $this->view->translate("User not registered");
            } else {

                $user['code'] = $this->aleatorio();
                $user['expiration'] = date('Y-m-d H:i:s', strtotime('+1 hour', strtotime($date)));
                Snep_Auth_Manager::addCode($user);

                $code = $user['code'];
                $expiration = date('d/m/Y G:i:s', strtotime($user['expiration']));
                $config = Zend_Registry::get('config');
                $client = $config->ambiente->emp_nome;

                $msg = $this->view->translate("You asked for resetting your password the user <b>").$username;
                $msg .= $this->view->translate("</b> on PABX <b>").$client;
                $msg .= $this->view->translate("</b>.<br><br>Need to enter the code below for the redefinition.<br>Access code : <font color= red><b>") . $code;
                $msg .= $this->view->translate("</b></font><br>Your code will expire on: ") . $expiration;
                $msg .= $this->view->translate("<br><br>If you have not requested a redefinition password, please disregard<br><br><i>Team Snep</i>.");

                $subject = $this->view->translate("Redefinition password - SNEP");

                Snep_Auth_Manager::sendEmail($user, $msg, $subject);
                $mail = base64_encode($user['email']);
                $this->_redirect('/auth/recuperation?param=' . $mail);
            }
        }
    }

    /**
     * aleatorio - Riding a random code
     * @return <string>
     */
    public function aleatorio() {
        $key = "";
        $valor = "ABCDEFGHJKLMNOPQRSTUVWXYZ0123456789";
        $max = strlen($valor) - 1;
        for ($i = 0; $i < 6; $i++) {
            if (function_exists('random_int')) {
                $index = random_int(0, $max);
            } else {
                $index = ord(openssl_random_pseudo_bytes(1)) % ($max + 1);
            }
            $key .= $valor[$index];
        }
        return $key;
    }

    /**
     * logoutAction - Logoff on system
     */
    public function logoutAction() {
        if (Zend_Auth::getInstance()->hasIdentity()) {
            Zend_Auth::getInstance()->clearIdentity();
        }?>
        <script>
        clearInterval(system_status_interval); // That's 60 seconds
        </script>
        <?php
        $this->_redirect("/");
    }


}
