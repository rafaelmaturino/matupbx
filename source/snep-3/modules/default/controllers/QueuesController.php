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
 * Queues Controller
 *
 * @category  Snep
 * @package   Snep
 * @copyright Copyright (c) 2014 OpenS Tecnologia
 * @author    Opens Tecnologia <desenvolvimento@opens.com.br>
 */
class QueuesController extends Zend_Controller_Action {

    /**
     * Initial settings of the class
     */

    public function init() {
        $this->view->url = $this->getFrontController()->getBaseUrl() . '/' . $this->getRequest()->getControllerName();

        $this->view->lineNumber = Zend_Registry::get('config')->ambiente->linelimit;

        $this->language = Zend_Registry::get('config')->system->language;
        $this->path_sounds = Zend_Registry::get('config')->system->path->asterisk->sounds."/".$this->language ;


        $sections = new Zend_Config_Ini('/etc/asterisk/snep/snep-musiconhold.conf');
        $_section = array_keys($sections->toArray());
        $this->section = array();
        foreach ($_section as $value) {
            $this->section[$value] = $value;
        }
        $this->strategies = array('ringall' => $this->view->translate('For all agents available (ringall)'),
                        'roundrobin' => $this->view->translate('Search for a available agent (roundrobin)'),
                        'leastrecent' => $this->view->translate('For the agent idle for the most time (leastrecent)'),
                        'random' => $this->view->translate('Randomly (random)'),
                        'fewestcalls' => $this->view->translate('For the agent that answerd less calls (fewestcalls)'),
                        'rrmemory' => $this->view->translate('Equally (rrmemory)'),
                        'linear' => $this->view->translate('In order of the member list (linear)'),
                        'wrandom' => $this->view->translate('Weighted random (wrandom)'));

        $this->view->baseUrl = Zend_Controller_Front::getInstance()->getBaseUrl();
        $this->view->key = Snep_Dashboard_Manager::getKey(
            Zend_Controller_Front::getInstance()->getRequest()->getModuleName(),
            Zend_Controller_Front::getInstance()->getRequest()->getControllerName(),
            Zend_Controller_Front::getInstance()->getRequest()->getActionName());
    }

    /**
     * indexAction - List all Queues
     */
    public function indexAction() {

        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Queues")));

        $db = Zend_Registry::get('db');

        $select = "SELECT `queues`.*,COALESCE(COUNT(uniqueid),0) as members FROM `queues` left join `queue_members` on queues.name = queue_members.queue_name group by queues.name";

        $stmt = $db->query($select);
        $queues = $stmt->fetchAll();
        
        $this->view->queues = $queues;

    }

