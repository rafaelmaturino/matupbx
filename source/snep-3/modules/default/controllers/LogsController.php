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

/**
 * Logs Controller
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2014 OpenS Tecnologia
 * @author    Opens Tecnologia <desenvolvimento@opens.com.br>
 */
class LogsController extends Zend_Controller_Action {

    /**
     * Initial settings of the class
     */
    public function init() {
        $this->view->baseUrl = Zend_Controller_Front::getInstance()->getBaseUrl();
        $this->view->key = Snep_Dashboard_Manager::getKey(
            Zend_Controller_Front::getInstance()->getRequest()->getModuleName(),
            Zend_Controller_Front::getInstance()->getRequest()->getControllerName(),
            Zend_Controller_Front::getInstance()->getRequest()->getActionName());
    }
    
    /**
     * indexAction - filter logs of system
     */
    public function indexAction() {

        // Logs screen is now the Asterisk terminal only (CLI via AMI).
        $this->view->breadcrumb = $this->view->translate("Terminal Asterisk");
        $this->view->mode = 'terminal';
        $this->_helper->viewRenderer('view');

    }

    /**
     * viewAction - List log system
     */
    public function viewAction() {

         $formData = $this->_request->getParams();
        
        $this->view->breadcrumb = $this->view->translate("System Logs ");
        $this->view->exibition_mode = $this->view->translate("Exibition mode:");
        $this->view->normal = $this->view->translate("Normal");
        $this->view->terminal = $this->view->translate("Terminal");
        $this->view->contrast = $this->view->translate("Contrast");

        // Normal search mode
        if ($formData['real_time'] === 'no') {

            $init_day = explode(" ", $formData['init_day']);
            $final_day = explode(" ", $formData['end_day']);

            $formated_init_day = new Zend_Date($init_day[0]);
            $formated_init_day = ucfirst($formated_init_day->toString('YYYY-MM-dd'));
            $formated_init_time = $init_day[1];

            $formated_final_day = new Zend_Date($final_day[0]);
            $formated_final_day = ucfirst($formated_final_day->toString('YYYY-MM-dd'));
            $formated_final_time = $final_day[1];

            $log = $this->initLogFile();

            if ($log != 'error') {

                $result = $log->grepLog($formated_init_day, $formated_final_day, $formated_init_time, $formated_final_time, $formData['verbose'], $formData['others']);

                if ($result != 'error') {
                    
                        $this->view->period = $this->view->translate("Period: "). $formData['init_day'] . " " . $this->view->translate("to") . " " . $formData['end_day']; 
                        $this->view->file = $result;
                        $this->view->mode = 'normal';
                        $this->_helper->viewRenderer('view');
                    
                } else {

                    $this->view->error_message = $this->view->translate("No entries found!");
                    $this->renderScript('error/sneperror.phtml');
                }

            } else {

                $this->view->error_message = $this->view->translate("The log file cannot be open!");
                $this->renderScript('error/sneperror.phtml');
            }
        
        } else {    // Tail log mode

            $this->view->mode = 'tail';
            $this->_helper->viewRenderer('view');
        }
    }

/**
     * tailAction - Stream /var/log/asterisk/full with HTTP Range (used by
     * the real-time log / terminal mode in logs/view.phtml). Authenticated
     * via the normal session (AuthPlugin) — same access as the Logs screen.
     */
    public function tailAction() {
        while (ob_get_level()) { ob_end_clean(); }
        $file = '/var/log/asterisk/full';
        $this->_helper->layout()->disableLayout();
        $this->getResponse()->clearHeaders();
        $this->getResponse()->clearBody();
        if (!is_file($file) || !is_readable($file)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo "Arquivo de log não encontrado.";
            exit;
        }
        $size = filesize($file);
        $range = isset($_SERVER['HTTP_RANGE']) ? $_SERVER['HTTP_RANGE'] : '';
        $start = 0;
        $end = $size - 1;
        $isRange = false;
        if ($range && preg_match('/bytes=(\d*)-(\d*)/', $range, $m)) {
            $isRange = true;
            if ($m[1] === '' && $m[2] !== '') {
                $start = max(0, $size - (int) $m[2]);
            } elseif ($m[1] !== '') {
                $start = (int) $m[1];
                if ($m[2] !== '') {
                    $end = min($size - 1, (int) $m[2]);
                }
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header('Content-Range: bytes */' . $size);
                exit;
            }
        }
        $length = $end - $start + 1;
        http_response_code($isRange ? 206 : 200);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Length: ' . $length);
        header('Accept-Ranges: bytes');
        if ($isRange) {
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        $fh = fopen($file, 'rb');
        if ($fh) {
            if ($start > 0) { fseek($fh, $start); }
            $remaining = $length;
            while ($remaining > 0 && !feof($fh)) {
                $chunk = fread($fh, min(8192, $remaining));
                if ($chunk === false || $chunk === '') { break; }
                echo $chunk;
                $remaining -= strlen($chunk);
            }
            fclose($fh);
        }
        exit;
    }

    /**
     * terminalAction - Asterisk CLI via AMI Command (allowlisted commands).
     * Requires an authenticated session (same as Logs screen).
     */
    public function terminalAction() {
        while (ob_get_level()) { ob_end_clean(); }
        $this->_helper->layout()->disableLayout();
        header('Content-Type: application/json; charset=UTF-8');
        $out = array('ok' => false, 'error' => 'Use POST');
        if ($this->getRequest()->isPost()) {
            $cmd = trim((string) $this->_request->getPost('cmd'));
            $allow = array(
                'core show version', 'core show uptime', 'core show channels',
                'core show applications', 'core show functions',
                'pjsip show endpoints', 'pjsip show contacts', 'pjsip show aors',
                'pjsip show registrations outbound', 'pjsip show transports',
                'sip show peers', 'iax2 show peers', 'queue show', 'voicemail show users',
                'channel show all', 'module show', 'odbc show', 'manager show connected',
                'dialplan show default', 'database show', 'logger show channels',
                'reload', 'pjsip reload', 'dialplan reload', 'module reload', 'core reload',
            );
            $ok = false;
            foreach ($allow as $prefix) {
                if ($cmd === $prefix || strpos($cmd, $prefix . ' ') === 0) {
                    $ok = true;
                    break;
                }
            }
            if ($cmd === '' || !$ok) {
                $out = array('ok' => false, 'error' => 'Comando não permitido. Use um comando da lista (ex.: pjsip show endpoints, core show version, reload).');
            } else {
                try {
                    // Raw AMI session for the terminal: the legacy
                    // PBX_Asterisk_AMI parser mishandles Asterisk 24
                    // "Output:" packets after the first command (banner/event
                    // interleave). A dedicated socket reads until the blank
                    // line terminating the Command response.
                    $cfg = Snep_Config::getConfig();
                    $host = isset($cfg->ambiente->ip_sock) ? (string) $cfg->ambiente->ip_sock : '127.0.0.1';
                    $user = isset($cfg->ambiente->user_sock) ? (string) $cfg->ambiente->user_sock : 'snep';
                    $secret = isset($cfg->ambiente->pass_sock) ? (string) $cfg->ambiente->pass_sock : '';
                    $sock = @fsockopen($host, 5038, $errno, $errstr, 5);
                    if ($sock === false) {
                        throw new Exception('AMI indisponível: ' . $errstr);
                    }
                    stream_set_timeout($sock, 5);
                    $banner = fgets($sock, 4096);
                    fwrite($sock, "Action: Login\r\nUsername: $user\r\nSecret: $secret\r\nEvents: off\r\n\r\n");
                    $loginResp = '';
                    while (!feof($sock)) {
                        $line = fgets($sock, 4096);
                        if ($line === false) { break; }
                        $loginResp .= $line;
                        if (trim($line) === '') { break; }
                    }
                    if (strpos($loginResp, 'Success') === false) {
                        fclose($sock);
                        throw new Exception('Falha no login AMI');
                    }
                    fwrite($sock, "Action: Command\r\nCommand: $cmd\r\n\r\n");
                    $raw = '';
                    $inOutput = false;
                    $parts = array();
                    while (!feof($sock)) {
                        $line = fgets($sock, 4096);
                        if ($line === false) { break; }
                        if (substr($line, 0, 7) === 'Output:') {
                            $parts[] = substr($line, 8);
                            $inOutput = true;
                            continue;
                        }
                        if ($inOutput) {
                            if (trim($line) === '') { break; }
                            $parts[] = $line;
                        }
                        if (strpos($line, 'Response:') === 0 && $inOutput) { break; }
                    }
                    fclose($sock);
                    $data = implode('', $parts);
                    $data = preg_replace('/^Command output follows\s*\n?/', '', $data);
                    $out = array('ok' => true, 'output' => $data);
                } catch (Exception $e) {
                    $out = array('ok' => false, 'error' => 'AMI: ' . $e->getMessage());
                }
            }
        }
        echo json_encode($out);
        exit;
    }

    /**
     * sngrepAction - Start/stop/status of the sngrep SIP capture (web).
     * POST cmd=start|stop|status, optional dev (lo|any|enp3s0) and filter.
     */
    public function sngrepAction() {
        while (ob_get_level()) { ob_end_clean(); }
        $this->_helper->layout()->disableLayout();
        header('Content-Type: application/json; charset=UTF-8');
        $out = array('ok' => false, 'error' => 'Use POST');
        if ($this->getRequest()->isPost()) {
            $act = trim((string) $this->_request->getPost('cmd'));
            $dev = trim((string) $this->_request->getPost('dev'));
            if (!in_array($dev, array('lo', 'any', 'enp3s0'), true)) { $dev = 'lo'; }
            $stateDir = '/tmp/matusngrep';
            $pidFile = $stateDir . '/sngrep.pid';
            $logFile = $stateDir . '/sngrep.log';
            $pcapFile = $stateDir . '/capture.pcap';
            if (!is_dir($stateDir)) { @mkdir($stateDir, 0777, true); }
            $running = false;
            $pid = 0;
            if (is_file($pidFile)) {
                $pid = (int) trim((string) file_get_contents($pidFile));
                if ($pid > 0 && file_exists('/proc/' . $pid)) { $running = true; }
            }
            if ($act === 'start') {
                if ($running && $pid > 0) {
                    shell_exec('kill ' . $pid . ' 2>/dev/null');
                    $running = false;
                    sleep(1);
                }
                // Fresh capture each start
                @unlink($pcapFile);
                if (!$running) {
                    // No BPF positional filter: sngrep's first positional is a
                    // SIP match expression, which filtered out every dialog.
                    // Capture all SIP on the device; filtering is done in UI.
                    // sngrep is a curses TUI: without a pty it exits/stays at
                    // Dialogs: 0 and floods the log with redraws. Run it under
                    // `script` (pty) with output discarded; only the pcap
                    // written via -O matters (read back by tcpdump in status).
                    $cmdline = 'TERM=xterm-256color nohup script -qec ' 
                        . escapeshellarg('sngrep -N -q -d ' . $dev . ' -O ' . $pcapFile)
                        . ' /dev/null > /dev/null 2>&1 < /dev/null & echo $!';
                    $pid = (int) trim(shell_exec($cmdline));
                    if ($pid > 0) {
                        file_put_contents($pidFile, $pid);
                        $running = true;
                    }
                }
                $out = array('ok' => $running, 'running' => $running, 'dev' => $dev, 'pcap' => $pcapFile);
            } elseif ($act === 'stop') {
                if ($running && $pid > 0) {
                    shell_exec('kill ' . $pid . ' 2>/dev/null');
                    $running = false;
                }
                @unlink($pidFile);
                $out = array('ok' => true, 'running' => false);
            } elseif ($act === 'dump') {
                $size = is_file($pcapFile) ? filesize($pcapFile) : 0;
                $lines = array();
                $filter = trim((string) $this->_request->getPost('filter'));
                if ($size > 24) {
                    $out = @shell_exec('tcpdump -nn -r ' . escapeshellarg($pcapFile) . ' 2>/dev/null');
                    if (is_string($out) && $out !== '') {
                        $all = explode("\n", trim($out));
                        if ($filter !== '') {
                            $all = array_values(array_filter($all, function ($ln) use ($filter) {
                                return strpos($ln, $filter) !== false;
                            }));
                        }
                        $lines = array_slice($all, -60);
                    }
                }
                $out = array('ok' => true, 'running' => $running, 'lines' => $lines, 'packets' => count($lines), 'filter' => $filter);
            } elseif ($act === 'status') {
                // dialogs/messages captured so far (file size as proxy + tail count)
                $size = is_file($pcapFile) ? filesize($pcapFile) : 0;
                $packets = 0;
                if ($size > 24) {
                    $cnt = @shell_exec('tcpdump -nn -r ' . escapeshellarg($pcapFile) . ' 2>/dev/null | wc -l');
                    $packets = $cnt !== null ? (int) trim($cnt) : 0;
                }
                $out = array('ok' => true, 'running' => $running, 'dev' => $dev, 'pcap_bytes' => $size, 'packets' => $packets);
            } else {
                $out = array('ok' => false, 'error' => 'Ação inválida (use start, stop ou status).');
            }
        }
        echo json_encode($out);
        exit;
    }

    /**
     * viewAction - List log system
     */
    public function getlogfileAction() {
        }

}
