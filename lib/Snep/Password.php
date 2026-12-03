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
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2014 OpenS Tecnologia
 * @author    Opens Tecnologia <desenvolvimento@opens.com.br>
 */

/**
 * Password hashing for web users.
 *
 * Users provisioned by MatuPBX get a bcrypt hash (password_hash). Historic
 * installs may still hold unsalted md5 digests; those are verified for
 * backwards compatibility and replaced on the next successful login.
 */
class Snep_Password
{
    /**
     * bcrypt is the only algorithm we generate: 60 characters, inside the
     * VARCHAR(255) that schema.sql reserves for users.password.
     */
    const ALGO = PASSWORD_BCRYPT;

    /**
     * Hash a plain text password.
     * @param <string> $password
     * @return <string>
     */
    public static function hash($password)
    {
        return password_hash((string) $password, self::ALGO);
    }

    /**
     * Legacy digest: 32 hexadecimal characters (unsalted md5).
     * @param <string> $hash
     * @return <boolean>
     */
    private static function isLegacyMd5($hash)
    {
        return is_string($hash) && preg_match('/^[0-9a-f]{32}$/i', $hash) === 1;
    }

    /**
     * True when the value already looks like a stored password, so callers
     * editing a user do not hash a hash a second time.
     * @param <string> $value
     * @return <boolean>
     */
    public static function isHashed($value)
    {
        if (!is_string($value)) {
            return false;
        }
        return self::isLegacyMd5($value) || preg_match('/^\$2[aby]\$/', $value) === 1;
    }

    /**
     * Check a plain text password against a stored hash.
     * @param <string> $password
     * @param <string> $hash
     * @return <boolean>
     */
    public static function verify($password, $hash)
    {
        if (!is_string($hash) || $hash === '') {
            return false;
        }
        if (self::isLegacyMd5($hash)) {
            return hash_equals(strtolower($hash), md5((string) $password));
        }
        return password_verify((string) $password, $hash);
    }

    /**
     * True when the stored hash should be regenerated (legacy md5, or a
     * bcrypt hash produced with weaker parameters/cost).
     * @param <string> $hash
     * @return <boolean>
     */
    public static function needsRehash($hash)
    {
        if (!is_string($hash) || $hash === '' || self::isLegacyMd5($hash)) {
            return true;
        }
        return password_needs_rehash($hash, self::ALGO);
    }

    /**
     * Session key derived from the login password.
     *
     * The old code used md5($password) verbatim as an AES key. Deriving it
     * with sha256 over a deployment secret keeps the key length correct and
     * makes it useless on another host without leaking the password itself
     * (the password is only ever an input to the digest).
     *
     * @param <string> $password
     * @return <string> 64 hex characters
     */
    public static function sessionKey($password)
    {
        $secret = '';
        if (class_exists('Zend_Registry', false) && Zend_Registry::isRegistered('config')) {
            $config = Zend_Registry::get('config');
            if (isset($config->system->session_secret)) {
                $secret = (string) $config->system->session_secret;
            }
        }
        return hash('sha256', $password . '|matupbx|' . $secret);
    }
}
