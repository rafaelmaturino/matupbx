<?php

/**
 *  This file is part of MatuPBX.
 *
 *  MatuPBX is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation, either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  MatuPBX is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with MatuPBX.  If not, see <http://www.gnu.org/licenses/>.
 */
require_once "Zend/Acl.php";

/**
 * MatuPBX Acl Manager
 *
 * @author Henrique Grolli Bassotto <henrique@opens.com.br>
 * @category  MatuPBX
 * @package   MatuPBX
 * @copyright Copyright (c) 2010 OpenS Tecnologia
 */
class Snep_Acl extends Zend_Acl {

    /**
     * Singleton instance of this class.
     *
     * @var Snep_Acl
     */
    protected static $instance;

    protected function __clone() { /* Singleton */
    }

    /**
     * Class constructor and base resources inicialization.
     */
    protected function __construct() {
        $this->addRole("guest");
        $this->add(new Zend_Acl_Resource('unknown'));
        $this->allow("guest", new Zend_Acl_Resource('unknown'), 'add');
        $this->deny("guest", "unknown");
    }

    /**
     * Returns the single instance of this class.
     *
     * @return Snep_Acl
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * check if exists username discarding case sensitive
     * @param <string> $username
     * @return <array>
     */
    public static function getCaseSensitive($username) {

        $db = Zend_Registry::get('db');

        $select = $db->select()
                ->from('users')
                ->where('BINARY name = ?', $username);

        $stmt = $db->query($select);
        $case = $stmt->fetch();

        return $case;
    }

}
