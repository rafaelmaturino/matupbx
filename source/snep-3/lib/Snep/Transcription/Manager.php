<?php
/**
 * Snep_Transcription_Manager — transcrição local (offline) de áudios
 * (voicemail e gravações) com whisper.cpp.
 *
 * A engine roda 100% local (sem API externa), coerente com a premissa
 * do MatuPBX de operar offline. Binário/modelo configuráveis por env:
 *   SNEP_WHISPER_BIN   (default: /usr/local/bin/whisper-cli)
 *   SNEP_WHISPER_MODEL (default: /usr/share/whisper/ggml-small.bin)
 */
class Snep_Transcription_Manager {

    const TYPE_VOICEMAIL = 'voicemail';
    const TYPE_RECORDING = 'recording';

    public static function binPath() {
        $bin = getenv('SNEP_WHISPER_BIN');
        return ($bin !== false && $bin !== '') ? $bin : '/usr/local/bin/whisper-cli';
    }

    public static function modelPath() {
        $model = getenv('SNEP_WHISPER_MODEL');
        return ($model !== false && $model !== '') ? $model : '/usr/share/whisper/ggml-small.bin';
    }

    public static function isAvailable() {
        return is_executable(self::binPath()) && is_readable(self::modelPath());
    }

    public static function ensureTable() {
        $db = Snep_Db::getInstance();
        $db->query(
            "CREATE TABLE IF NOT EXISTS transcriptions (
                id INT NOT NULL AUTO_INCREMENT,
                entity_type VARCHAR(20) NOT NULL,
                entity_key VARCHAR(512) NOT NULL,
                text MEDIUMTEXT,
                language VARCHAR(10) NOT NULL DEFAULT 'pt',
                engine VARCHAR(50) NOT NULL DEFAULT 'whisper.cpp',
                model VARCHAR(100) DEFAULT NULL,
                duration_sec INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_transcription_entity (entity_type, entity_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }

    public static function get($type, $key) {
        $db = Snep_Db::getInstance();
        $row = $db->query(
            "SELECT * FROM transcriptions WHERE entity_type = ? AND entity_key = ?",
            array($type, $key)
        )->fetch();
        return ($row === false) ? null : $row;
    }

    /**
     * Chave estavel de mensagem de voicemail: nao inclui a pasta (INBOX/Old),
     * para a transcricao sobreviver a marcacao como lida; inclui o mtime do
     * .wav para nao reutilizar texto se o numero da mensagem for reaproveitado.
     */
    public static function voicemailKey($context, $mailbox, $msgBase, $wavPath) {
        if ($context === null || $context === '') { $context = 'default'; }
        $mtime = is_file($wavPath) ? filemtime($wavPath) : 0;
        return $context . '/' . $mailbox . '/' . $msgBase . '-' . $mtime;
    }

    public static function recordingKey($relativePath) {
        return str_replace('\\', '/', $relativePath);
    }

    public static function remove($type, $key) {
        $db = Snep_Db::getInstance();
        $db->query(
            "DELETE FROM transcriptions WHERE entity_type = ? AND entity_key = ?",
            array($type, $key)
        );
    }

    /**
     * Transcreve um arquivo de áudio e grava/atualiza a linha.
     * @return array row gravada (com 'text')
     * @throws Exception em falha de engine/conversão
     */
    public static function transcribeFile($type, $key, $path, $durationSec = 0, $lang = 'pt') {
        if (!self::isAvailable()) {
            throw new Exception('whisper.cpp nao disponivel (binario/modelo)');
        }
        if (!is_readable($path)) {
            throw new Exception("Arquivo de audio nao legivel: $path");
        }
        self::ensureTable();

        $tmpBase = sys_get_temp_dir() . '/snep-stt-' . md5($type . '|' . $key . '|' . $path);
        $converted = $tmpBase . '.wav';
        $outPrefix = $tmpBase . '.out';
        $txtFile = $outPrefix . '.txt';
        foreach (array($converted, $txtFile) as $f) {
            if (is_file($f)) { @unlink($f); }
        }

        // whisper.cpp exige WAV 16 kHz mono.
        $cmd = null;
        $ffmpeg = trim((string) @shell_exec('command -v ffmpeg 2>/dev/null'));
        $sox = trim((string) @shell_exec('command -v sox 2>/dev/null'));
        if ($ffmpeg !== '') {
            $cmd = $ffmpeg . ' -y -v error -i ' . escapeshellarg($path)
                 . ' -ar 16000 -ac 1 -c:a pcm_s16le ' . escapeshellarg($converted) . ' 2>&1';
        } elseif ($sox !== '') {
            $cmd = $sox . ' ' . escapeshellarg($path) . ' -r 16000 -c 1 ' . escapeshellarg($converted) . ' 2>&1';
        } else {
            throw new Exception('ffmpeg/sox nao encontrado para conversao');
        }
        $out = array(); $code = 0;
        exec($cmd, $out, $code);
        if ($code !== 0 || !is_readable($converted)) {
            throw new Exception('Conversao de audio falhou: ' . implode("\n", $out));
        }

        $threads = trim((string) @shell_exec('nproc 2>/dev/null'));
        $threads = ($threads !== '' && ctype_digit($threads)) ? max(1, min(8, (int) $threads)) : 4;
        $cmd = self::binPath()
             . ' -m ' . escapeshellarg(self::modelPath())
             . ' -f ' . escapeshellarg($converted)
             . ' -l ' . escapeshellarg($lang)
             . ' -t ' . $threads
             . ' -nt -otxt -of ' . escapeshellarg($outPrefix) . ' 2>&1';
        $out = array(); $code = 0;
        exec('timeout 900 ' . $cmd, $out, $code);
        @unlink($converted);
        if ($code !== 0 || !is_readable($txtFile)) {
            throw new Exception('whisper-cli falhou (codigo ' . $code . '): ' . implode("\n", $out));
        }
        $text = trim((string) file_get_contents($txtFile));
        @unlink($txtFile);

        $db = Snep_Db::getInstance();
        $now = date('Y-m-d H:i:s');
        $data = array(
            'entity_type' => $type,
            'entity_key' => $key,
            'text' => $text,
            'language' => $lang,
            'engine' => 'whisper.cpp',
            'model' => basename(self::modelPath()),
            'duration_sec' => (int) $durationSec,
            'updated_at' => $now,
        );
        $existing = self::get($type, $key);
        if ($existing) {
            $db->update('transcriptions', $data, array(
                'entity_type = ?' => $type,
                'entity_key = ?' => $key,
            ));
        } else {
            $data['created_at'] = $now;
            $db->insert('transcriptions', $data);
        }
        return self::get($type, $key);
    }
}
