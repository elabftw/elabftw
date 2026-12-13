-- migration 01a22cfe-5f15-7b65-8988-58b71cd07f8f

-- Explicit acceptance of the terms of service at login (SAML, LDAP and external auth).
-- The hash of the accepted text is stored so a change to the terms asks every user again.
-- Existing users get NULL: they have never accepted anything and are asked at their next login.
DELETE FROM config WHERE conf_name = 'tos_acceptance_required';
INSERT INTO config (conf_name, conf_value) VALUES ('tos_acceptance_required', '0');
ALTER TABLE `users`
  ADD COLUMN `tos_accepted_at` TIMESTAMP NULL DEFAULT NULL,
  ADD COLUMN `tos_accepted_hash` CHAR(64) NULL DEFAULT NULL;
