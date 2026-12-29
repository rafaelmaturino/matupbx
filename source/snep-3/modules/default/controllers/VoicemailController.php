<?php
/**
 * VoicemailController — caixa de entrada visual de voicemail (web).
 *
 * Lista as mensagens do spool do Asterisk (INBOX/Old/Work/...), toca o
 * áudio, marca como lida (INBOX -> Old), apaga e transcreve (whisper.cpp
 * offline via Snep_Transcription_Manager).
 *
 * Acesso: usuário cujo nome de login é o próprio ramal só vê a própria
 * caixa; demais usuários (admin/perfil com voicemail_read) escolhem a caixa.
 * As ações de arquivo validam a caixa contra voicemail_users sempre.
 */
class VoicemailController extends Zend_Controller_Action {

    private $spoolBase = '/var/spool/asterisk/voicemail';
    private $folders = array('INBOX', 'Old', 'Work', 'Urgent', 'Family', 'Friends', 'Custom');

    public function init() {
        $this->view->baseUrl = Zend_Controller_Front::getInstance()->getBaseUrl();
        $this->view->key = Snep_Dashboard_Manager::getKey(
            Zend_Controller_Front::getInstance()->getRequest()->getModuleName(),
            Zend_Controller_Front::getInstance()->getRequest()->getControllerName(),
            Zend_Controller_Front::getInstance()->getRequest()->getActionName());
        try {
            Snep_Transcription_Manager::ensureTable();
        } catch (Exception $e) {
            // Página funciona sem transcrições se a tabela ainda não existir.
        }
    }

    public function indexAction() {
        $this->view->breadcrumb = Snep_Breadcrumb::renderPath(array(
            $this->view->translate("Voicemail")));
        $allowed = $this->allowedMailboxes();
        $this->view->mailboxes = $allowed;
        $this->view->vmAvailable = Snep_Transcription_Manager::isAvailable();
        $this->view->flash = (string) $this->_getParam('msg', '');

        $selected = null;
        $requested = trim((string) $this->_getParam('mailbox', ''));
        foreach ($allowed as $mb) {
            if ($requested !== '' && $mb['mailbox'] === $requested) {
                $selected = $mb;
                break;
            }
        }
        if ($selected === null && count($allowed) > 0) {
            $selected = $allowed[0];
        }
        $this->view->selectedMailbox = $selected;
        $this->view->messages = array();
        $this->view->newCount = 0;
        if ($selected !== null) {
            $this->view->messages = $this->scanMessages($selected['context'], $selected['mailbox']);
            foreach ($this->view->messages as $msg) {
                if ($msg['folder'] === 'INBOX') { $this->view->newCount++; }
            }
        }
    }

    /**
     * countAction - JSON {mailbox, new, total} p/ badge do webphone (polling).
     * O SUBSCRIBE message-summary do SIP.js nao e respondido pelo Asterisk
     * sobre WS (timeout 408 no cliente), entao o badge usa polling aqui.
     */
    public function countAction() {
        while (ob_get_level()) { ob_end_clean(); }
        $this->_helper->layout()->disableLayout();
        header('Content-Type: application/json; charset=UTF-8');
        $mailboxName = trim((string) $this->_getParam('mailbox', ''));
        $mailbox = $this->resolveMailbox($mailboxName);
        if ($mailbox === null) {
            echo json_encode(array('ok' => false, 'error' => 'mailbox nao permitido'));
            exit;
        }
        $dir = $this->spoolBase . '/' . $mailbox['context'] . '/' . $mailbox['mailbox'];
        $new = is_dir($dir . '/INBOX') ? count((array) glob($dir . '/INBOX/*.wav')) : 0;
        $total = 0;
        foreach ($this->folders as $folder) {
            if (is_dir($dir . '/' . $folder)) {
                $total += count((array) glob($dir . '/' . $folder . '/*.wav'));
            }
        }
        echo json_encode(array('ok' => true, 'mailbox' => $mailbox['mailbox'], 'new' => $new, 'total' => $total));
        exit;
    }

