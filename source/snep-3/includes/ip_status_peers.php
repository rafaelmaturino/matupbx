<?php

/**
 *  This file is part of SNEP.
 *
 *  SNEP is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  SNEP is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with SNEP.  If not, see <http://www.gnu.org/licenses/>.
 */

require_once "AsteriskInfo.php";
require_once "functions.php";
require_once "AMI.php";

// Connect to database
require_once __DIR__ . '/snep_config_path.php';
$setup = parse_ini_file(snep_config_file());
$res = "mysql:host=".$setup['db.host'].";dbname=".$setup['db.dbname'];

try {
    $conn = new PDO($res,$setup["db.username"],$setup["db.password"]);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    echo 'ERROR: ' . $e->getMessage();
}


// Get Extensions Sip from database - table: peers
$data = $conn->query("SELECT id,canal,callerid,name,peer_type,disabled from peers where peer_type = 'R'");

// Popula peers com itens faltantes do array
$peers = array();
foreach ($data as $peer) {
    array_push($peers, $peer);
}

foreach ($peers as $key => $val) {
    $ami = new AMI ();
    $peers[$key]['ip'] = "N.D.";
    $peers[$key]['latencia'] = "N.D.";
    
    //Get information about peer

    $res_peer = $ami->get_sippeer($val['name']);

    if ($res_peer) {
        $peers[$key]['latencia'] = isset($res_peer['status']) ? $res_peer['status'] : "N.D.";
        if (isset($res_peer['contact'])) {
            $contact = $res_peer['contact'];
            $sub = strpos($contact, "@") !== false ? substr($contact, strpos($contact,"@")+strlen("@")) : $contact;
            $ip = strpos($sub, ":") !== false ? substr($sub,0,strpos($sub,":")) : $sub;
            if ( $ip === "" || $ip === $sub ) {
                $ip = strpos($sub,";") !== false ? substr($sub,0,strpos($sub,";")) : $sub;
            }
            $ip = preg_replace('/[^0-9a-fA-F\.:\-]/','', $ip);
            if ($ip !== '') {
                $peers[$key]['ip'] = $ip;
            }
        }
        if ($peers[$key]['ip'] === 'N.D.' && !empty($res_peer['ipaddress'])) {
            $peers[$key]['ip'] = $res_peer['ipaddress'];
        }
    }
}

foreach ($peers as $key => $val) {

    if (trim($peers[$key]['ip']) === "") {
        $peers[$key]['ip'] = "N.D.";
    }
}
$peers_sip = $peers ;


$out = array_values($peers);
$ret = json_encode($out);
echo $ret ;
