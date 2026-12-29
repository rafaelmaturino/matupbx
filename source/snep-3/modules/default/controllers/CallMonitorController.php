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
 * CallMonitorController - dashboard de monitoramento de chamadas.
 *
 * Página com KPIs do dia, gráficos (atendidas x não atendidas por
 * dia/hora, status de hoje) e histórico recente. Os dados vêm do CDR;
 * "em curso agora" via AMI (sessão raw, mesmo padrão do Terminal).
 * Linhas com src vazio (originates de teste) são ignoradas.
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2015 OpenS Tecnologia
 */
class CallMonitorController extends Zend_Controller_Action {

    public function init() {
        $this->view->baseUrl = Zend_Controller_Front::getInstance()->getBaseUrl();
        $this->view->key = Snep_Dashboard_Manager::getKey(
            Zend_Controller_Front::getInstance()->getRequest()->getModuleName(),
            Zend_Controller_Front::getInstance()->getRequest()->getControllerName(),
            Zend_Controller_Front::getInstance()->getRequest()->getActionName());
    }

    public function indexAction() {
        $this->view->breadcrumb = $this->view->translate("Call Monitor");
    }

    /**
     * dataAction - JSON para os gráficos/KPIs/histórico (polling da tela).
     */
    public function dataAction() {
        while (ob_get_level()) { ob_end_clean(); }
        $this->_helper->layout()->disableLayout();
        header('Content-Type: application/json; charset=UTF-8');
        try {
            $out = $this->collectData();
        } catch (Exception $e) {
            $out = array('ok' => false, 'error' => $e->getMessage());
        }
        echo json_encode($out);
        exit;
    }

    private function collectData() {
        $db = Zend_registry::get('db');
        // Originates de teste (Local/AMI) gravam CDR com src vazio: fora das estatísticas.
        $realSrc = "src <> ''";

        // --- KPIs de hoje ---
        $kpi = $db->fetchRow(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN disposition='ANSWERED' THEN 1 ELSE 0 END) AS answered,
                    SUM(CASE WHEN disposition='ANSWERED' THEN billsec ELSE 0 END) AS answered_billsec
             FROM cdr WHERE DATE(calldate) = CURDATE() AND $realSrc");
        $total = isset($kpi['total']) ? (int) $kpi['total'] : 0;
        $answered = isset($kpi['answered']) ? (int) $kpi['answered'] : 0;
        $answeredBillsec = isset($kpi['answered_billsec']) ? (int) $kpi['answered_billsec'] : 0;

        // --- Por dia (últimos 14 dias, dias sem chamada preenchidos com 0) ---
        $dayRows = $db->fetchAll(
            "SELECT DATE(calldate) AS d,
                    SUM(CASE WHEN disposition='ANSWERED' THEN 1 ELSE 0 END) AS answered,
                    SUM(CASE WHEN disposition<>'ANSWERED' THEN 1 ELSE 0 END) AS unanswered
             FROM cdr WHERE calldate >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) AND $realSrc
             GROUP BY d ORDER BY d");
        $byDay = array();
        foreach ($dayRows as $r) {
            $byDay[$r['d']] = array('answered' => (int) $r['answered'], 'unanswered' => (int) $r['unanswered']);
        }
        $perDay = array();
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $vals = isset($byDay[$d]) ? $byDay[$d] : array('answered' => 0, 'unanswered' => 0);
            $perDay[] = array(
                'd' => date('d/m', strtotime($d)),
                'answered' => $vals['answered'],
                'unanswered' => $vals['unanswered'],
            );
        }