    /**
     *  AddAction - Add Queue
     */
    public function addAction() {

        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Queues"),
                    $this->view->translate("Add Queues")));


        $this->view->sounds = Snep_SoundFiles_Manager::getSounds(true);

        // Music on Hold available
        $musiconhold = "";
        foreach($this->section as $key => $session){
            $musiconhold .= "<option value='".$key . "'>".$session." </option>\n";
        }
        $this->view->musiconhold = $musiconhold;

        // Queue Stratgies available
        $strategy = "";
        foreach($this->strategies as $key => $strateg){
            $strategy .=  "<option value='".$key . "'>".$strateg." </option>\n";

        }
        $this->view->strategy = $strategy;
        $this->view->ringinuseFalse = "checked";

        //Define the action and others and load form
        $this->view->action = "add" ;
        $this->renderScript( $this->getRequest()->getControllerName().'/addedit.phtml' );

        // After POST
        if ($this->_request->getPost()) {

            $dados = array('name' => $_POST['name'],
                'musiconhold' => $_POST['musiconhold'],
                'announce' => $_POST['announce'],
                'context' => $_POST['context'],
                'timeout' => $_POST['timeout'],
                'queue_youarenext' => $_POST['queue_youarenext'],
                'queue_thereare' => $_POST['queue_thereare'],
                'queue_callswaiting' => $_POST['queue_callswaiting'],
                'queue_thankyou' => $_POST['queue_thankyou'],
                'announce_frequency' => $_POST['announce_frequency'],
                'retry' => $_POST['retry'],
                'wrapuptime' => $_POST['wrapuptime'],
                'maxlen' => $_POST['maxlen'],
                'servicelevel' => $_POST['servicelevel'],
                'strategy' => $_POST['strategy'],
                'joinempty' => $_POST['joinempty'],
                'leavewhenempty' => $_POST['leavewhenempty'],
                'reportholdtime' => $_POST['reportholdtime'],
                'memberdelay' => $_POST['memberdelay'],
                'weight' => $_POST['weight'],
                'ringinuse' => $_POST['ringinuse'],
                'periodic_announce' => isset($_POST['periodic_announce']) ? $_POST['periodic_announce'] : '',
                'periodic_announce_frequency' => isset($_POST['periodic_announce_frequency']) ? (int) $_POST['periodic_announce_frequency'] : 0,
                'announce_round_seconds' => isset($_POST['announce_round_seconds']) ? (int) $_POST['announce_round_seconds'] : 0,
                'announce_holdtime' => isset($_POST['announce_holdtime']) ? $_POST['announce_holdtime'] : '',
                'timeoutrestart' => isset($_POST['timeoutrestart']) ? (int) $_POST['timeoutrestart'] : 0,
                'monitor_type' => isset($_POST['monitor_type']) ? $_POST['monitor_type'] : '',
                'monitor_format' => isset($_POST['monitor_format']) && $_POST['monitor_format'] !== '' ? $_POST['monitor_format'] : 'wav',
                'eventmemberstatus' => isset($_POST['eventmemberstatus']) ? (int) $_POST['eventmemberstatus'] : 0,
                'eventwhencalled' => isset($_POST['eventwhencalled']) ? (int) $_POST['eventwhencalled'] : 0,
            );

            $form_isValid = true;

            $newId = Snep_Queues_Manager::getName($_POST['name']);

            if ($newId) {
                $form_isValid = false;
                $message = $this->view->translate("Name already exists.");
                $this->_helper->redirector('sneperror','error',null,array('error_message'=>$message));
            }

            if ($form_isValid) {

                $id = Snep_Queues_Manager::add($dados);

                //audit
                Snep_Audit_Manager::SaveLog("Added", 'queues', $id, $this->view->translate("Queues") . " " . $_POST['name']);
                
                $this->_redirect($this->getRequest()->getControllerName());
            }
        }

    }

    /**
     * editAction - Edit Queues
     */
    public function editAction() {

        $db = Zend_Registry::get('db');
        $id = $this->_request->getParam("id");

        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Queues"),
                    $this->view->translate("Edit")));

        $queue = Snep_Queues_Manager::get($id);

        $this->view->queue = $queue;

        $this->view->sounds = Snep_SoundFiles_Manager::getSounds(true);

        // Music On Hold available x registered
        $musiconhold = "";
        foreach($this->section as $key => $session){
            $musiconhold .= ($key == $queue['musiconhold']) ? "<option value='".$key . "' selected >".$session." </option>\n": "<option value='".$key . "'>".$session." </option>\n";
        }

        $this->view->musiconhold = $musiconhold;

        // Queue strategy available x registered
        $strategy = "";
        foreach($this->strategies as $key => $strateg){
            $strategy .= ($key == $queue['strategy']) ? "<option value='".$key . "' selected >".$strateg." </option>\n": "<option value='".$key . "'>".$strateg." </option>\n";
        }

        $this->view->strategy = $strategy;

        // Others queue definitions
        if($queue['joinempty'] == "no"){
          $this->view->joinempty_no = "checked";
        }elseif($queue['joinempty'] == "yes"){
          $this->view->joinempty_yes = "checked";
        }else{
          $this->view->joinempty_strict = "checked";
        }

        if($queue['leavewhenempty'] == "1"){
            $this->view->leavewhenemptyTrue = "checked";
        }else{
            $this->view->leavewhenemptyFalse = "checked";
        }

        if($queue['ringinuse'] == "1"){
            $this->view->ringinuseTrue = "checked";
        }else{
            $this->view->ringinuseFalse = "checked";
        }

        if($queue['reportholdtime'] == "1"){
            $this->view->reportholdtimeTrue = "checked";
        }else{
            $this->view->reportholdtimeFalse = "checked";
        }

        //Define the action and load form
        $this->view->action = "edit" ;
        $this->view->disabled = "disabled";

        $this->renderScript( $this->getRequest()->getControllerName().'/addedit.phtml' );

        // After POST
        if ($this->_request->getPost()) {

            $dados = array('name' => $queue['name'],
                'musiconhold' => $_POST['musiconhold'],
                'announce' => $_POST['announce'],
                'context' => $_POST['context'],
                'timeout' => $_POST['timeout'],
                'queue_youarenext' => $_POST['queue_youarenext'],
                'queue_thereare' => $_POST['queue_thereare'],
                'queue_callswaiting' => $_POST['queue_callswaiting'],
                'queue_thankyou' => $_POST['queue_thankyou'],
                'announce_frequency' => $_POST['announce_frequency'],
                'retry' => $_POST['retry'],
                'wrapuptime' => $_POST['wrapuptime'],
                'maxlen' => $_POST['maxlen'],
                'servicelevel' => $_POST['servicelevel'],
                'strategy' => $_POST['strategy'],
                'joinempty' => $_POST['joinempty'],
                'leavewhenempty' => $_POST['leavewhenempty'],
                'reportholdtime' => $_POST['reportholdtime'],
                'memberdelay' => $_POST['memberdelay'],
                'weight' => $_POST['weight'],
                'ringinuse' => $_POST['ringinuse'],
                'periodic_announce' => isset($_POST['periodic_announce']) ? $_POST['periodic_announce'] : '',
                'periodic_announce_frequency' => isset($_POST['periodic_announce_frequency']) ? (int) $_POST['periodic_announce_frequency'] : 0,
                'announce_round_seconds' => isset($_POST['announce_round_seconds']) ? (int) $_POST['announce_round_seconds'] : 0,
                'announce_holdtime' => isset($_POST['announce_holdtime']) ? $_POST['announce_holdtime'] : '',
                'timeoutrestart' => isset($_POST['timeoutrestart']) ? (int) $_POST['timeoutrestart'] : 0,
                'monitor_type' => isset($_POST['monitor_type']) ? $_POST['monitor_type'] : '',
                'monitor_format' => isset($_POST['monitor_format']) && $_POST['monitor_format'] !== '' ? $_POST['monitor_format'] : 'wav',
                'eventmemberstatus' => isset($_POST['eventmemberstatus']) ? (int) $_POST['eventmemberstatus'] : 0,
                'eventwhencalled' => isset($_POST['eventwhencalled']) ? (int) $_POST['eventwhencalled'] : 0,
            );


            Snep_Queues_Manager::edit($dados);
            
            //audit
            Snep_Audit_Manager::SaveLog("Updated", 'queues', $dados['id'], $this->view->translate("Queue") . " " . $queue['name']);
            
            $this->_redirect($this->getRequest()->getControllerName());

        }

    }

    /**
     * removeAction - Remove a queue
     */
    public function removeAction() {

         $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Queue"),
                    $this->view->translate("Delete")));

        $id = $this->_request->getParam('id');

        // check if the queues is used in the rule or have members
        $exten_members = Snep_Queues_Manager::getValidationPeers($id);
        $agent_members = Snep_Queues_Manager::getValidationAgent($id);
        $info = Snep_Queues_Manager::get($id);

        if (count($exten_members) > 0 || count($agent_members) > 0) {
            $msg = $this->view->translate("The following members make use of this queue, remove before deleting:") . "<br />\n";

            if (count($exten_members) > 0) {

                foreach ($exten_members as $membros) {
                    $member = explode("/", $membros['membername']);
                    $member = $member[1];
                    $msg .= $this->view->translate("Extension:") . $member . "<br/>\n";
                }
            }

            if (count($agent_members) > 0) {

                foreach ($agent_members as $member_agent) {
                    $msg .= $this->view->translate("Agent:") . $member_agent['agent_id'] . "<br/>\n";
                }
            }
            $error = true;
            $this->view->error_message = $msg;
            $this->renderScript('error/sneperror.phtml');
        }

        $regras = Snep_Queues_Manager::getValidation($id);
        if (count($regras) > 0) {
            $error = true;
            $this->view->error_message = $this->view->translate("Cannot remove. The following routes are using this queues: ") . "<br />";
            foreach ($regras as $regra) {

                $this->view->error_message .= $regra['id'] . " - " . $regra['desc'] . "<br />\n";
            }
            $this->renderScript('error/sneperror.phtml');

        } elseif(!$error) {

            $this->view->id = $id;
            $this->view->name = $info['id'];
            $this->view->remove_title = $this->view->translate('Delete Queue.');
            $this->view->remove_message = $this->view->translate('The queue will be deleted. After that, you have no way get it back.');
            $this->view->remove_form = 'queues';
            $this->renderScript('remove/remove.phtml');

            if ($this->_request->getPost()) {
                
                $queue = Snep_Queues_Manager::get($_POST['id']);
                
                Snep_Queues_Manager::removeUserPermission($_POST['name']);
                Snep_Queues_Manager::removeQueuePeers($_POST['id']);
                Snep_Queues_Manager::remove($_POST['id']);
                Snep_Queues_Manager::removeQueues($_POST['id']);

                 
                

                //audit
                Snep_Audit_Manager::SaveLog("Deleted", 'queues', $id, $this->view->translate("Queues") . " " . $queue['name']);

                $this->_redirect($this->getRequest()->getControllerName());
            }
        }
    }

    /**
     * membersAction - Set member queue
     */
    public function membersAction() {

        $queue = $this->_request->getParam("id");

        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Queues"),
                    $this->view->translate("Members")));

        $members = Snep_Queues_Manager::getMembers($queue);
        $mem = array();
        foreach ($members as $m) {
            $mem[$m['interface']] = $m['interface'];
        }

        $_allMembers = Snep_Queues_Manager::getAllMembers();
        $notMem = array();
        foreach ($_allMembers as $row) {
            $cd = explode(";", $row['canal']);
            foreach ($cd as $canal) {
                if (strlen($canal) > 0) {
                    if (!array_key_exists($canal, $mem)) {
                        $notMem[$canal] = $row['callerid'] . " ($canal)";
                    }
                }
            }
        }

        $this->view->notMembers = $notMem;
        $this->view->members = $mem;
        $this->view->memberRows = $members;

        if ($this->_request->getPost()) {

            // Professional per-member settings: penalty + pause/unpause reason.
            // Runtime state is applied via AMI (realtime reload alone does
            // not rebuild existing members in Asterisk 24).
            if (isset($_POST['member_interface'])) {
                $interface = $_POST['member_interface'];
                $penalty = isset($_POST['member_penalty']) ? (int) $_POST['member_penalty'] : 0;
                $reason = isset($_POST['member_reason']) ? $_POST['member_reason'] : '';
                $paused = isset($_POST['member_action']) && $_POST['member_action'] === 'pause';

                $curPenalty = null;
                foreach (Snep_Queues_Manager::getMembers($queue) as $mm) {
                    if ($mm['interface'] === $interface) {
                        $curPenalty = (int) $mm['penalty'];
                    }
                }
                if ($curPenalty !== null && $curPenalty !== $penalty) {
                    $this->queueAmi(array('Action' => 'QueueRemove', 'Queue' => $queue, 'Interface' => $interface));
                    $this->queueAmi(array('Action' => 'QueueAdd', 'Queue' => $queue, 'Interface' => $interface, 'Penalty' => $penalty));
                }
                $this->queueAmi(array('Action' => 'QueuePause', 'Queue' => $queue, 'Interface' => $interface, 'Paused' => $paused ? 'true' : 'false', 'Reason' => $reason));
                Snep_Queues_Manager::updateMemberSettings($queue, $interface, $penalty, $paused, $paused ? $reason : '');
                $this->_redirect($this->getRequest()->getControllerName() . '/members/id/' . $queue);
            }

            Snep_Queues_Manager::removeAllMembers($queue);

            if (isset($_POST['duallistbox_group'])) {

                foreach ($_POST['duallistbox_group'] as $add) {
                    Snep_Queues_Manager::insertMember($queue, $add);
                }
            }

            $this->_redirect($this->getRequest()->getControllerName() . '/');
        }
    }

    /**
     * Queue report from queue_log (realtime): offered/answered/abandoned,
     * average wait and talk time, service level % and per-agent totals.
     */
    public function reportAction() {

        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
                    $this->view->translate("Queues"),
                    $this->view->translate("Queue Report")));

        $from = $this->_request->getPost('date_from');
        $to = $this->_request->getPost('date_to');
        if (empty($from)) {
            $from = date('Y-m-d') . 'T00:00';
        }
        if (empty($to)) {
            $to = date('Y-m-d', strtotime('+1 day')) . 'T00:00';
        }
        $fromSql = str_replace('T', ' ', $from) . (strlen($from) === 16 ? ':00' : '');
        $toSql = str_replace('T', ' ', $to) . (strlen($to) === 16 ? ':00' : '');

        $db = Zend_Registry::get('db');
        $serviceLevel = array();
        foreach ($db->fetchAll('SELECT name, servicelevel FROM queues') as $q) {
            $serviceLevel[$q['name']] = (int) $q['servicelevel'];
        }

        $rows = $db->fetchAll($db->select()->from('queue_log')
                ->where('time >= ?', $fromSql)
                ->where('time < ?', $toSql)
                ->order('time ASC'));

        $perQueue = array();
        $perAgent = array();
        foreach ($rows as $r) {
            $qn = $r['queuename'];
            if (!isset($perQueue[$qn])) {
                $perQueue[$qn] = array('offered' => 0, 'answered' => 0, 'completed' => 0, 'abandoned' => 0,
                    'wait_sum' => 0.0, 'wait_n' => 0, 'talk_sum' => 0.0, 'talk_n' => 0, 'sl_n' => 0);
            }
            $d1 = (float) $r['data1'];
            switch ($r['event']) {
                case 'ENTERQUEUE':
                    $perQueue[$qn]['offered']++;
                    break;
                case 'CONNECT':
                    $perQueue[$qn]['answered']++;
                    $perQueue[$qn]['wait_sum'] += $d1;
                    $perQueue[$qn]['wait_n']++;
                    if (!empty($serviceLevel[$qn]) && $d1 <= $serviceLevel[$qn]) {
                        $perQueue[$qn]['sl_n']++;
                    }
                    break;
                case 'COMPLETECALLER':
                case 'COMPLETEAGENT':
                    $perQueue[$qn]['completed']++;
                    $perQueue[$qn]['talk_sum'] += $d1;
                    $perQueue[$qn]['talk_n']++;
                    $ag = $r['agent'];
                    if ($ag !== '' && $ag !== 'NONE') {
                        if (!isset($perAgent[$ag])) {
                            $perAgent[$ag] = array('completed' => 0, 'talk_sum' => 0.0, 'talk_n' => 0);
                        }
                        $perAgent[$ag]['completed']++;
                        $perAgent[$ag]['talk_sum'] += $d1;
                        $perAgent[$ag]['talk_n']++;
                    }
                    break;
                case 'ABANDON':
                case 'EXITWITHTIMEOUT':
                case 'EXITEMPTY':
                case 'EXITLEAVETIMEOUT':
                case 'JOINEMPTY':
                    $perQueue[$qn]['abandoned']++;
                    break;
            }
        }

        $fmt = function ($avg) {
            $avg = (int) round($avg);
            return sprintf('%02d:%02d', floor($avg / 60), $avg % 60);
        };
        foreach ($perQueue as $qn => $st) {
            $perQueue[$qn]['avg_wait_fmt'] = $st['wait_n'] ? $fmt($st['wait_sum'] / $st['wait_n']) : '-';
            $perQueue[$qn]['avg_talk_fmt'] = $st['talk_n'] ? $fmt($st['talk_sum'] / $st['talk_n']) : '-';
            $perQueue[$qn]['answer_pct'] = $st['offered'] ? round(100 * $st['answered'] / $st['offered'], 1) : 0;
            $perQueue[$qn]['abandon_pct'] = $st['offered'] ? round(100 * $st['abandoned'] / $st['offered'], 1) : 0;
            $perQueue[$qn]['sl_pct'] = $st['answered'] ? round(100 * $st['sl_n'] / $st['answered'], 1) : 0;
            $perQueue[$qn]['servicelevel'] = isset($serviceLevel[$qn]) ? $serviceLevel[$qn] : 0;
        }
        foreach ($perAgent as $ag => $st) {
            $perAgent[$ag]['avg_talk_fmt'] = $st['talk_n'] ? $fmt($st['talk_sum'] / $st['talk_n']) : '-';
        }

        $this->view->key = Snep_Dashboard_Manager::getKey('default', 'queues', 'report');
        $this->view->perQueue = $perQueue;
        $this->view->perAgent = $perAgent;
        $this->view->from = $from;
        $this->view->to = $to;
    }

    /**
     * Raw AMI action (dedicated socket, Events: off). Returns true on
     * a Success response. Used for QueuePause/QueueAdd/QueueRemove.
     */
    private function queueAmi($params) {

        try {
            $cfg = Snep_Config::getConfig();
            $host = isset($cfg->ambiente->ip_sock) ? (string) $cfg->ambiente->ip_sock : '127.0.0.1';
            $user = isset($cfg->ambiente->user_sock) ? (string) $cfg->ambiente->user_sock : 'snep';
            $secret = isset($cfg->ambiente->pass_sock) ? (string) $cfg->ambiente->pass_sock : '';

            $sock = @fsockopen($host, 5038, $errno, $errstr, 5);
            if ($sock === false) {
                return false;
            }
            stream_set_timeout($sock, 5);
            fgets($sock, 4096);
            fwrite($sock, "Action: Login
Username: $user
Secret: $secret
Events: off

");
            $resp = '';
            while (!feof($sock)) {
                $line = fgets($sock, 4096);
                if ($line === false) {
                    break;
                }
                $resp .= $line;
                if (trim($line) === '') {
                    break;
                }
            }
            if (strpos($resp, 'Success') === false) {
                fclose($sock);
                return false;
            }
            foreach ($params as $k => $v) {
                fwrite($sock, "$k: $v
");
            }
            fwrite($sock, "
");
            $resp = '';
            while (!feof($sock)) {
                $line = fgets($sock, 4096);
                if ($line === false) {
                    break;
                }
                $resp .= $line;
                if (trim($line) === '') {
                    break;
                }
            }
            fclose($sock);
            return strpos($resp, 'Response: Success') !== false;
        } catch (Exception $e) {
            return false;
        }
    }
}
