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
 * CSRF token helper.
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2026 SNEP Restore
 */
class Snep_Csrf {

    const SESSION_KEY = 'snep_csrf_token';

    /**
     * getToken - Returns the session CSRF token, creating it when needed.
     * @return string
     */
    public static function getToken() {
        if (empty($_SESSION[self::SESSION_KEY])) {
            if (function_exists('random_bytes')) {
                $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
            } else {
                $_SESSION[self::SESSION_KEY] = bin2hex(openssl_random_pseudo_bytes(32));
            }
        }
        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * isValid - Constant time check of a received token.
     * @param string $token
     * @return boolean
     */
    public static function isValid($token) {
        if (!is_string($token) || $token === '' || empty($_SESSION[self::SESSION_KEY])) {
            return false;
        }
        if (function_exists('hash_equals')) {
            return hash_equals($_SESSION[self::SESSION_KEY], $token);
        }
        return $_SESSION[self::SESSION_KEY] === $token;
    }

}
