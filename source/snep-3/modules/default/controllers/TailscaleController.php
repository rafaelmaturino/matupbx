<?php
/**
 *  This file is part of SNEP.
 *
 *  SNEP is free software: you can redistribute it and/or modify
 *  it under the GNU General Public License as published by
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

/**
 * TailscaleController - módulo de rede privada (Fase 1).
 *
 * "Ativar o PBX" na mesma rede dos softphones via Tailscale/Headscale:
 * o servidor ganha um endereço 100.x (tailnet) e os aparelhos Android/
 * Windows entram na mesma rede virtual; o softphone aponta para esse
 * endereço/nome MagicDNS em vez do IP público da internet.
 *
 * Modos:
 *  - official:  tailnet em tailscale.com (chave de acesso gerada no
 *               painel do Tailscale; aqui só exibimos as instruções).
 *  - headscale: servidor de controle embutido no stack MatuPBX
 *               (serviço docker profile "tailscale"); as chaves
 *               pré-autorizadas são geradas via API do Headscale.
 *
 * Configuração persistida em core_config (chaves tailscale_*).
 * Nenhuma chamada à API da Opens é feita (sistema 100% local).
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2015 OpenS Tecnologia
 */
class TailscaleController extends Zend_Controller_Action {

    private $cfgKeys = array(
        'tailscale_mode'        => 'official',
        'tailscale_server_url'  => '',
        'tailscale_api_key'     => '',
        'tailscale_namespace'   => 'matupbx',
        'tailscale_server_name' => '',
        'tailscale_enabled'     => '1', // ativado por padrão
    );

    public function init() {
        $this->view->baseUrl = Zend_Controller_Front::getInstance()->getBaseUrl();
        $this->view->key = Snep_Dashboard_Manager::getKey(
            Zend_Controller_Front::getInstance()->getRequest()->getModuleName(),
            Zend_Controller_Front::getInstance()->getRequest()->getControllerName(),
            Zend_Controller_Front::getInstance()->getRequest()->getActionName());
    }

    private function getConfig() {
        $db = Zend_Registry::get('db');
        $cfg = $this->cfgKeys;
        foreach (array_keys($cfg) as $key) {
            $val = $db->fetchOne("SELECT config_value FROM core_config WHERE config_name = ?", $key);
            if ($val !== false && $val !== null) {
                $cfg[$key] = $val;
            }
        }
        return $cfg;
    }

    private function setConfig($cfg) {
        $db = Zend_Registry::get('db');
        foreach ($this->cfgKeys as $key => $default) {
            if (!array_key_exists($key, $cfg)) {
                continue;
            }
            $exists = $db->fetchOne("SELECT COUNT(*) FROM core_config WHERE config_name = ?", $key);
            if ($exists) {
                $db->update('core_config', array('config_value' => $cfg[$key]), "config_name = " . $db->quote($key));
            } else {
                $db->insert('core_config', array('config_name' => $key, 'config_value' => $cfg[$key]));
            }
        }
    }

    /** IP da interface tailscale0 (container em host network) ou '' */
    private function serverTailIp() {
        $out = @shell_exec("(ip -4 addr show ts-matupbx 2>/dev/null || ip -4 addr show tailscale0 2>/dev/null) | grep -o 'inet [0-9.]*' | awk '{print $2}'");
        $ip = trim((string)$out);
        return $ip;
    }

    private function headscaleRequest($cfg, $method, $path, $body = null) {
        $url = rtrim($cfg['tailscale_server_url'], '/') . $path;
        $headers = array('Authorization: Bearer ' . $cfg['tailscale_api_key'], 'Content-Type: application/json');
        $opts = array(
            'http' => array(
                'method'        => $method,
                'header'        => implode("\r\n", $headers),
                'timeout'       => 5,
                'ignore_errors' => true,
            ),
        );
        if ($body !== null) {
            $opts['http']['content'] = json_encode($body);
        }
        $ctx = stream_context_create($opts);
        $raw = @file_get_contents($url, false, $ctx);
        $data = $raw ? json_decode($raw, true) : null;
        return array($raw, $data);
    }

