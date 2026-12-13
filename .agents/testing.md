# Testing

## Suites

| Suite | Location | Runner | Config |
|---|---|---|---|
| PHP unit/integration | `tests/unit/` | PHPUnit | `phpunit.xml.dist` (fails on warnings and notices) |
| End-to-end | `tests/cypress/integration/*.cy.ts` | Cypress | `cypress.config.ts`, `tests/cypress/support/` |
| Go helpers | `containers/elabimg/helpers/*_test.go` | `go test` | – |
| Static analysis / lint | whole repo | psalm, phpstan, php-cs-fixer, twigcs, eslint, stylelint, codespell | `src/tools/psalm.xml`, `src/tools/phpstan.neon`, `.php-cs-fixer.dist.php`, `.twig_cs.php`, `eslint.config.mjs`, `.stylelintrc.json`, `src/tools/codespellrc` |

PHPUnit tests are integration tests in practice: they talk to a real MySQL database that has been
filled by `db:populate` with `src/tools/populate-config.yml.dist` (known users, teams and entities;
e.g. user 1 `toto@yopmail.com` in team 1). Tests rely on that data.

`tests/unit/` mirrors `src/`: `models/`, `services/`, `controllers/`, `classes/` (for `src/Elabftw/`),
`commands/`, `Auth/`, `Make/`, `Import/`, `Params/`, `Enums/`, `Storage/`, `Hash/`, `AuditEvent/`.
A test for `src/Models/Foo.php` is `tests/unit/models/FooTest.php`, namespace `Elabftw\Models`.
Fixtures (ELN archives, timestamp responses, CSV…) are in `tests/_data/`.

## Running

| Goal | Command |
|---|---|
| One PHP test file, quickly, against the dev DB | `docker exec elabftw php vendor/bin/phpunit tests/unit/models/TodolistTest.php` |
| One test method | add `--filter testUpdate` |
| All PHP tests against the dev DB | `docker exec elabftw yarn unit-ci` |
| Isolated run (fresh `elabtmp` + `mysqltmp` containers, populated first) | `./tests/run.sh unit [file…]` on the host |
| Full suite including Cypress | `./tests/run.sh` / `./tests/run.sh cy` on the host |
| Lint + static analysis | `docker exec elabftw yarn pre-commit` |

Notes:

- The dev DB is populated by `containers/elabdev/init.sh`. Tests write to it; to reset it run
  `docker exec elabftw bin/init db:populate -y src/tools/populate-config.yml.dist` (this **wipes** the
  dev database: only do it if the user agrees).
- `tests/run.sh` uses `docker exec -it`, so it needs a TTY and runs on the host, not inside a container.
  Env switches: `SKIP_POPULATE=1`, `SKIP_TWIGCS=1`, `COVERAGE=1` (reports in `tests/_output/`).
- To print from a test: `fwrite(STDERR, print_r($var, true));` (stdout is not shown).
- CI (CircleCI) uses `elabtmp`, populates with `--fast`, then runs PHPUnit with coverage and Cypress
  in Firefox and Chrome.

## Writing PHP tests

- Use `Elabftw\Traits\TestsUtilsTrait` for users and entities (`getRegularUserInTeam()`,
  `getFreshAdminInTeam()`, `getFreshExperiment()`, `getFreshEntityWithGivenUser()`, `getFreshItem()`,
  `getFreshBookableItem()`…) and its data providers (`entityTypes()`, `concreteEntityTypes()`).
  Missing helper → add it to the trait, not to the test class.
- Helpers that write to the database must do it inside a transaction that the test rolls back in `tearDown()`.
- Test the exception, not just the happy path: `$this->expectException(ImproperActionException::class);`.
- Webhook-emitting code: call `WebhookEmitter::reset()` between cases.
- Look at a neighbouring test for the house style before writing a new file.

## Writing Cypress tests

- Select elements with `data-cy` attributes added to Twig templates (see
  `tests/cypress/integration/README.md`), not with classes or ids.
- Custom commands (`cy.login()`, …) are in `tests/cypress/support/commands.ts`.
- Cypress hits `https://elab.localhost:3148` (`cypress.config.ts`).
