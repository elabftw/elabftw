---
name: database-migration
description: Change the eLabFTW database schema (add/alter/drop a table, column, index or foreign key, add a config setting, move data). Use whenever a change needs SQL run on existing installs. Never add a numbered schemaNNN.sql file or bump REQUIRED_SCHEMA.
---

# Database migration

Background: [../../database.md](../../database.md). The short rules are also in `AGENTS.md`.

## 1. Create the pair of files

With the dev container:

```bash
docker exec elabftw bin/console dev:genschema add_foo_column
```

This writes two templates in `src/sql/`:

- `migration-<uuidv7>_add-foo-column.sql` (starts with `-- migration <uuid>`)
- `migration-<uuidv7>_add-foo-column.down.sql` (starts with `-- revert migration <uuid>`)

Without the container, create them by hand with the same names and header comments. The id must be
a UUIDv7 that sorts after every existing `migration-*` file (it starts with the current timestamp
in hex; compare with `ls src/sql/migration-* | tail -2`).

Never create `schemaNNN.sql` and never change `SchemaVersionChecker::REQUIRED_SCHEMA`.

## 2. Write the up file

- One concern per migration. Start with a short comment explaining *why*.
- It must succeed under `db:update --force` and on any install at the previous version.
- Prefer statements that are safe to re-run; the helpers in `src/sql/procedures.sql`
  (`DropFK`, `DropIdx`, `DropColumn`, `drop_fk_if_exists`) are available.
- Match `structure.sql` conventions: backticked names, `INT UNSIGNED` ids, `utf8mb4_0900_ai_ci`,
  `idx_<table>_<cols>` index names, `fk_<table>_<othertable>_<col>` foreign key names (check an
  existing one in `structure.sql` and copy its style).

## 3. Write the down file

It undoes the up file and must work after a *partially* applied up (MySQL DDL isn't transactional):
use `CALL DropIdx(...)`, `CALL DropColumn(...)`, `CALL DropFK(...)`, `DROP TABLE IF EXISTS`.

## 4. Update `src/sql/structure.sql`

Fresh installs load `structure.sql` and mark every migration as applied, so it must contain the final
state: same column definition, position, index and FK as the migration produces.

New instance setting? Insert the row in the up migration, delete it in the down migration, and add
the default to `Config::create()` in `src/Models/Config.php`.

## 5. Data that SQL can't move

Implement `Elabftw\Interfaces\DataMigrationInterface` in `src/Services/`, expose the migration's
UUID as a `MIGRATION` constant, and map it in `Elabftw\Elabftw\Migrations::getDataStep()`. It runs before
the up file and after the down file, and must be safe to re-run. Model it on
`src/Services/LegacyRevisionsMigration.php`.

## 6. Code and tests

- Update the models, `EntitySqlBuilder`, API spec (`apidoc/v2/components/schemas/*.yaml`) and Twig
  templates that read or write the changed columns.
- Add or adjust tests in `tests/unit/`.

## 7. Verify (dev container)

```bash
docker exec elabftw composer dump-autoload
docker exec elabftw bin/console db:update
docker exec elabftw bin/console db:status
docker exec elabftw bin/console db:revert <uuid>
docker exec elabftw bin/console db:update
```

`composer dump-autoload` regenerates `BuildInfo::MIGRATIONS` used in production. Don't use
`dev:forceschema` unless the user asks.

Without the container, list those commands for the user to run.
