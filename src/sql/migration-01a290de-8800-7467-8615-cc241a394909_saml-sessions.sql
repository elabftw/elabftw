-- migration 01a290de-8800-7467-8615-cc241a394909

CREATE TABLE IF NOT EXISTS `saml_sessions` (
  `id` CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `binding_hash` BINARY(32) NOT NULL,
  `token_hash` BINARY(32) DEFAULT NULL,
  `revoked` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_seen` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_saml_sessions_binding` (`binding_hash`),
  UNIQUE KEY `idx_saml_sessions_token` (`token_hash`),
  KEY `idx_saml_sessions_seen` (`last_seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;
