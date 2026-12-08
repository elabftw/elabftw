-- revert migration 01a25502-aad8-7b59-a52d-648b12a5fd23

CALL DropFK('teams', 'fk_teams_ontology_provider');
CALL DropColumn('teams', 'ontology_provider');
DROP TABLE IF EXISTS `ontology_cache`;
DROP TABLE IF EXISTS `ontology_providers`;
