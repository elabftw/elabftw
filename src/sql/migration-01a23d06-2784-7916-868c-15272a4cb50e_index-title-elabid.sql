-- migration 01a23d06-2784-7916-868c-15272a4cb50e
-- Covering index for the substring search on title and prefix search on elabid (#7360).
-- A LIKE with a leading wildcard can't seek, but scanning this index reads a few MB
-- instead of the whole clustered index, where the body of most entries is stored inline.

ALTER TABLE `experiments`
  ADD INDEX `idx_experiments_title_elabid` (`title`, `elabid`);

ALTER TABLE `items`
  ADD INDEX `idx_items_title_elabid` (`title`, `elabid`);

ALTER TABLE `experiments_templates`
  ADD INDEX `idx_experiments_templates_title_elabid` (`title`, `elabid`);

ALTER TABLE `items_types`
  ADD INDEX `idx_items_types_title_elabid` (`title`, `elabid`);
