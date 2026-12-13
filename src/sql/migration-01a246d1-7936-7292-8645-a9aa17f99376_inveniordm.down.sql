-- revert migration 01a246d1-7936-7292-8645-a9aa17f99376

DELETE FROM config WHERE conf_name IN ('inveniordm_host', 'inveniordm_name');
CALL DropColumn('users', 'inveniordm_token');
