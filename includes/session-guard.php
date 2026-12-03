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

/**
 * Session check for the helper endpoints in includes/ that are requested
 * directly by the browser (ip_status_*.php). They read the database and talk
 * to AMI, so they must only answer an authenticated MatuPBX session.
 */
if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
    session_start();
}

$matupbxAuthorized = isset($_SESSION['id_user']) && ctype_digit((string) $_SESSION['id_user']);

if (!$matupbxAuthorized) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(array('error' => 'authentication required'));
    exit;
}

unset($matupbxAuthorized);
