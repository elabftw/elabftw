-- revert migration 01a2d7cb-fe00-7e91-b25f-da3672126345

CALL DropColumn('users', 'default_team');