    /** Registra ação executada + saída do comando (auditoria do módulo) */
    private function logAction($action, $command, $output, $state) {
        try {
            $output = preg_replace('/sudo: unable to resolve host.*\n?/', '', (string)$output);
            $output = substr(trim($output), 0, 2000);
            $user = (isset($_SESSION['user']) && is_string($_SESSION['user'])) ? $_SESSION['user'] : '-';
            $db = Zend_Registry::get('db');
            $db->insert('tailscale_log', array(
                'created'      => date('Y-m-d H:i:s'),
                'user_name'    => $user,
                'action'       => $action,
                'command'      => $command,
                'output'       => $output,
                'result_state' => $state,
            ));
        } catch (Exception $e) {
            // log nunca pode quebrar a ação
        }
    }

    /** Socket do daemon embutido quando ele está no ar (prioridade) */
    private function tsSocketArgs() {
        return file_exists('/run/tailscale-matupbx/tailscaled.sock') ? ' --socket=/run/tailscale-matupbx/tailscaled.sock' : '';
    }

    /** CLI do tailscale instalado na imagem (fallback: mount do host) */
    private function tsBin() {
        return file_exists('/usr/sbin/tailscale') ? '/usr/sbin/tailscale' : '/usr/local/bin/tailscale';
    }

    /** Estado do tailscaled do host (via socket compartilhado) */
    private function daemonStatus() {
        $raw = @shell_exec("tailscale" . $this->tsSocketArgs() . " status --json 2>/dev/null");
        $d = $raw ? json_decode($raw, true) : null;
        if (!is_array($d)) {
            return array('state' => 'Unavailable', 'name' => '', 'ip' => '', 'dns_name' => '');
        }
        $loggedOut = false; $hardOut = false;
        if (isset($d['Health']) && is_array($d['Health'])) {
            foreach ($d['Health'] as $h) {
                if (stripos((string)$h, 'logged out') !== false) { $loggedOut = true; $hardOut = true; break; }
                if (stripos((string)$h, 'Unable to connect to the Tailscale coordination server') !== false) { $loggedOut = true; }
            }
        }
        return array(
            'state' => isset($d['BackendState']) ? $d['BackendState'] : 'Unknown',
            'name'  => isset($d['Self']['HostName']) ? $d['Self']['HostName'] : '',
            'ip'    => isset($d['Self']['TailscaleIPs'][0]) ? $d['Self']['TailscaleIPs'][0] : '',
            'dns_name' => isset($d['Self']['DNSName']) ? rtrim($d['Self']['DNSName'], '.') : '',
            'auth_url' => isset($d['AuthURL']) ? $d['AuthURL'] : '',
            'logged_out' => $loggedOut,
            'hard_logged_out' => $hardOut,
        );
    }

    public function indexAction() {
        $this->view->breadcrumb = $this->view->translate("Tailscale Module");
        $cfg = $this->getConfig();
        $this->view->cfg = $cfg;
        $this->view->serverIp = $this->serverTailIp();
        $st = $this->daemonStatus();
        $this->view->serverDns = isset($st['dns_name']) ? $st['dns_name'] : '';
        $this->view->hostname = trim((string)@shell_exec("hostname 2>/dev/null")) ?: gethostname();
        $db = Zend_Registry::get('db');
        $this->view->extensions = $db->fetchAll(
            "SELECT name, secret FROM peers WHERE name NOT LIKE '%-web' AND name NOT IN (SELECT name FROM trunks) ORDER BY name");
    }

