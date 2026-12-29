-- Transcrição offline (whisper.cpp) de voicemail e gravações.
-- Criada/gerida em runtime por Snep_Transcription_Manager::ensureTable();
-- este arquivo e a referencia para instalacoes manuais/backup.
CREATE TABLE IF NOT EXISTS transcriptions (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
