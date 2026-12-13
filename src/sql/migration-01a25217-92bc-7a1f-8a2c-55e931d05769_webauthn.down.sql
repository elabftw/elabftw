-- revert migration 01a25217-92bc-7a1f-8a2c-55e931d05769

DELETE FROM config WHERE conf_name = 'enforce_webauthn';
DROP TABLE IF EXISTS `webauthn_user_handles`;
DROP TABLE IF EXISTS `webauthn_credentials`;
