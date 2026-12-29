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
 * SIP channel driver selection (chan_sip or PJSIP).
 *
 * Configured in setup.conf [canais] sip_driver = "sip" | "pjsip".
 * Defaults to "sip" to keep the legacy behaviour.
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2026 SNEP Restore
 */
class Snep_SipDriver {

    const SIP = 'sip';
    const PJSIP = 'pjsip';

    /**
     * get - Configured driver.
     * @return string
     */
    public static function get() {
        $config = Zend_Registry::get('config');
        $driver = isset($config->canais->sip_driver) ? strtolower((string) $config->canais->sip_driver) : self::SIP;
        return $driver === self::PJSIP ? self::PJSIP : self::SIP;
    }

    /**
     * isPjsip
     * @return boolean
     */
    public static function isPjsip() {
        return self::get() === self::PJSIP;
    }

    /**
     * getChannelPrefix - Asterisk channel technology for the ramal.
     * @return string
     */
    public static function getChannelPrefix() {
        return self::isPjsip() ? 'PJSIP' : 'SIP';
    }

}
