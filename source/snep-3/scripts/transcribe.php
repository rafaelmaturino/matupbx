#!/usr/bin/php -q
<?php
/**
 * Transcrição offline (whisper.cpp) — CLI.
 *
 * Uso:
 *   php scripts/transcribe.php --ensure-table
 *   php scripts/transcribe.php --file=/path/audio.wav --type=voicemail --key='default/5501/msg0001-123' [--duration=42] [--lang=pt]
 *   php scripts/transcribe.php --scan-voicemail [--mailbox=5501]
 *   php scripts/transcribe.php --scan-recordings [--limit=10]
 *
 * --scan-* processa apenas itens ainda sem transcrição. Pensado para cron
 * (ex.: a cada 10 min) ou disparo pelo voicemail-notify (background).
 */
error_reporting(E_ERROR | E_WARNING | E_PARSE);

$libDir = realpath(__DIR__ . '/../lib');
set_include_path($libDir . PATH_SEPARATOR . get_include_path());

require_once 'Snep/Config.php';
Snep_Config::setConfigFile(Snep_Config::getConfigFile());
require_once 'Zend/Loader/Autoloader.php';
Zend_Loader_Autoloader::getInstance()->registerNamespace(array('Snep_', 'PBX_', 'Asterisk_'));
Zend_Registry::set('config', Snep_Config::getConfig());

$opts = array();
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--') === 0) {
        $eq = strpos($arg, '=');
        if ($eq !== false) {
            $opts[substr($arg, 2, $eq - 2)] = substr($arg, $eq + 1);
        } else {
            $opts[substr($arg, 2)] = true;
        }
    }
}

function stt_log($msg) {
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n";
}

Snep_Transcription_Manager::ensureTable();

if (isset($opts['ensure-table'])) {
    stt_log('tabela transcriptions pronta');
    exit(0);
}

if (!Snep_Transcription_Manager::isAvailable()) {
    stt_log('ERRO: whisper.cpp nao disponivel (bin=' . Snep_Transcription_Manager::binPath()
        . ' model=' . Snep_Transcription_Manager::modelPath() . ')');
    exit(1);
}
$lang = isset($opts['lang']) ? $opts['lang'] : 'pt';

if (isset($opts['file'])) {
    $type = isset($opts['type']) ? $opts['type'] : Snep_Transcription_Manager::TYPE_RECORDING;
    $key = isset($opts['key']) ? $opts['key'] : basename($opts['file']);
    $duration = isset($opts['duration']) ? (int) $opts['duration'] : 0;
    $row = Snep_Transcription_Manager::transcribeFile($type, $key, $opts['file'], $duration, $lang);
    if (isset($opts['delete-source'])) { @unlink($opts['file']); }
    stt_log("OK $type $key (" . strlen((string) $row['text']) . " chars)");
    exit(0);
}

function stt_vm_duration($txtPath) {
    if (!is_readable($txtPath)) { return 0; }
    foreach (file($txtPath) as $line) {
        if (strpos($line, 'duration:') === 0) {
            return (int) trim(substr($line, strlen('duration:')));
        }
    }
    return 0;
}

if (isset($opts['scan-voicemail'])) {
    $spool = '/var/spool/asterisk/voicemail';
    $only = isset($opts['mailbox']) ? $opts['mailbox'] : null;
    $done = 0; $skip = 0;
    foreach ((array) glob($spool . '/*') as $ctxDir) {
        if (!is_dir($ctxDir)) { continue; }
        $context = basename($ctxDir);
        foreach ((array) glob($ctxDir . '/*') as $mbDir) {
            if (!is_dir($mbDir)) { continue; }
            $mailbox = basename($mbDir);
            if ($only !== null && $mailbox !== $only) { continue; }
            foreach (array('INBOX', 'Old', 'Work', 'Urgent') as $folder) {
                $dir = $mbDir . '/' . $folder;
                if (!is_dir($dir)) { continue; }
                foreach ((array) glob($dir . '/*.wav') as $wav) {
                    $base = basename($wav, '.wav');
                    $key = Snep_Transcription_Manager::voicemailKey($context, $mailbox, $base, $wav);
                    if (Snep_Transcription_Manager::get(Snep_Transcription_Manager::TYPE_VOICEMAIL, $key)) {
                        $skip++; continue;
                    }
                    try {
                        Snep_Transcription_Manager::transcribeFile(
                            Snep_Transcription_Manager::TYPE_VOICEMAIL, $key, $wav,
                            stt_vm_duration(dirname($wav) . '/' . $base . '.txt'), $lang);
                        stt_log("OK voicemail $key");
                        $done++;
                    } catch (Exception $e) {
                        stt_log("ERRO voicemail $key: " . $e->getMessage());
                    }
                }
            }
        }
    }
    stt_log("scan-voicemail: $done transcritos, $skip ja tinham transcricao");
    exit(0);
}

if (isset($opts['scan-recordings'])) {
    $root = realpath(__DIR__ . '/../arquivos');
    $limit = isset($opts['limit']) ? (int) $opts['limit'] : 0;
    $done = 0; $skip = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'wav') { continue; }
        $rel = Snep_Transcription_Manager::recordingKey(substr($file->getPathname(), strlen($root) + 1));
        if (Snep_Transcription_Manager::get(Snep_Transcription_Manager::TYPE_RECORDING, $rel)) {
            $skip++; continue;
        }
        try {
            Snep_Transcription_Manager::transcribeFile(
                Snep_Transcription_Manager::TYPE_RECORDING, $rel, $file->getPathname(), 0, $lang);
            stt_log("OK recording $rel");
            $done++;
            if ($limit > 0 && $done >= $limit) { break; }
        } catch (Exception $e) {
            stt_log("ERRO recording $rel: " . $e->getMessage());
        }
    }
    stt_log("scan-recordings: $done transcritos, $skip ja tinham transcricao");
    exit(0);
}

fwrite(STDERR, "Uso: --ensure-table | --file= --type= --key= | --scan-voicemail [--mailbox=] | --scan-recordings [--limit=]\n");
exit(2);