    public function playAction() {
        $file = $this->resolveMessageFile();
        $this->_helper->layout()->disableLayout();
        while (ob_get_level()) { ob_end_clean(); }
        header('Content-Type: audio/wav');
        header('Content-Disposition: inline; filename="' . basename($file) . '"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }

    public function deleteAction() {
        $this->requirePost();
        list($mailbox, $folder, $msg, $wav) = $this->resolveMessage();
        $key = Snep_Transcription_Manager::voicemailKey($mailbox['context'], $mailbox['mailbox'], $msg, $wav);
        foreach ((array) glob(dirname($wav) . '/' . $msg . '.*') as $f) {
            @unlink($f);
        }
        Snep_Transcription_Manager::remove(Snep_Transcription_Manager::TYPE_VOICEMAIL, $key);
        $this->redirectIndex($mailbox['mailbox'], 'deleted');
    }

    public function markAction() {
        $this->requirePost();
        list($mailbox, $folder, $msg, $wav) = $this->resolveMessage();
        if ($folder !== 'INBOX') {
            $this->redirectIndex($mailbox['mailbox'], '');
        }
        $oldDir = $this->spoolBase . '/' . $mailbox['context'] . '/' . $mailbox['mailbox'] . '/Old';
        if (!is_dir($oldDir)) {
            @mkdir($oldDir, 0775, true);
        }
        $destBase = $msg;
        if (file_exists($oldDir . '/' . $destBase . '.wav')) {
            for ($i = 0; $i < 10000; $i++) {
                $candidate = sprintf('msg%04d', $i);
                if (!file_exists($oldDir . '/' . $candidate . '.wav')) {
                    $destBase = $candidate;
                    break;
                }
            }
        }
        foreach ((array) glob(dirname($wav) . '/' . $msg . '.*') as $f) {
            $ext = substr($f, strlen(dirname($wav) . '/' . $msg));
            @rename($f, $oldDir . '/' . $destBase . $ext);
        }
        $this->redirectIndex($mailbox['mailbox'], 'moved');
    }

    public function transcribeAction() {
        $this->requirePost();
        list($mailbox, $folder, $msg, $wav) = $this->resolveMessage();
        try {
            $meta = $this->parseTxt(dirname($wav) . '/' . $msg . '.txt');
            $key = Snep_Transcription_Manager::voicemailKey($mailbox['context'], $mailbox['mailbox'], $msg, $wav);
            Snep_Transcription_Manager::transcribeFile(
                Snep_Transcription_Manager::TYPE_VOICEMAIL, $key, $wav,
                isset($meta['duration']) ? (int) $meta['duration'] : 0, 'pt');
            $this->redirectIndex($mailbox['mailbox'], 'transcribed');
        } catch (Exception $e) {
            $this->redirectIndex($mailbox['mailbox'], 'transcribe_error');
        }
    }

    private function requirePost() {
        if (!$this->_request->isPost()) {
            $this->_helper->redirector->gotoSimpleAndExit('index', 'voicemail', 'default');
        }
    }

    private function currentUsername() {
        $id = isset($_SESSION['id_user']) ? (int) $_SESSION['id_user'] : 0;
        if ($id <= 0) { return ''; }
        $db = Zend_Registry::get('db');
        $name = $db->fetchOne("SELECT name FROM users WHERE id = ?", array($id));
        return ($name === false || $name === null) ? '' : (string) $name;
    }

    private function allMailboxes() {
        $db = Zend_Registry::get('db');
        $rows = $db->query(
            "SELECT mailbox, context, fullname, email FROM voicemail_users ORDER BY context, mailbox"
        )->fetchAll();
        return $rows ? $rows : array();
    }

    private function allowedMailboxes() {
        $all = $this->allMailboxes();
        $user = $this->currentUsername();
        foreach ($all as $mb) {
            if ($mb['mailbox'] === $user) {
                return array($mb);
            }
        }
        return $all;
    }

    private function resolveMailbox($mailbox) {
        foreach ($this->allowedMailboxes() as $mb) {
            if ($mb['mailbox'] === $mailbox) {
                return $mb;
            }
        }
        return null;
    }

    /**
     * Valida mailbox/folder/msg dos parâmetros e devolve
     * (row da caixa, folder, msg, caminho do wav). Sai com erro se inválido.
     */
    private function resolveMessage() {
        $mailboxName = trim((string) $this->_getParam('mailbox', ''));
        $folder = trim((string) $this->_getParam('folder', ''));
        $msg = trim((string) $this->_getParam('msg', ''));
        $mailbox = $this->resolveMailbox($mailboxName);
        if ($mailbox === null
            || !in_array($folder, $this->folders, true)
            || !preg_match('/^msg\d{1,6}$/', $msg)) {
            $this->_helper->redirector->gotoSimpleAndExit('index', 'voicemail', 'default');
        }
        $wav = $this->spoolBase . '/' . $mailbox['context'] . '/' . $mailbox['mailbox'] . '/' . $folder . '/' . $msg . '.wav';
        if (!is_file($wav)) {
            $this->redirectIndex($mailbox['mailbox'], '');
        }
        return array($mailbox, $folder, $msg, $wav);
    }

    private function resolveMessageFile() {
        $parts = $this->resolveMessage();
        return $parts[3];
    }

    private function redirectIndex($mailbox, $msg) {
        $this->_helper->redirector->gotoSimpleAndExit('index', 'voicemail', 'default',
            array('mailbox' => $mailbox, 'msg' => $msg));
    }

    private function parseTxt($txtPath) {
        $meta = array();
        if (!is_readable($txtPath)) {
            return $meta;
        }
        foreach (file($txtPath) as $line) {
            $line = rtrim($line, "\r\n");
            if ($line === '' || $line[0] === '[' || $line[0] === ';') {
                continue;
            }
            $p = strpos($line, '=');
            if ($p !== false) {
                $meta[trim(substr($line, 0, $p))] = trim(substr($line, $p + 1));
            }
        }
        return $meta;
    }

    private function scanMessages($context, $mailbox) {
        $messages = array();
        $baseDir = $this->spoolBase . '/' . $context . '/' . $mailbox;
        foreach ($this->folders as $folder) {
            $dir = $baseDir . '/' . $folder;
            if (!is_dir($dir)) {
                continue;
            }
            $wavs = (array) glob($dir . '/*.wav');
            usort($wavs, function ($a, $b) { return filemtime($b) - filemtime($a); });
            foreach ($wavs as $wav) {
                $base = basename($wav, '.wav');
                $meta = $this->parseTxt($dir . '/' . $base . '.txt');
                $key = Snep_Transcription_Manager::voicemailKey($context, $mailbox, $base, $wav);
                $transcript = null;
                try {
                    $transcript = Snep_Transcription_Manager::get(Snep_Transcription_Manager::TYPE_VOICEMAIL, $key);
                } catch (Exception $e) {
                    $transcript = null;
                }
                $duration = isset($meta['duration']) ? (int) $meta['duration'] : 0;
                $messages[] = array(
                    'folder' => $folder,
                    'msg' => $base,
                    'callerid' => isset($meta['callerid']) ? $meta['callerid'] : '',
                    'origdate' => isset($meta['origdate']) ? $meta['origdate'] : date('d/m/Y H:i:s', filemtime($wav)),
                    'duration' => $duration,
                    'duration_label' => sprintf('%d:%02d', (int) ($duration / 60), $duration % 60),
                    'size' => filesize($wav),
                    'transcript' => $transcript ? (string) $transcript['text'] : null,
                );
            }
        }
        return $messages;
    }
}
