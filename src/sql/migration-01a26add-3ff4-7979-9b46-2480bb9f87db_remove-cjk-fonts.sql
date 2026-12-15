-- migration 01a26add-3ff4-7979-9b46-2480bb9f87db

-- the CJK font is now picked from the language of the user
CALL DropColumn('users', 'cjk_fonts');
