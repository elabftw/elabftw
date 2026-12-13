-- migration 01a25217-92bc-7a1f-8a2c-55e931d05769

INSERT IGNORE INTO config (conf_name, conf_value) VALUES ('enforce_webauthn', '0');
CREATE TABLE IF NOT EXISTS `webauthn_credentials` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `users_id` int(10) UNSIGNED NOT NULL,
  -- base64url encoded, so case-sensitive
  `credential_id` VARCHAR(1400) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `public_key` TEXT NOT NULL,
  `sign_count` int(10) UNSIGNED NULL DEFAULT NULL,
  `name` VARCHAR(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_used_at` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_webauthn_credential_id` (`credential_id`),
  KEY `idx_webauthn_credentials_users_id` (`users_id`),
  CONSTRAINT `fk_webauthn_credentials_users_userid`
    FOREIGN KEY (`users_id`) REFERENCES `users` (`userid`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `webauthn_user_handles` (
  `users_id` int(10) UNSIGNED NOT NULL,
  -- random, base64url encoded, so case-sensitive
  `user_handle` VARCHAR(86) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  PRIMARY KEY (`users_id`),
  UNIQUE KEY `unique_webauthn_user_handle` (`user_handle`),
  CONSTRAINT `fk_webauthn_user_handles_users_userid`
    FOREIGN KEY (`users_id`) REFERENCES `users` (`userid`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;
