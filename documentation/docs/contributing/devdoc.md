---
sidebar_position: 3
title: Developer documentation
---

# Developer documentation

## Use latest doc

Make sure you are reading the "edge" version of the documentation, that is built from `master` branch. Look in the top right of your screen, select Edge from the version dropdown selector.

Another thing is that this documentation is targeted towards GNU/Linux users. If you are on Windows or MacOS, you will need to adapt some things. We currently do not provide detailed documentation for Windows or MacOS users, as we are avid open source software aficionados, and consider these operating systems as spyware.

## Introduction

Depending on your background, the eLabFTW project might seem daunting at first, because it uses a lot of different technologies: Docker, Yarn, Webpack, Composer, TypeScript, Scss, ...

But fear not, because there is a whole documentation about getting started, and you're already reading it ;)

## Note about repositories

The eLabFTW project has everything you need in [elabftw/elabftw](https://github.com/elabftw/elabftw) repository:

- eLabFTW source code is in `src/`, `var/` and `web/`
- containers are in `containers`
- documentation is in `documentation/`
- api specifications are in `apidoc/`

We previously had separate repositories, but we merged everything into one, which is much better.

The present document is generated from markdown files in [/documentation folder of elabftw](https://github.com/elabftw/elabftw/tree/master/documentation). So if you need to change the documentation, it will be in there.

The Docker image is built from the code in [/containers/elabimg folder](https://github.com/elabftw/elabftw/tree/master/containers/elabimg).

Other interesting repositories are:

- [elabftw/elabapi-python](https://github.com/elabftw/elabapi-python) for the python API library

The rest of this documentation is about elabftw/elabftw.

## Note about branches

The target for Pull Requests is the `master` branch.

Releases get tagged from a `release/X.Y` branch. And patch releases are built from cherry-picking bugfixes commits in `master`.

## Note about images

The `elabftw/elabimg` is the production runtime image. In dev, you'll want to run the `elabftw/elabdev` image.

`containers/elabdev/init.sh` builds `elabimg` from source, which is only necessary when you change `containers/elabimg/`. Otherwise, `containers/elabdev/agent-setup.sh` builds the dev image on top of the published `elabftw/elabimg:edge`, which is much quicker, and starts only the `elabftw` and `mysql` containers. It also works without `mkcert` and behind a proxy, which makes it the script to use for coding agents and CI (from a root shell, run it as a dedicated `elabdev` user, as described in `AGENTS.md`). See `AGENTS.md` and `.agents/infrastructure.md`.

### Code organization

* Real accessible pages are in the web/ directory (experiments.php, database.php, login.php, etc…)
* The rest is in web/app/ or src/ for PHP classes
* src/Models will contain classes with CRUD (Create, Read, Update, Destroy)
* src/Services, src/Elabftw will contain services or utility classes
* A new class will be loaded automagically thanks to the use of PSR-4 with Composer (namespace Elabftw\\Elabftw)
* Check out the scripts in `src/tools` too

## Working with JavaScript

All JavaScript code is written in [TypeScript](https://www.typescriptlang.org/) in `src/ts`. During build, it is converted in JS by `tsc`. It is then bundled by [Webpack](https://webpack.js.org/).

When working on some JS, what you want is to be able to save the file and immediately see the changes. For that, use `yarn watchjs` to build the JS and watch for changes. Now changes will take a very small time to compile and be visible.

You'll also want to configure your favorite text editor to display TypeScript errors when writing the code.

Use vanilla JS and ban the use of jQuery selectors or functions.

## Database migrations

Database changes are managed through SQL migrations in `src/sql/`. The old numbered `schemaNNN.sql` files are kept for upgrading existing installations, but new changes use migration files with UUIDv7 identifiers. Do not increment `SchemaVersionChecker::REQUIRED_SCHEMA` when adding a new migration.

Generate a pair of migration files from the repository root:

~~~bash
bin/console dev:genschema add_step_groups
~~~

The optional name is converted to a filename-friendly suffix. This command creates two files, for example:

* `src/sql/migration-<uuid>_add-step-groups.sql`: SQL to apply the change.
* `src/sql/migration-<uuid>_add-step-groups.down.sql`: SQL to revert the change.

Edit both files so the change can be applied and reverted. Also update `src/sql/structure.sql` to reflect the final structure for fresh installations (and `src/Models/Config.php` if changing configuration defaults). The generated files are templates; `dev:genschema` does not update the database or `structure.sql` itself.

Production builds generate `BuildInfo::MIGRATIONS` through Composer's `pre-autoload-dump` hook, so requests do not scan the SQL directory. Set `DEV_MODE=true` to discover migration files directly during development. Run `composer dump-autoload` to regenerate the production migration list after adding or removing files.

To test the migration on your development database:

~~~bash
bin/console db:update          # apply pending migrations
bin/console db:status          # list applied and pending migrations
bin/console db:check           # check whether an update is needed
bin/console db:revert <uuid>   # revert a specific migration
bin/console db:update          # apply it again
~~~

`db:revert` without an identifier reverts the most recently applied batch. `dev:forceschema <uuid>` marks a migration as applied without running SQL; `dev:forceschema <uuid> --remove` marks it as pending. These development commands modify migration state, not the database structure, so use them with care.

On update, eLabFTW runs any remaining legacy numbered schemas first, followed by pending migrations in identifier order. New migrations must succeed even with `db:update --force`, so partially applied migrations cannot be recorded as completed. Applied migrations are recorded in the `schema_migrations` table, including their batch and application timestamp. On fresh installations, `structure.sql` already includes the current structure, so available migrations are recorded as applied instead of being executed again.

## Miscellaneous

* for database changes, follow the [database migrations](#database-migrations) instructions above
* comment your code wisely, what is important is the why, not the what
* your code must follow [the PSR standards](https://github.com/php-fig/fig-standards/blob/master/accepted/PSR-1-basic-coding-standard.md)
* add a plugin to your editor to show trailing whitespaces in red
* add a plugin to your editor to show PSR-1 errors
* see [editorconfig.org](https://editorconfig.org/) and configure your editor to follow the settings from `.editorconfig`
* remove BOM
* if you want to work on the documentation, look into `/documentation` folder
* if you want to make backups of your dev install, you'll need to edit `elabctl.conf` to point to the correct folders/config files. See [example](https://github.com/elabftw/elabftw/blob/master/containers/elabctl/elabctl.conf)
* in php camelCase; in html, dash separation for CSS stuff, camelCase for JS
* check the commands in the "scripts" part of the `package.json` file, a lot of nice things in there ;)

## Glossary

* Experiments + Resources + Experiments Templates + Resources templates = Entities. So when you see Entity it means it can be an experiment/template or a database item.

Resources are called Items in the code, Resources templates are called ItemsTypes.

## Build

The javascript and css files are stored unminified in the source code. But the app uses the minified versions, so if you make a change to the javascript or css files, you need to rebuild them.

* To minify files:

~~~bash
# install the packages first
yarn install
yarn buildall
~~~

Other commands exist, see `builder.js` (webpack), the `scripts` part of `package.json` (yarn). The main stylesheet (`src/scss/main.scss`) is bundled by webpack together with the JavaScript. `yarn buildcss` only builds the stylesheet used for the PDF export (`src/scss/pdf.scss`).

When working on the code, it is best to have `yarn watchjs` running so changes to the TypeScript and SCSS files are immediately picked up. If you work on `src/scss/pdf.scss`, use `yarn watchpdfcss`.

## Tests

The unit tests run with [PHPUnit](https://phpunit.de/). They need a populated database, so use the yarn scripts below: they start temporary containers and run `vendor/bin/phpunit` inside.

~~~bash
yarn unit # will run the unit tests
yarn test # will run the full test suite
~~~

Code coverage is not collected by default because it makes the run slower. Use `COVERAGE=1` to get a text summary in the terminal, HTML in `tests/_output/coverage` and Clover XML in `tests/_output/coverage.xml`:

~~~bash
COVERAGE=1 yarn unit
~~~

End-to-end testing is done with Cypress.

### Running cypress locally

:::warning
This script only works on X11 display server.
:::

Run this script to start Cypress with all browsers locally, from a Docker image:

~~~bash
./tests/cypress/open_cypress.sh
~~~

## Exceptions handling

Here are some ground rules for exceptions thrown in the code:

* Code should not throw a generic Exception, but one of Elabftw\Exceptions
* ImproperActionException when the request is wrong
* ForbiddenException for authorization issues
* For the rest, the error is logged and a generic error message is shown to user
* Code should throw an Exception as soon as something goes wrong
* Exceptions should not be caught in the code (models), only in the controllers
* Instead of returning bool, functions should throw exception if something goes wrong. This removes the need to check for return value in consuming code (something often forgotten!)

## Making a pull request

1. Before working on a feature, it's a good idea to open an issue first to discuss its implementation
1. Create a branch from **master**
1. Work on a feature
1. Make sure `yarn full` exits with no errors
1. Make a pull request on GitHub to include it in **master**

~~~bash
cd $dev/elabftw
git checkout -b my-feature
# modify the code, commit and push to your fork
# go to github.com and create a pull request
~~~

:::note
All code you submit in a PR **MUST** be reviewed by a human, and changes **MUST** be tested by you. Autonomous AI submissions must be disclosed and are discouraged.
:::


## Adding a lang

* Add lang on poeditor.com
* Create a new folder in `src/langs`: `mkdir -p src/langs/<xx_YY>/LC_MESSAGES`
* Get the .po export from poeditor
* Save it as `messages.po` in that folder
* Open with poeditor and fix issues
* Save the .mo
* Upload .po fixed to poeditor
* Add it to `Enums/Language.php`
* Get the tinymce translation from [this repository](https://github.com/mklkj/tinymce-i18n/tree/master/langs6)
* Rename file to 4 letters code in `src/js/tinymce-langs`
* Edit first line of file to match code
* Import it in `tinymce.ts`
* Run `bin/console dev:i18n4js`
* Import it in `ts/i18n.ts`


## Adding a new term for js i18n

* Add the new term to src/Elabftw/i18n4Js.php in the `getTerms()` function returned array
* Run `bin/console dev:i18n4js`

## Accessing Docker MySQL database with phpmyadmin

You might be used to access your local MySQL dev database with PHPMyadmin. The dev environment already starts a phpmyadmin container (see `containers/elabdev/docker-compose.yml`), so there is nothing to uncomment.

You can reach it on port 8082. Go to [localhost:8082](http://localhost:8082). Login with your mysql user (elabftw by default) and your mysql password found in the `mysql` service of the .yml configuration file. You should see the `elabftw` database now.

## How to test external auth

To easily test external authentication, edit in the container `/run/php/elabpool.conf` (it is generated from a template each time the container starts) and at the end add:

~~~proto
env[auth_user] = ntesla
env[auth_username] = Nicolas
env[auth_lastname] = Tesla
env[auth_email] = "nico@example.com"
env[auth_team] = "Alpha"
~~~

Restart the php process with: `reload php`.

Next, configure the correct keys in the Sysconfig panel and external authentication should be working as expected.

## How to test ldap

Uncomment the ldap and ldap-admin containers definitions in the config file. Then use the ldap-admin (running on port 6443 by default) to login with "cn=admin,dc=example,dc=org" and password "admin". Then click the "dc=example,dc=org" in the left menu and "Create a child entry". Create a "Generic: Posix Group". We don't care about the name but it is necessary to have one before creating our test user.

Click again the "dc=example,dc=org" in the left to be at the root, "Create a child entry" and select "Generic: User Account". In GID Number you can assign the previously created group. Once the user is created, go select it in the left menu and "Add new attribute": Email. And add the email for that user. Now you should be able to login with that user after activating ldap from the sysconfig menu. Default values from the populate script should be good to go without changes.

## Install a pre-commit hook

It is a good idea to use a pre-commit hook to run linters before the commit is actually done. It prevents doing another commit afterwards for "fix phpcs" or "fix linting". Go into `.git/hooks`. And `cp pre-commit.sample pre-commit`. Edit it and before the last line with the "exec", add this:

~~~bash
# eLabFTW linting pre-commit hook
reset="\e[0m"
red="\e[0;31m"
set -e
if ! docker exec elabftw yarn pre-commit
then
    printf "${red}error${reset} Pre-commit script found a problem!.\n"
    exit 1
fi
~~~

Now when you commit it should run this script and prevent the commit if there are errors.

## Debugging mysql queries

Connect as root in the MySQL container:

~~~bash
docker exec -it mysql bash
mysql -uroot -p$MYSQL_ROOT_PASSWORD
mysql> SET GLOBAL general_log = ON;
# check where it is saved
mysql> SHOW VARIABLES WHERE Variable_name IN ('general_log','log_output','general_log_file');
# exit mysql
tail -f /var/lib/mysql/abcd1234.log
~~~

This will log ALL queries.

## Accessibility

Tools useful to work on accessibility:

- WAVE plugin: https://addons.mozilla.org/en-US/firefox/addon/wave-accessibility-tool/
- Accessibility tab of firefox dev tools
- HeadingsMap: https://addons.mozilla.org/en-US/firefox/addon/headingsmap/
- Accessibility section of Chrome's Lighthouse