        // --- Hoje por hora ---
        $hourRows = $db->fetchAll(
            "SELECT HOUR(calldate) AS h,
                    SUM(CASE WHEN disposition='ANSWERED' THEN 1 ELSE 0 END) AS answered,
                    SUM(CASE WHEN disposition<>'ANSWERED' THEN 1 ELSE 0 END) AS unanswered
             FROM cdr WHERE DATE(calldate) = CURDATE() AND $realSrc
             GROUP BY h ORDER BY h");
        $byHour = array();
        foreach ($hourRows as $r) {
            $byHour[(int) $r['h']] = array('answered' => (int) $r['answered'], 'unanswered' => (int) $r['unanswered']);
        }
        $perHour = array();
        for ($h = 0; $h < 24; $h++) {
            $vals = isset($byHour[$h]) ? $byHour[$h] : array('answered' => 0, 'unanswered' => 0);
            $perHour[] = array(
                'h' => sprintf('%02d:00', $h),
                'answered' => $vals['answered'],
                'unanswered' => $vals['unanswered'],
            );
        }

        // --- Status de hoje (donut) ---
        $labels = array(
            'ANSWERED' => 'Atendidas',
            'NO ANSWER' => 'Não atendidas',
            'BUSY' => 'Ocupadas',
            'FAILED' => 'Falhadas',
            'CANCEL' => 'Canceladas',
        );
        $dispRows = $db->fetchAll(
            "SELECT disposition, COUNT(*) AS n FROM cdr
             WHERE DATE(calldate) = CURDATE() AND $realSrc
             GROUP BY disposition ORDER BY n DESC");
        $todayStatus = array();
        foreach ($dispRows as $r) {
            $lbl = isset($labels[$r['disposition']]) ? $labels[$r['disposition']] : $r['disposition'];
            $todayStatus[] = array('label' => $lbl, 'value' => (int) $r['n']);
        }

        // --- Histórico recente (15) ---
        $histRows = $db->fetchAll(
            "SELECT calldate, src, dst, dstchannel, disposition, duration, billsec, lastapp, userfield
             FROM cdr WHERE $realSrc ORDER BY calldate DESC LIMIT 15");
        $history = array();
        foreach ($histRows as $r) {
            $answeredBy = '';
            if (!empty($r['dstchannel']) && preg_match('/^(?:PJSIP|SIP)\/([^-]+)-/', $r['dstchannel'], $m)) {
                if (strlen($m[1]) >= 3) {
                    $answeredBy = $m[1];
                }
            }
            $statusPt = isset($labels[$r['disposition']]) ? $labels[$r['disposition']] : $r['disposition'];
            $recPath = false;
            if (!empty($r['userfield'])) {
                $recPath = Snep_Manutencao::arquivoExiste($r['calldate'], $r['userfield']);
            }
            // Ignora wav vazio (44 bytes) gerado em forks/originates de teste.
            if ($recPath !== false) {
                $cfg = Zend_Registry::get('config');
                $fsPath = rtrim((string) $cfg->ambiente->path_voz, '/') . substr($recPath, strlen('/snep/arquivos'));
                if (!is_file($fsPath) || filesize($fsPath) < 1024) {
                    $recPath = false;
                }
            }
            $history[] = array(
                'date' => date('d/m H:i:s', strtotime($r['calldate'])),
                'src' => $r['src'],
                'dst' => $r['dst'],
                'answered_by' => $answeredBy,
                'status' => $statusPt,
                'status_raw' => $r['disposition'],
                'duration_fmt' => $this->fmtDuration((int) $r['duration']),
                'billsec_fmt' => $this->fmtDuration((int) $r['billsec']),
                'queue' => ($r['lastapp'] === 'Queue'),
                'has_recording' => ($recPath !== false),
                'recording_url' => ($recPath !== false ? $recPath : null),
            );
        }

        return array(
            'ok' => true,
            'now' => date('H:i:s'),
            'kpis' => array(
                'total' => $total,
                'answered' => $answered,
                'unanswered' => $total - $answered,
                'answered_pct' => $total > 0 ? round($answered * 100 / $total) : 0,
                'avg_talk' => $answered > 0 ? $this->fmtDuration(round($answeredBillsec / $answered)) : '00:00',
                'active_calls' => $this->activeCallsViaAmi(),
            ),
            'per_day' => $perDay,
            'per_hour' => $perHour,
            'today_status' => $todayStatus,
            'history' => $history,
        );
    }

    private function fmtDuration($secs) {
        $secs = max(0, (int) $secs);
        return sprintf('%02d:%02d', floor($secs / 60), $secs % 60);
    }

    /**
     * Nº de chamadas em curso via AMI (sessão raw dedicada, mesmo
     * padrão do Terminal em LogsController). Null se indisponível.
     */
    private function activeCallsViaAmi() {
        try {
            $cfg = Snep_Config::getConfig();
            $host = isset($cfg->ambiente->ip_sock) ? (string) $cfg->ambiente->ip_sock : '127.0.0.1';
            $user = isset($cfg->ambiente->user_sock) ? (string) $cfg->ambiente->user_sock : 'snep';
            $secret = isset($cfg->ambiente->pass_sock) ? (string) $cfg->ambiente->pass_sock : '';
            $sock = @fsockopen($host, 5038, $errno, $errstr, 3);
            if ($sock === false) {
                return null;
            }
            stream_set_timeout($sock, 3);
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
                return null;
            }
            fwrite($sock, "Action: Command\r\nCommand: core show channels\r\n\r\n");
            $parts = array();
            $inOutput = false;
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
            }
            fclose($sock);
            $data = implode('', $parts);
            if (preg_match('/(\d+)\s+active calls/', $data, $m)) {
                return (int) $m[1];
            }
            return null;
        } catch (Exception $e) {
            return null;
        }
    }
}
