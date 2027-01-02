-- migration 01a2d7cb-fe00-7e91-b25f-da3672126345

ALTER TABLE `users` ADD COLUMN `default_team` int UNSIGNED DEFAULT NULL AFTER `entrypoint`;
