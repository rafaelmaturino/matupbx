<?php

/**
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

/**
 * Classe to manager a Profiles.
 *
 * @see Snep_Auth_Manager
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2014 OpenS Tecnologia
 * @author    Tiago Zimmermann <tiago.zimmermann@opens.com.br>
 * 
 */
class Snep_Auth_Manager {

    public function __construct() {
        
    }

    /**
     * getUser - Method to get data users by name
     * @return <array>
     */
    public static function getUser($name) {

        $db = Zend_registry::get('db');

        $select = $db->select()
                ->from("users")
                ->where("users.name =?", $name);

        $stmt = $db->query($select);
        $user = $stmt->fetch();

        return $user;
    }

    /**
     * getPassword - Method to get data password_recovery by id of user
     * @return <array>
     */
    public static function getPassword($name) {

        $db = Zend_registry::get('db');

        $select = $db->select()
                ->from(array("p" => "password_recovery"), array("id", "user_id", "code", "attempts", "expiration"))
                ->join(array("u" => "users"), 'p.user_id = u.id', "name")
                ->where("u.name = ?", $name)
                ->order("p.created DESC");

        $stmt = $db->query($select);
        $recuperation = $stmt->fetch();

        return $recuperation;
    }

    /**
     * sendEmail - Send mail with code for user
     * @param <array> $user 
     */
    public static function sendEmail($user, $msg, $subject) {

        $config = Zend_Registry::get('config');

        $email = $user['email'];
        $mail = new Zend_Mail('UTF-8');
        $mail->setHeaderEncoding(Zend_Mime::ENCODING_BASE64);
        $mail->setBodyHtml($msg);
        $mail->setFrom($config->system->mail);
        $mail->addTo($email);
        $mail->setSubject($subject);
        $mail->send();
    }

    /**
     * addCode - Add data on table password-recovery
     * @param <array> $user
     */
    public static function addCode($user) {

        $db = Zend_Registry::get('db');

        $insert_data = array('user_id' => $user['id'],
            'code' => hash('sha256', (string) $user['code']),
            'created' => date('Y-m-d H:i:s'),
            'expiration' => $user['expiration']);

        $db->insert('password_recovery', $insert_data);
    }

    /**
     * hashPassword - Creates a secure password hash.
     * @param string $password
     * @return string
     */
    public static function hashPassword($password) {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /**
     * verifyPassword - Checks a password against a stored hash.
     * Legacy unsalted MD5 hashes are accepted for transparent migration.
     * @param string $password
     * @param string $stored
     * @return boolean
     */
    public static function verifyPassword($password, $stored) {
        if (preg_match('/^[a-f0-9]{32}$/i', (string) $stored)) {
            $digest = md5($password);
            if (function_exists('hash_equals')) {
                return hash_equals(strtolower($stored), $digest);
            }
            return strtolower($stored) === $digest;
        }
        return password_verify($password, $stored);
    }

    /**
     * needsRehash - True when the stored hash is legacy or outdated.
     * @param string $stored
     * @return boolean
     */
    public static function needsRehash($stored) {
        if (preg_match('/^[a-f0-9]{32}$/i', (string) $stored)) {
            return true;
        }
        return password_needs_rehash($stored, PASSWORD_DEFAULT);
    }

    /**
     * setPassword - Stores a new password hash for a user.
     * @param string $username
     * @param string $password
     */
    public static function setPassword($username, $password) {
        $db = Zend_Registry::get('db');
        $db->update('users', array(
            'password' => self::hashPassword($password),
            'updated' => date('Y-m-d H:i:s')), array('name = ?' => $username));
    }

    /**
     * getUpdatePass - Update password of user
     * @param <array> $data
     */
    public static function getUpdatePass($data) {

        $db = Zend_Registry::get('db');

        $update_data = array('password' => self::hashPassword($data['password']),
            'updated' => date('Y-m-d H:i:s'));

        $db->update("users", $update_data, array('name = ?' => $data['user']));
    }

    /**
     * deleteCode - Remove password recovery codes of a user.
     * @param int $userId
     */
    public static function deleteCode($userId) {
        $db = Zend_Registry::get('db');
        $db->delete('password_recovery', array('user_id = ?' => $userId));
    }

    /**
     * registerFailedAttempt - Increments the attempts of a recovery code and
     * invalidates it after five failures.
     * @param int $id
     */
    public static function registerFailedAttempt($id) {
        $db = Zend_Registry::get('db');
        $db->query('UPDATE password_recovery SET attempts = attempts + 1 WHERE id = ?', array($id));
        $row = $db->query('SELECT attempts FROM password_recovery WHERE id = ?', array($id))->fetch();
        if ($row && $row['attempts'] >= 5) {
            $db->delete('password_recovery', array('id = ?' => $id));
        }
    }

    /**
     * adduuid - Add uuid
     * @param <array> $uuid
     */
    public static function adduuid($uuid) {

        $db = Zend_Registry::get('db');

        $insert_data = array('uuid' => $uuid,
            'created' => date('Y-m-d H:i:s'));

        $db->insert('itc_register', $insert_data);
    }

}

?>