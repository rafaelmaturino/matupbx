<?php
/**
 * ParkingController — chamadas estacionadas (call parking) via AMI.
 *
 * Lista quem estacionou, em qual posição (701–720) e busca a chamada
 * (Originate do ramal do usuário para a posição no contexto parkedcalls).
 * As posições têm hints BLF (res_parking parkinghints) para telefones.
 */
class ParkingController extends Zend_Controller_Action {

    public function init() {
        $this->view->baseUrl = Zend_Controller_Front::getInstance()->getBaseUrl();
        $this->view->key = Snep_Dashboard_Manager::getKey(
            Zend_Controller_Front::getInstance()->getRequest()->getModuleName(),
            Zend_Controller_Front::getInstance()->getRequest()->getControllerName(),
            Zend_Controller_Front::getInstance()->getRequest()->getActionName());
    }

    public function indexAction() {
        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
            $this->view->translate("Parked Calls")));
        $db = Zend_Registry::get('db');
        $this->view->extensions = $db->query(
            "SELECT name FROM peers WHERE peer_type='R' AND name != 'admin' AND (disabled IS NULL OR disabled != 1) ORDER BY name"
        )->fetchAll();
        $user = $this->currentUsername();
        $this->view->userExt = ($user !== '' && ctype_digit($user)) ? $user : '';
    }

    /**
     * dataAction - JSON das chamadas estacionadas (polling da tela).
     */
    public function dataAction() {
        while (ob_get_level()) { ob_end_clean(); }
        $this->_helper->layout()->disableLayout();
        header('Content-Type: application/json; charset=UTF-8');
        try {
            $parked = $this->parkedCallsViaAmi();
            $out = array('ok' => true, 'parked' => $parked);
        } catch (Exception $e) {
            $out = array('ok' => false, 'error' => $e->getMessage(), 'parked' => array());
        }
        echo json_encode($out);
        exit;
    }

    /**
     * fetchAction - busca uma chamada estacionada originando o ramal
     * do usuário para a posição (contexto parkedcalls). JSON.
     */
    public function fetchAction() {
        while (ob_get_level()) { ob_end_clean(); }
        $this->_helper->layout()->disableLayout();
        header('Content-Type: application/json; charset=UTF-8');
        $out = array('ok' => false, 'error' => '');
        try {
            $pos = trim((string) $this->_getParam('pos'));
            $peer = trim((string) $this->_getParam('peer'));
            $device = trim((string) $this->_getParam('device'));
            if (!preg_match('/^7\d\d$/', $pos)) {
                throw new Exception('Posicao invalida');
            }
            if (!preg_match('/^[A-Za-z0-9_-]+$/', $peer)) {
                throw new Exception('Ramal invalido');
            }
            $db = Zend_Registry::get('db');
            $exists = $db->fetchOne(
                "SELECT COUNT(*) FROM peers WHERE name = ? AND peer_type='R'", array($peer));
            if (!$exists) {
                throw new Exception('Ramal nao encontrado');
            }
            // A posição precisa estar ocupada neste momento.
            $occupied = false;
            foreach ($this->parkedCallsViaAmi() as $call) {
                if ((string) $call['exten'] === $pos) { $occupied = true; break; }
            }
            if (!$occupied) {
                throw new Exception('Posicao ' . $pos . ' nao esta ocupada');
            }
            if ($device === 'web') {
                $resp = $this->originateWebViaAmi($peer, 'parkedcalls', $pos, $peer);
            } else {
                $resp = $this->originateViaAmi('PJSIP/' . $peer, 'parkedcalls', $pos, $peer);
            }
            if (strpos($resp, 'Success') === false) {
                throw new Exception('AMI Originate falhou: ' . trim($resp));
            }
            $out = array('ok' => true, 'pos' => $pos, 'peer' => $peer);
        } catch (Exception $e) {
            $out['error'] = $e->getMessage();
        }
        echo json_encode($out);
        exit;
    }

    private function currentUsername() {
        $id = isset($_SESSION['id_user']) ? (int) $_SESSION['id_user'] : 0;
        if ($id <= 0) { return ''; }
        $db = Zend_Registry::get('db');
        $name = $db->fetchOne("SELECT name FROM users WHERE id = ?", array($id));
        return ($name === false || $name === null) ? '' : (string) $name;
    }

    private function amiSocket() {
        $cfg = Snep_Config::getConfig();
        $host = isset($cfg->ambiente->ip_sock) ? (string) $cfg->ambiente->ip_sock : '127.0.0.1';
        $user = isset($cfg->ambiente->user_sock) ? (string) $cfg->ambiente->user_sock : 'snep';
        $secret = isset($cfg->ambiente->pass_sock) ? (string) $cfg->ambiente->pass_sock : '';
        $sock = @fsockopen($host, 5038, $errno, $errstr, 3);
        if ($sock === false) {
            throw new Exception('AMI indisponivel');
        }
        stream_set_timeout($sock, 3);
        @fgets($sock, 4096); // banner
        fwrite($sock, "Action: Login\r\nUsername: $user\r\nSecret: $secret\r\nEvents: off\r\n\r\n");
        $resp = $this->amiReadBlock($sock);
        if (strpos($resp, 'Success') === false) {
            fclose($sock);
            throw new Exception('Login AMI falhou');
        }
        return $sock;
    }

    private function amiReadBlock($sock) {
        $data = '';
        while (!feof($sock)) {
            $line = fgets($sock, 4096);
            if ($line === false) { break; }
            $data .= $line;
            if (trim($line) === '') { break; }
        }
        return $data;
    }

    private function parkedCallsViaAmi() {
        $sock = $this->amiSocket();
        fwrite($sock, "Action: ParkedCalls\r\nActionID: parking-" . uniqid() . "\r\n\r\n");
        $raw = '';
        stream_set_timeout($sock, 3);
        while (!feof($sock)) {
            $chunk = fgets($sock, 4096);
            if ($chunk === false) { break; }
            $raw .= $chunk;
            if (strpos($chunk, 'ParkedCallsComplete') !== false) {
                // consome ate a linha em branco fim do evento
                $this->amiReadBlock($sock);
                break;
            }
        }
        fclose($sock);

        $parked = array();
        foreach (preg_split("/\r\n\r\n|\n\n/", $raw) as $block) {
            $headers = array();
            foreach (preg_split("/\r\n|\n/", trim($block)) as $line) {
                $p = strpos($line, ':');
                if ($p !== false) {
                    $headers[trim(substr($line, 0, $p))] = trim(substr($line, $p + 1));
                }
            }
            if (!isset($headers['Event']) || $headers['Event'] !== 'ParkedCall') {
                continue;
            }
            // Asterisk 24: campos Parkee*/ParkingSpace/ParkingDuration;
            // versoes antigas: Channel/Exten/Duration. Aceita os dois.
            $duration = isset($headers['ParkingDuration']) ? (int) $headers['ParkingDuration']
                : (isset($headers['Duration']) ? (int) $headers['Duration'] : 0);
            $parked[] = array(
                'exten' => isset($headers['ParkingSpace']) ? $headers['ParkingSpace'] : (isset($headers['Exten']) ? $headers['Exten'] : (isset($headers['Extension']) ? $headers['Extension'] : '')),
                'channel' => isset($headers['ParkeeChannel']) ? $headers['ParkeeChannel'] : (isset($headers['Channel']) ? $headers['Channel'] : ''),
                'caller' => isset($headers['ParkeeCallerIDNum']) ? $headers['ParkeeCallerIDNum'] : (isset($headers['CallerIDNum']) ? $headers['CallerIDNum'] : (isset($headers['CallerID']) ? $headers['CallerID'] : '')),
                'caller_name' => isset($headers['ParkeeCallerIDName']) ? $headers['ParkeeCallerIDName'] : (isset($headers['CallerIDName']) ? $headers['CallerIDName'] : ''),
                'parked_by' => isset($headers['ParkerDialString']) ? $headers['ParkerDialString'] : (isset($headers['ParkedBy']) ? $headers['ParkedBy'] : (isset($headers['Parker']) ? $headers['Parker'] : '')),
                'lot' => isset($headers['Parkinglot']) ? $headers['Parkinglot'] : (isset($headers['ParkingLot']) ? $headers['ParkingLot'] : 'default'),
                'duration' => $duration,
                'duration_label' => sprintf('%d:%02d', (int) ($duration / 60), $duration % 60),
            );
        }
        return $parked;
    }

    /**
     * Originate para o webphone: o endpoint -web compartilha o AOR com o
     * telefone fisico e a originacao pelo endpoint pode escolher o contato
     * errado. Mira a URI do contato WebSocket (PJSIP/<peer>-web/<uri>),
     * tentando cada contato ate um canal aparecer; fallback p/ o endpoint.
     */
    private function originateWebViaAmi($peer, $context, $extension, $callerId) {
        $resp = '';
        try {
            foreach ($this->webContactsViaAmi($peer) as $uri) {
                $resp = $this->originateViaAmi('PJSIP/' . $peer . '-web/' . $uri, $context, $extension, $callerId);
                if (strpos($resp, 'Success') === false) {
                    continue;
                }
                sleep(1);
                if ($this->channelExistsViaAmi($peer . '-web')) {
                    return $resp;
                }
            }
        } catch (Exception $e) {
            // cai para a originacao pelo endpoint abaixo
        }
        return $this->originateViaAmi('PJSIP/' . $peer . '-web', $context, $extension, $callerId);
    }

    private function webContactsViaAmi($peer) {
        $sock = $this->amiSocket();
        fwrite($sock, "Action: PJSIPShowEndpoint\r\nEndpoint: $peer-web\r\nActionID: parking-contacts-" . uniqid() . "\r\n\r\n");
        stream_set_timeout($sock, 2);
        $raw = '';
        while (!feof($sock)) {
            $line = fgets($sock, 8192);
            if ($line === false) { break; }
            $raw .= $line;
        }
        fclose($sock);
        $uris = array();
        foreach (preg_split("/\r\n|\n/", $raw) as $line) {
            if (strpos($line, 'Contacts: ') !== 0) {
                continue;
            }
            foreach (explode(',', substr($line, strlen('Contacts: '))) as $entry) {
                $entry = trim($entry);
                $slash = strpos($entry, '/');
                if ($slash === false) {
                    continue;
                }
                $uri = substr($entry, $slash + 1);
                if (strpos($uri, 'transport=ws') !== false && !in_array($uri, $uris, true)) {
                    $uris[] = $uri;
                }
            }
        }
        return $uris;
    }

    private function channelExistsViaAmi($needle) {
        try {
            $sock = $this->amiSocket();
            fwrite($sock, "Action: Command\r\nCommand: core show channels\r\n\r\n");
            stream_set_timeout($sock, 2);
            $raw = '';
            while (!feof($sock)) {
                $line = fgets($sock, 8192);
                if ($line === false) { break; }
                $raw .= $line;
            }
            fclose($sock);
            return strpos($raw, $needle) !== false;
        } catch (Exception $e) {
            return false;
        }
    }

    private function originateViaAmi($channel, $context, $extension, $callerId) {
        $sock = $this->amiSocket();
        fwrite($sock, "Action: Originate\r\n"
            . "Channel: $channel\r\n"
            . "Context: $context\r\n"
            . "Exten: $extension\r\n"
            . "Priority: 1\r\n"
            . "Async: yes\r\n"
            . "Timeout: 30000\r\n"
            . "CallerID: $callerId\r\n"
            . "ActionID: parking-fetch-" . uniqid() . "\r\n\r\n");
        $resp = $this->amiReadBlock($sock);
        fclose($sock);
        return $resp;
    }
}
