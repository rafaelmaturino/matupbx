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


require_once "AMI.php";
$ami = new AMI ();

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


// Get Trunks Sip from database - table: trunks
$like = 'SIP%';
$data = $conn->query("SELECT id,name,channel,callerid,host,username,type, disabled from trunks where channel LIKE '".$like."' OR channel LIKE 'PJSIP%'");

// Popula troncos com itens faltantes do array
$troncos = array();
foreach ($data as $tronco) {
    array_push($troncos, $tronco);
}

foreach ($troncos as $key => $val) {    
    $ami = new AMI ();
    $troncos[$key]['status'] = "N.D.";
    $troncos[$key]['latencia'] = "N.D.";
    
    //Get information about peer
    $sip_username = $val['type'] === "VIRTUAL" ? substr($val['channel'], 4): $val['username'];
    // PJSIP channel names are stored as PJSIP/<endpoint>
    if (strpos($val['channel'], 'PJSIP/') === 0) {
        $sip_username = substr($val['channel'], 6);
    }
    // Endpoint name in snep-pjsip.conf is the peer name (trunks.name),
    // while username is the provider account. For PJSIP status we must
    // query by endpoint name, not by provider username.
    $endpoint = $val['name'];
    $res_peer = $ami->get_sippeer($endpoint);
    if (!$res_peer) {
        $res_peer = $ami->get_sippeer($sip_username);
    }
    if ($res_peer && isset($res_peer['status'])) {
        if (strripos($res_peer['status'], "ok") !== false) {
           $troncos[$key]['latencia'] = $res_peer['status'];
       } else {
           $troncos[$key]['latencia'] = ucwords($res_peer['status']);
       }
    }
    // Get information about registry (chan_sip only; PJSIP has no SIPshowregistry)
    if ($val['type'] === "VIRTUAL" && $res_peer) {
        $troncos[$key]['host'] = isset($res_peer['tohost']) ? $res_peer['tohost']
            : (isset($res_peer['ipaddress']) ? $res_peer['ipaddress'] : $troncos[$key]['host']);
    }
    $sip_driver = isset($setup['sip_driver']) ? strtolower($setup['sip_driver']) : 'sip';
    if ($sip_driver !== 'pjsip' && strpos(isset($val['channel']) ? $val['channel'] : '', 'PJSIP/') !== 0) {
        $res_reg = $ami->get_SIPshowregistry($troncos[$key]['host'],$sip_username);
        if ($res_reg && isset($res_reg['state'])) {
            $troncos[$key]['status'] = $res_reg['state'];
        }
    } else {
        // PJSIP: outbound registration state wins; latency from qualify when present.
        static $pjsip_regs = null;
        if ($pjsip_regs === null) {
            $pjsip_regs = $ami->get_pjsip_registrations();
        }
        if (isset($pjsip_regs[$endpoint]['status']) && $pjsip_regs[$endpoint]['status'] !== '') {
            $regStatus = $pjsip_regs[$endpoint]['status'];
            $troncos[$key]['status'] = (strcasecmp($regStatus, 'Registered') === 0) ? 'Registrado' : $regStatus;
            if (strcasecmp($pjsip_regs[$endpoint]['status'], 'Registered') === 0
                && !(isset($res_peer['status']) && stripos($res_peer['status'], 'OK') !== false)) {
                // Sem contato qualificado: latência = estado do registro
                // (o endpoint PJSIP de tronco registrado não tem AOR contact
                //  para qualify; o status do registro é a prova de vida).
                $troncos[$key]['latencia'] = (strcasecmp($regStatus, 'Registered') === 0) ? 'Registrado' : $regStatus;
            }
        } elseif ($res_peer && isset($res_peer['status'])) {
            $troncos[$key]['status'] = $res_peer['status'];
        }
    }
}

foreach ($troncos as $key => $val) {
    unset($troncos[$key]['channel']);
    unset($troncos[$key]['username']);
    if (trim($troncos[$key]['latencia']) === "") {
        $troncos[$key]['latencia'] = "Unreachable";
    }
    if (trim($troncos[$key]['status']) === "") {
        $troncos[$key]['status'] = "N.D.";
    }
}
$troncos_sip = $troncos ;

/* -------------------------------------------------------------------------- */

// Get Trunks IAX from database - table: trunks
$like = 'IAX%';
$data = $conn->query("SELECT id,channel,callerid,host,username,type from trunks where channel LIKE '".$like."'");

// Popula troncos com itens faltantes do array
$troncos = array();
foreach ($data as $tronco) {
    array_push($troncos, $tronco);
}

$peer_list = $ami->get_IAXpeerlist(); if (!is_array($peer_list)) { $peer_list = array(); }
$reg_list = $ami->get_IAXregistry();

foreach ($troncos as $key => $val) {
    $troncos[$key]['status'] = "N.D.";
    $troncos[$key]['latencia'] = "N.D.";

    // Get information about peer
    $iax_username = $val['type'] === "VIRTUAL" ? substr($val['channel'], 5): $val['username'];
    foreach ($peer_list as $pl_key => $pl_val) {
        if ($pl_val['objectname'] === $iax_username) {
            $troncos[$key]['latencia'] = $pl_val['status'];
        }
    }

    //Get information about registry
    
    if ($val['type'] === "VIRTUAL" && isset($res_peer['ipaddress'])) {
       $troncos[$key]['host'] = $res_peer['ipaddress'] ;
    }
    $res_reg = $ami->get_IAXregistry($troncos[$key]['host'],$iax_username);
    if ($res_reg && isset($res_reg['state'])) {
        $troncos[$key]['status'] = $res_reg['state'];
    }
}

foreach ($troncos as $key => $val) {
    unset($troncos[$key]['channel']);
    unset($troncos[$key]['username']);
    if ($troncos[$key]['latencia'] === "") {
        $troncos[$key]['latencia'] = "Unreachable";
    }
    if (trim($troncos[$key]['status']) === "") {
        $troncos[$key]['status'] = "N.D.";
    }
}

$troncos_iax = $troncos ;

$troncos = array_merge($troncos_sip,$troncos_iax) ;

$out = array_values($troncos);
$ret = json_encode($out);
echo $ret ;
