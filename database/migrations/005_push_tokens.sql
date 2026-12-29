-- Tokens push (FCM) dos apps Android por ramal.
-- Criada/gerida por PushController::ensureTable(); leitura pelo push_watcher.
CREATE TABLE IF NOT EXISTS push_tokens (
    id INT NOT NULL AUTO_INCREMENT,
    extension VARCHAR(16) NOT NULL,
    token VARCHAR(512) NOT NULL,
    platform VARCHAR(20) NOT NULL DEFAULT 'android',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_push_token (extension, token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