    /** JSON: status do Headscale (nós) + dados de provisionamento */
    public function dataAction() {
        $this->_helper->viewRenderer->setNoRender(true);
        $this->_helper->layout->disableLayout();
        header('Content-Type: application/json');
        $cfg = $this->getConfig();
        $st = $this->daemonStatus();
        $resp = array(
            'ok'           => true,
            'mode'         => $cfg['tailscale_mode'],
            'server_url'   => $cfg['tailscale_server_url'],
            'namespace'    => $cfg['tailscale_namespace'],
            'server_name'  => $cfg['tailscale_server_name'],
            'server_ip'    => $this->serverTailIp(),
            'server_dns'   => isset($st['dns_name']) ? $st['dns_name'] : '',
            'enabled_default' => $cfg['tailscale_enabled'] === '1',
            'backend_state' => $st['state'],
            'auth_url'      => $st['auth_url'],
            'logged_out'    => isset($st['logged_out']) ? $st['logged_out'] : false,
            'daemon_mode'   => file_exists('/run/tailscale-matupbx/tailscaled.sock') ? 'embedded' : 'host',
            'node_name'     => $st['name'],
            'headscale_ok' => false,
            'nodes'        => array(),
        );
        if ($cfg['tailscale_mode'] === 'headscale' && $cfg['tailscale_server_url'] !== '') {
            list($raw, $data) = $this->headscaleRequest($cfg, 'GET', '/api/v1/node');
            if (is_array($data) && isset($data['nodes'])) {
                $resp['headscale_ok'] = true;
                foreach ($data['nodes'] as $n) {
                    $resp['nodes'][] = array(
                        'name'    => isset($n['givenName']) ? $n['givenName'] : (isset($n['name']) ? $n['name'] : ''),
                        'ips'     => isset($n['ipAddresses']) ? implode(', ', $n['ipAddresses']) : '',
                        'online'  => !empty($n['online']),
                    );
                }
            }
        }
        try {
            $db = Zend_Registry::get('db');
            $rows = $db->fetchAll("SELECT created, user_name, action, command, output, result_state FROM tailscale_log ORDER BY id DESC LIMIT 20");
            foreach ($rows as &$r) { $r['output'] = substr((string)$r['output'], 0, 500); }
            $resp['log'] = $rows;
        } catch (Exception $e) {
            $resp['log'] = array();
        }
        echo json_encode($resp);
        exit;
    }

    /** POST: salvar configuração do módulo */
    public function saveAction() {
        $this->_helper->viewRenderer->setNoRender(true);
        $this->_helper->layout->disableLayout();
        header('Content-Type: application/json');
        $cfg = array(
            'tailscale_mode'        => in_array($this->_request->getPost('mode'), array('official', 'headscale')) ? $this->_request->getPost('mode') : 'official',
            'tailscale_server_url'  => trim((string)$this->_request->getPost('server_url')),
            'tailscale_api_key'     => trim((string)$this->_request->getPost('api_key')),
            'tailscale_namespace'   => trim((string)$this->_request->getPost('namespace')) ?: 'matupbx',
            'tailscale_server_name' => trim((string)$this->_request->getPost('server_name')),
        );
        $this->setConfig($cfg);
        $this->logAction('save', 'Salvar configuração', 'mode=' . $cfg['tailscale_mode'] . ' url=' . $cfg['tailscale_server_url'] . ' namespace=' . $cfg['tailscale_namespace'] . ' server_name=' . $cfg['tailscale_server_name'], $this->daemonStatus()['state']);
        // Aplica o nome ao nó na hora (sem reiniciar): usa o primeiro
        // rótulo do nome MagicDNS informado como hostname do nó.
        $parts = explode('.', strtolower(trim($cfg['tailscale_server_name'])));
        $label = trim(preg_replace('/[^a-z0-9-]+/', '-', $parts[0]), '-');
        if ($label !== '') {
            $st = $this->daemonStatus();
            if (strtolower((string)$st['name']) !== $label) {
                $out = trim((string)shell_exec('sudo ' . $this->tsBin() . $this->tsSocketArgs() . ' set --hostname=' . escapeshellarg($label) . ' 2>&1'));
                $this->logAction('rename', 'tailscale set --hostname=' . $label, $out, $this->daemonStatus()['state']);
            }
        }
        echo json_encode(array('ok' => true));
        exit;
    }

