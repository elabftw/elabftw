-- migration 01a25502-aad8-7b59-a52d-648b12a5fd23
-- OLS4-compatible ontology providers, configured by Sysadmin and selected per team
CREATE TABLE IF NOT EXISTS `ontology_providers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `base_url` VARCHAR(1024) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `modified_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- instance-level cache of normalized ontology lookups: an optimization only, it can be emptied at any time
CREATE TABLE IF NOT EXISTS `ontology_cache` (
  `cache_key` CHAR(64) NOT NULL,
  `provider_id` INT UNSIGNED NOT NULL,
  `payload` MEDIUMTEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`cache_key`),
  KEY `idx_ontology_cache_expires_at` (`expires_at`),
  CONSTRAINT `fk_ontology_cache_provider_id` FOREIGN KEY (`provider_id`) REFERENCES `ontology_providers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE `teams`
  ADD COLUMN `ontology_provider` INT UNSIGNED NULL DEFAULT NULL,
  ADD CONSTRAINT `fk_teams_ontology_provider` FOREIGN KEY (`ontology_provider`) REFERENCES `ontology_providers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- the public EMBL-EBI service is available out of the box, a Sysadmin can remove it or add on-premise instances
INSERT INTO `ontology_providers` (`name`, `base_url`)
  SELECT 'EMBL-EBI OLS4', 'https://www.ebi.ac.uk/ols4' FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM `ontology_providers` WHERE `base_url` = 'https://www.ebi.ac.uk/ols4');
