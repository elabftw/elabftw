-- revert migration 01a22cfe-5f15-7b65-8988-58b71cd07f8f

DELETE FROM config WHERE conf_name = 'tos_acceptance_required';
ALTER TABLE `users`
  DROP COLUMN `tos_accepted_at`,
  DROP COLUMN `tos_accepted_hash`;