    /** POST: Start / Stop / Restart do nó (tailscaled do host via socket) */
    public function toggleAction() {
        set_time_limit(120);
        $this->_helper->viewRenderer->setNoRender(true);
        $this->_helper->layout->disableLayout();
        header('Content-Type: application/json');
        $raw = $this->_request->getPost('state');
        $state = in_array($raw, array('up', 'start')) ? 'start' : ($raw === 'restart' ? 'restart' : 'stop');
        // Login pendente (nó removido/expirado no servidor ou aguardando
        // autorização): nenhuma ação executa — retorna aviso + link.
        $before = $this->daemonStatus();
        $pending = !empty($before['hard_logged_out']) || ($before['state'] === 'NeedsLogin' && !empty($before['auth_url']));
        if ($pending) {
            $msg = $this->view->translate("Pending login — sign in using the link below before using Start/Stop/Restart.");
            $this->logAction($state, '(bloqueado)', $msg, $before['state']);
            echo json_encode(array('ok' => false, 'pending_login' => true, 'state' => $state, 'backend_state' => $before['state'], 'logged_out' => !empty($before['logged_out']), 'auth_url' => $before['auth_url'], 'message' => $msg));
            exit;
        }
        $cfg = $this->getConfig();
        $cmds = array(); $outs = array();
        $up = function () use ($cfg, &$cmds, &$outs) {
            $args = array();
            if ($cfg['tailscale_mode'] === 'headscale' && $cfg['tailscale_server_url'] !== '') {
                $args[] = '--login-server=' . escapeshellarg($cfg['tailscale_server_url']);
            }
            // Sem --hostname/flags extras: o up simples reutiliza o
            // enrollment; sem enrollment ele entra em NeedsLogin e o
            // AuthURL volta na resposta para autorizar no navegador.
            $cmds[] = 'tailscale up' . (empty($args) ? '' : ' ' . implode(' ', $args));
            $outs[] = trim((string)shell_exec('timeout 15 sudo ' . $this->tsBin() . $this->tsSocketArgs() . ' up ' . implode(' ', $args) . ' 2>&1'));
        };
        if ($state === 'stop') {
            $cmds[] = 'tailscale down';
            $outs[] = trim((string)shell_exec('sudo ' . $this->tsBin() . $this->tsSocketArgs() . ' down 2>&1'));
        } elseif ($state === 'restart') {
            $cmds[] = 'tailscale down';
            $outs[] = 'DOWN: ' . trim((string)shell_exec('sudo ' . $this->tsBin() . $this->tsSocketArgs() . ' down 2>&1'));
            sleep(1);
            $up();
        } else {
            $up();
        }
        $this->setConfig(array('tailscale_enabled' => $state === 'stop' ? '0' : '1'));
        // A transição do daemon leva alguns segundos: aguarda o estado-alvo
        $target = $state === 'stop' ? 'Stopped' : 'Running';
        $after = $this->daemonStatus();
        for ($i = 0; $i < 10; $i++) {
            if ($after['state'] === $target || $after['state'] === 'NeedsLogin') break;
            sleep(1);
            $after = $this->daemonStatus();
        }
        $this->logAction($state, implode(' && ', $cmds), implode("\n", $outs), $after['state']);
        echo json_encode(array('ok' => true, 'state' => $state, 'backend_state' => $after['state'], 'auth_url' => $after['auth_url'], 'logged_out' => isset($after['logged_out']) ? $after['logged_out'] : false));
        exit;
    }

    /** POST JSON: gerar chave pré-autorizada no Headscale */
    public function preauthAction() {
        $this->_helper->viewRenderer->setNoRender(true);
        $this->_helper->layout->disableLayout();
        header('Content-Type: application/json');
        $cfg = $this->getConfig();
        if ($cfg['tailscale_mode'] !== 'headscale' || $cfg['tailscale_server_url'] === '') {
            echo json_encode(array('ok' => false, 'error' => 'Headscale não configurado (URL vazia).'));
            exit;
        }
        // Garante o namespace (ignora erro se já existir)
        $this->headscaleRequest($cfg, 'POST', '/api/v1/namespace', array('name' => $cfg['tailscale_namespace']));
        list($raw, $data) = $this->headscaleRequest($cfg, 'POST', '/api/v1/preauthkey', array(
            'namespace' => $cfg['tailscale_namespace'],
            'reusable'  => true,
            'ephemeral' => false,
        ));
        if (is_array($data) && !empty($data['key'])) {
            $this->logAction('preauth', 'Gerar chave de acesso (Headscale)', 'chave gerada p/ namespace ' . $cfg['tailscale_namespace'] . ' (valor não registrado)', $this->daemonStatus()['state']);
            echo json_encode(array('ok' => true, 'key' => $data['key']));
        } else {
            $this->logAction('preauth', 'Gerar chave de acesso (Headscale)', 'falha: ' . substr((string)$raw, 0, 300), $this->daemonStatus()['state']);
            echo json_encode(array('ok' => false, 'error' => 'Headscale recusou a criação da chave: ' . substr((string)$raw, 0, 200)));
        }
        exit;
    }
}
