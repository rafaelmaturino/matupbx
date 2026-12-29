-- Password recovery hardening (Phase 7)
-- code now stores a SHA-256 hash (64 hex chars) and attempts enables rate limiting.
ALTER TABLE `password_recovery` MODIFY `code` VARCHAR(64) NOT NULL;
ALTER TABLE `password_recovery` ADD COLUMN `attempts` INT NOT NULL DEFAULT 0;
