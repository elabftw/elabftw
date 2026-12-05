-- migration 01a246d1-7936-7292-8645-a9aa17f99376

INSERT IGNORE INTO config (conf_name, conf_value) VALUES ('inveniordm_host', ''), ('inveniordm_name', 'InvenioRDM');
ALTER TABLE `users` ADD COLUMN `inveniordm_token` VARCHAR(510) NULL DEFAULT NULL;
