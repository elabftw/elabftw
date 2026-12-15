-- revert migration 01a26add-3ff4-7979-9b46-2480bb9f87db

ALTER TABLE `users` ADD COLUMN `cjk_fonts` tinyint UNSIGNED NOT NULL DEFAULT 0 AFTER `default_write`;
