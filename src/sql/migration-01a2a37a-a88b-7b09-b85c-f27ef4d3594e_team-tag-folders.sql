-- migration 01a2a37a-a88b-7b09-b85c-f27ef4d3594e

-- A row opts a team tag into the shared tree. Removing it promotes its children.
CREATE TABLE IF NOT EXISTS `team_tag_folders` (
  `tag_id` INT UNSIGNED NOT NULL,
  `parent_id` INT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (`tag_id`),
  KEY `idx_team_tag_folders_parent_id` (`parent_id`),
  CONSTRAINT `fk_team_tag_folders_tags_id` FOREIGN KEY (`tag_id`) REFERENCES `tags` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_team_tag_folders_parent_id` FOREIGN KEY (`parent_id`) REFERENCES `team_tag_folders` (`tag_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
