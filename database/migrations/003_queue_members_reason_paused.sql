-- Asterisk 21+/24 realtime queue_members requires reason_paused column.
ALTER TABLE `queue_members` ADD COLUMN `reason_paused` varchar(128) DEFAULT NULL;
