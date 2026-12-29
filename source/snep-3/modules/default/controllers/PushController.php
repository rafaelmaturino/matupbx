<?php
/**
 * PushController — registro de tokens push (FCM) dos apps Android.
 *
 * Autenticacao pelas credenciais SIP do ramal (ext + secret), pois o app
 * nao tem sessao do painel. O token e usado pelo push_watcher.php para
 * acordar o app quando uma chamada chega ao ramal.
 */
class PushController extends Zend_Controller_Action {

    public static function ensureTable() {
        $db = Snep_Db::getInstance();
        $db->query(
            "CREATE TABLE IF NOT EXISTS push_tokens (
                id INT NOT NULL AUTO_INCREMENT,
                extension VARCHAR(16) NOT NULL,
                token VARCHAR(512) NOT NULL,
                platform VARCHAR(20) NOT NULL DEFAULT 'android',
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_push_token (extension, token)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }

    public function init() {
        $this->view->baseUrl = Zend_Controller_Front::getInstance()->getBaseUrl();
    }

    /**
     * registerAction - POST ext, pass, token. JSON {ok:bool,...}.
     */
    public function registerAction() {
        while (ob_get_level()) { ob_end_clean(); }
        $this->_helper->layout()->disableLayout();
        header('Content-Type: application/json; charset=UTF-8');

        $ext = trim((string) $this->_getParam('ext', ''));
        $pass = (string) $this->_getParam('pass', '');
        $token = trim((string) $this->_getParam('token', ''));

        $out = array('ok' => false);
        if ($ext === '' || $token === '') {
            $out['error'] = 'ext/token obrigatorios';
            echo json_encode($out);
            exit;
        }

        $db = Zend_Registry::get('db');
        $secret = $db->fetchOne(
            "SELECT secret FROM peers WHERE name = ? AND peer_type = 'R'", array($ext));
        if (!$secret || !hash_equals((string) $secret, $pass)) {
            http_response_code(401);
            $out['error'] = 'nao autorizado';
            echo json_encode($out);
            exit;
        }

        self::ensureTable();
        $now = date('Y-m-d H:i:s');
        $db->query(
            "INSERT INTO push_tokens (extension, token, platform, created_at, updated_at)
             VALUES (?, ?, 'android', ?, ?)
             ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at)",
            array($ext, $token, $now, $now)
        );
        $out = array('ok' => true, 'extension' => $ext);
        echo json_encode($out);
        exit;
    }

    /**
     * transferAction - POST ext, pass, target.
     * Transferencia cega via AMI Redirect do canal do ramal chamador para
     * a extensao destino no contexto default (regras AGI disparam a
     * discagem normal). Mais confiavel que o REFER do cliente neste stack.
     */
    public function transferAction() {
        while (ob_get_level()) { ob_end_clean(); }
        $this->_helper->layout()->disableLayout();
        header('Content-Type: application/json; charset=UTF-8');

        $ext = trim((string) $this->_getParam('ext', ''));
        $pass = (string) $this->_getParam('pass', '');
        $target = preg_replace('/[^0-9*#\+\-]/', '', trim((string) $this->_getParam('target', '')));

        $out = array('ok' => false);
        if ($ext === '' || $target === '') {
            $out['error'] = 'ext/target obrigatorios';
            echo json_encode($out);
            exit;
        }

        $db = Zend_Registry::get('db');
        $secret = $db->fetchOne(
            "SELECT secret FROM peers WHERE name = ? AND peer_type = 'R'", array($ext));
        if (!$secret || !hash_equals((string) $secret, $pass)) {
            http_response_code(401);
            $out['error'] = 'nao autorizado';
            echo json_encode($out);
            exit;
        }

        $cfg = Snep_Config::getConfig();
        $host = isset($cfg->ambiente->ip_sock) ? (string) $cfg->ambiente->ip_sock : '127.0.0.1';
        $user = isset($cfg->ambiente->user_sock) ? (string) $cfg->ambiente->user_sock : 'snep';
        $amiSecret = isset($cfg->ambiente->pass_sock) ? (string) $cfg->ambiente->pass_sock : '';

        $sock = @fsockopen($host, 5038, $errno, $errstr, 3);
        if ($sock === false) {
            $out['error'] = 'AMI indisponivel';
            echo json_encode($out);
            exit;
        }
        stream_set_timeout($sock, 3);
        @fgets($sock, 4096);
        fwrite($sock, "Action: Login\r\nUsername: $user\r\nSecret: $amiSecret\r\nEvents: off\r\n\r\n");
        $login = $this->amiReadBlock($sock);
        if (strpos($login, 'Success') === false) {
            fclose($sock);
            $out['error'] = 'login AMI falhou';
            echo json_encode($out);
            exit;
        }

        fwrite($sock, "Action: Status\r\nActionID: push-transfer\r\n\r\n");
        $channelToRedirect = null;
        $raw = '';
        stream_set_timeout($sock, 3);
        // Le bloco a bloco ate o bloco StatusComplete, para nao
        // deixar resto (ListItems) contaminando a resposta do Redirect.
        $blocks = array();
        while (!feof($sock)) {
            $block = '';
            while (!feof($sock)) {
                $line = fgets($sock, 8192);
                if ($line === false) { break 2; }
                $block .= $line;
                if (trim($line) === '') { break; }
            }
            $blocks[] = $block;
            $raw .= $block;
            if (strpos($block, 'EventList: Complete') !== false) { break; }
        }
        foreach (preg_split("/\r\n\r\n|\n\n/", $raw) as $block) {
            $h = array();
            foreach (preg_split("/\r\n|\n/", trim($block)) as $hl) {
                $pos = strpos($hl, ':');
                if ($pos !== false) {
                    $h[trim(substr($hl, 0, $pos))] = trim(substr($hl, $pos + 1));
                }
            }
            // AMI Status emite Event: Status (nao Newstate)
            if (!isset($h['Event']) || !in_array($h['Event'], array('Status', 'Newchannel', 'Newstate'), true)) {
                continue;
            }
            $chan = isset($h['Channel']) ? $h['Channel'] : '';
            $pattern = '/^PJSIP\/' . preg_quote($ext, '/') . '(-|$)/';
            $stateOk = (isset($h['ChannelState']) && (string) $h['ChannelState'] === '6')
                || (isset($h['ChannelStateDesc']) && $h['ChannelStateDesc'] === 'Up');
            if (preg_match($pattern, $chan) && $stateOk) {
                $channelToRedirect = $chan;
                break;
            }
        }
        if ($channelToRedirect === null) {
            fclose($sock);
            $out['error'] = 'chamada nao encontrada no ramal';
            echo json_encode($out);
            exit;
        }

        // AMI usa o cabecalho "Exten:" (como no Originate), nao "Extension:"
        fwrite($sock, "Action: Redirect\r\nChannel: $channelToRedirect\r\n"
            . "Context: default\r\nExten: $target\r\nPriority: 1\r\nActionID: push-transfer-redir\r\n\r\n");
        $resp = $this->amiReadBlock($sock);
        fclose($sock);
        if (strpos($resp, 'Success') === false) {
            $out['error'] = 'Redirect falhou: ' . trim($resp);
            echo json_encode($out);
            exit;
        }
        $out = array('ok' => true, 'channel' => $channelToRedirect, 'target' => $target);
        echo json_encode($out);
        exit;
    }

    private function amiReadBlock($sock) {
        $data = '';
        while (!feof($sock)) {
            $line = fgets($sock, 8192);
            if ($line === false) { break; }
            $data .= $line;
            if (trim($line) === '') { break; }
        }
        return $data;
    }
}
