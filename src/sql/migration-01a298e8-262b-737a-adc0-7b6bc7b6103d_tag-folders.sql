-- migration 01a298e8-262b-737a-adc0-7b6bc7b6103d

-- Only nested tags need a row. Removing a parent returns its children to the root.
CREATE TABLE IF NOT EXISTS `tag_folders` (
  `users_id` INT UNSIGNED NOT NULL,
  `tag_id` INT UNSIGNED NOT NULL,
  `parent_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`users_id`, `tag_id`),
  KEY `idx_tag_folders_parent_user` (`parent_id`, `users_id`),
  KEY `idx_tag_folders_tag_id` (`tag_id`),
  CONSTRAINT `fk_tag_folders_users_userid` FOREIGN KEY (`users_id`) REFERENCES `users` (`userid`) ON DELETE CASCADE,
  CONSTRAINT `fk_tag_folders_tags_id` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tag_folders_parent_id` FOREIGN KEY (`parent_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
