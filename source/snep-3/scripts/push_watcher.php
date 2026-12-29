#!/usr/bin/php -q
<?php
/**
 * push_watcher.php — vigia eventos AMI de chamada recebida e dispara
 * push (FCM v1) para os apps Android registrados (push_tokens).
 *
 * Requer a chave de conta de servico do Firebase em:
 *   /etc/asterisk/certs/firebase-service-account.json   (env: SNEP_FIREBASE_SA)
 * Sem o arquivo, apenas loga a deteccao (nao envia nada).
 * Rodado pelo supervisor ([program:pushwatcher]).
 */
error_reporting(E_ERROR | E_WARNING | E_PARSE);

$libDir = realpath(__DIR__ . '/../lib');
set_include_path($libDir . PATH_SEPARATOR . get_include_path());

require_once 'Snep/Config.php';
Snep_Config::setConfigFile(Snep_Config::getConfigFile());
require_once 'Zend/Loader/Autoloader.php';
Zend_Loader_Autoloader::getInstance()->registerNamespace(array('Snep_', 'PBX_', 'Asterisk_'));
Zend_Registry::set('config', Snep_Config::getConfig());
require_once realpath(__DIR__ . '/../modules/default/controllers/PushController.php');
$db = Snep_Db::getInstance();
PushController::ensureTable();

function pw_log($msg) {
    echo '[' . date('Y-m-d H:i:s') . '] [push] ' . $msg . "\n";
    flush();
}

function b64url($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

$saPath = getenv('SNEP_FIREBASE_SA');
if ($saPath === false || $saPath === '') {
    $saPath = '/etc/asterisk/certs/firebase-service-account.json';
}
$sa = null;
if (is_readable($saPath)) {
    $sa = json_decode((string) file_get_contents($saPath), true);
}
$accessToken = null;
$accessTokenExp = 0;
$warnedNoFirebase = false;

function fcmAccessToken($sa, &$cache, &$exp) {
    if ($cache && time() < $exp - 60) {
        return $cache;
    }
    $now = time();
    $header = b64url(json_encode(array('alg' => 'RS256', 'typ' => 'JWT')));
    $claim = b64url(json_encode(array(
        'iss' => $sa['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now,
        'exp' => $now + 3600,
    )));
    $signing = $header . '.' . $claim;
    $pkey = openssl_pkey_get_private($sa['private_key']);
    if (!$pkey || !openssl_sign($signing, $sig, $pkey, OPENSSL_ALGO_SHA256)) {
        return null;
    }
    $jwt = $signing . '.' . b64url($sig);
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_POSTFIELDS => http_build_query(array(
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        )),
    ));
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($code !== 200) {
        pw_log('erro OAuth2 FCM HTTP ' . $code);
        return null;
    }
    $j = json_decode((string) $resp, true);
    $cache = $j['access_token'];
    $exp = $now + (int) $j['expires_in'];
    return $cache;
}

function fcmSend($sa, $token, $ext, $caller, &$cache, &$exp) {
    $access = fcmAccessToken($sa, $cache, $exp);
    if (!$access) {
        return false;
    }
    $url = 'https://fcm.googleapis.com/v1/projects/' . $sa['project_id'] . '/messages:send';
    $body = json_encode(array('message' => array(
        'token' => $token,
        'android' => array('priority' => 'high', 'ttl' => '60s'),
        'data' => array(
            'extension' => (string) $ext,
            'caller' => (string) $caller,
            'title' => 'MatuPBX - chamada recebida',
        ),
    )));
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => array(
            'Authorization: Bearer ' . $access,
            'Content-Type: application/json',
        ),
        CURLOPT_POSTFIELDS => $body,
    ));
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    pw_log("FCM ext=$ext HTTP $code " . substr((string) $resp, 0, 160));
    return $code >= 200 && $code < 300;
}

$cfg = Snep_Config::getConfig();
$amiHost = isset($cfg->ambiente->ip_sock) ? (string) $cfg->ambiente->ip_sock : '127.0.0.1';
$amiUser = isset($cfg->ambiente->user_sock) ? (string) $cfg->ambiente->user_sock : 'snep';
$amiSecret = isset($cfg->ambiente->pass_sock) ? (string) $cfg->ambiente->pass_sock : '';

pw_log('watcher iniciado (firebase ' . ($sa ? 'configurado' : 'NAO configurado - deteccao apenas') . ')');
$seen = array();
$lastPush = array();

while (true) {
    $sock = @fsockopen($amiHost, 5038, $errno, $errstr, 5);
    if ($sock === false) {
        pw_log('AMI indisponivel, tentando em 3s');
        sleep(3);
        continue;
    }
    stream_set_timeout($sock, 120);
    @fgets($sock, 4096);
    fwrite($sock, "Action: Login\r\nUsername: $amiUser\r\nSecret: $amiSecret\r\nEvents: on\r\n\r\n");
    $block = '';
    $loggedIn = false;
    while (!feof($sock)) {
        $line = @fgets($sock, 8192);
        if ($line === false) {
            break;
        }
        if (trim($line) === '') {
            if ($block !== '') {
                $headers = array();
                foreach (preg_split("/\r\n|\n/", trim($block)) as $hl) {
                    $p = strpos($hl, ':');
                    if ($p !== false) {
                        $headers[trim(substr($hl, 0, $p))] = trim(substr($hl, $p + 1));
                    }
                }
                if (!$loggedIn && isset($headers['Response'])) {
                    $loggedIn = ($headers['Response'] === 'Success');
                    if ($loggedIn) {
                        pw_log('AMI conectado');
                    }
                } elseif (isset($headers['Event']) && $headers['Event'] === 'Newchannel') {
                    $chan = isset($headers['Channel']) ? $headers['Channel'] : '';
                    $exten = isset($headers['Exten']) ? $headers['Exten'] : '';
                    $uid = isset($headers['Uniqueid']) ? $headers['Uniqueid'] : '';
                    $caller = isset($headers['CallerIDNum']) ? $headers['CallerIDNum'] : '';
                    pw_log('Newchannel chan=' . $chan . ' exten=' . $exten . ' caller=' . $caller);
                    $targetExt = null;
                    if ($exten !== '' && $exten !== 's') {
                        $targetExt = $exten;
                    }
                    if ($targetExt === null && preg_match('/^PJSIP\/(\d+)-/', $chan, $mm)) {
                        $targetExt = $mm[1];
                    }
                    if ($targetExt !== null && !isset($seen[$uid . '|' . $chan])
                        && (!isset($lastPush[$targetExt]) || time() - $lastPush[$targetExt] >= 10)) {
                        $seen[$uid . '|' . $chan] = true;
                        $lastPush[$targetExt] = time();
                        if (count($seen) > 500) { $seen = array_slice($seen, -200, null, true); }
                        $tokens = $db->fetchAll(
                            "SELECT token FROM push_tokens WHERE extension = ?", array($targetExt));
                        foreach ((array) $tokens as $row) {
                            if ($sa) {
                                fcmSend($sa, $row['token'], $targetExt, $caller, $accessToken, $accessTokenExp);
                            } elseif (!$warnedNoFirebase) {
                                pw_log("chamada p/ $targetExt de $caller - firebase nao configurado (token nao enviado)");
                                $warnedNoFirebase = true;
                            } else {
                                pw_log("chamada p/ $targetExt de $caller - push nao enviado (sem firebase)");
                            }
                        }
                    }
                }
            }
            $block = '';
            continue;
        }
        $block .= $line;
    }
    fclose($sock);
    pw_log('AMI desconectado, reconectando em 3s');
    sleep(3);
}
