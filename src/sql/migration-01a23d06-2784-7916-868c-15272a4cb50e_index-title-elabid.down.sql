-- revert migration 01a23d06-2784-7916-868c-15272a4cb50e

ALTER TABLE `experiments`
  DROP INDEX `idx_experiments_title_elabid`;

ALTER TABLE `items`
  DROP INDEX `idx_items_title_elabid`;

ALTER TABLE `experiments_templates`
  DROP INDEX `idx_experiments_templates_title_elabid`;

ALTER TABLE `items_types`
  DROP INDEX `idx_items_types_title_elabid`;
