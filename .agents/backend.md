# Backend (PHP)

PHP 8.x with `declare(strict_types=1);` everywhere. Composer PSR-4 maps the `Elabftw\` namespace to
`src/`, so `Elabftw\Models\Items` is `src/Models/Items.php`. Dependencies are in `composer.json`; the
main libraries are Symfony HttpFoundation/Console/Mailer, Twig, League Flysystem (storage), mPDF,
onelogin/php-saml, Monolog.

## Directory map (`src/`)

| Folder | What lives there |
|---|---|
| `Models/` | CRUD classes backed by tables. Entities, users, teams, uploads, links, notifications, webhooks… |
| `Models/Users/` | `Users` and its variants (see below) |
| `Models/Links/` | One class per link table (`Experiments2ItemsLinks`, `Items2ItemsLinks`, `Compounds2*`, `Containers2*`…), built by `Factories/LinksFactory` |
| `Models/Notifications/` | One class per notification type, extending `AbstractNotifications`; web and/or email |
| `Controllers/` | HTTP controllers: entity pages, HTML pages, `Apiv2Controller`, `DownloadController`, `MakeController`, `LoginController` |
| `Elabftw/` | Core plumbing: `App`, `Db`, `Config` access, `Permissions`, `EntitySqlBuilder`, `Migrations`, `SchemaVersionChecker`, `Tools`, Twig filters/functions, upload creation, `Env` |
| `Services/` | Stateless helpers and domain services: `Email`, `Filter`, `Check`, `Transform`, `UserCreator`, `WebhookDispatcher`, timestamping utils, `Populate`, `AdvancedSearchQuery/` (search grammar, see its `readme.md`) |
| `Auth/` | Login flow: `Local`, `Ldap`, `Saml`, `External`, `CookieLogin`, MFA, impersonation, TOS, team selection steps |
| `Make/` | Everything that produces a file: PDF, ZIP, ELN, CSV, JSON, QR codes, reports, RFC 3161 timestamps (`Make*Timestamp`), Bloxberg |
| `Import/` | ELN and CSV import (`Handler` dispatches) |
| `Params/` | Value objects for incoming data: `ContentParams` (column + value, with filtering), `EntityParams`, `UserParams`, query params, and `Guard` for required-parameter validation |
| `Enums/` | Backed enums used everywhere: `EntityType`, `Action`, `ApiEndpoint`, `ApiSubModels`, `State`, `BasePermissions`, `AccessType`, `Usergroup`, `Storage`, `Messages`… |
| `Interfaces/` | Contracts: `RestInterface`, `ControllerInterface`, `QueryParamsInterface`, `ContentParamsInterface`, `MailableInterface`, `DataMigrationInterface`… |
| `Exceptions/` | All exceptions extend `AppException` (carries HTTP code + description) |
| `Traits/` | `SetIdTrait`, `SortableTrait`, `EntityTrait`, `TwigTrait`, `QueryParamsTrait`, `TestsUtilsTrait` (tests only) |
| `Factories/` | `LinksFactory`, `NotificationsFactory`, `CompoundsFactory`, `MakeThumbnailFactory` |
| `Storage/` | Flysystem-backed storages: `Local`, `S3`, `Memory`, `Tmp`, `Exports`, `Fixtures`, `Cache/` |
| `Hash/` | File and password hashing |
| `Markdown/` | CommonMark extension for display math |
| `AuditEvent/` | One class per audit-log event, written by `Models/AuditLogs` |
| `Commands/` | `bin/console` commands |
| `templates/` | Twig templates (see [frontend.md](frontend.md)) |
| `sql/` | `structure.sql`, migrations, procedures (see [database.md](database.md)) |
| `ts/`, `scss/`, `js/`, `node/` | Frontend sources and Node build-time helpers |
| `langs/` | gettext catalogs (see [i18n.md](i18n.md)) |
| `tools/` | Dev scripts and config: `phpstan.neon`, `psalm.xml`, `codespellrc`, populate config, perf helpers |

## Entities

"Entity" is the umbrella term for Experiments, Resources and their templates.

```
AbstractRest (implements RestInterface)
└── AbstractEntity
    ├── AbstractConcreteEntity
    │   ├── Experiments        table: experiments              page: experiments.php
    │   └── Items (Resources)  table: items                    page: database.php
    └── AbstractTemplateEntity
        ├── Templates          table: experiments_templates    page: templates.php
        └── ItemsTypes         table: items_types              page: resources-templates.php
```

- `Enums\EntityType` is the switchboard: `toInstance($users, $id)`, `toPage()`, `toCategoryTable()`,
  `toStatusTable()`, `toTemplatePage()`, `toHuman()`. Prefer it to hard-coded `match` blocks.
- Sub-objects of an entity (comments, steps, step groups, tags, uploads, upload groups, links, revisions,
  request actions, reactions, scheduler events) are separate models that take the entity in their
  constructor, e.g. `new Steps($Entity, $stepId)`. They are exposed as API submodels.
- Each entity table has sibling tables named after it: `<table>_changelog`, `<table>_comments`,
  `<table>_steps`, `<table>_step_groups`, `<table>_edit_mode`, `<table>_body_revisions`, `pin_<table>2users`.
- `EntitySqlBuilder` builds the big read query (joins for category, status, owner, team, tags, permissions).
- Categories and status: `ExperimentsCategories`, `ResourcesCategories` (table `items_categories`),
  `ExperimentsStatus`, `ItemsStatus`, all extending `AbstractCategory`/`AbstractStatus` and scoped to a team.
- `state` column: `Enums\State` (Normal, Archived, Deleted, …). Deletion is soft by default.

## Permissions

- Entities carry `canread_base`/`canwrite_base` (and `canbook_base` for Resources), an integer from
  `Enums\BasePermissions` (Full 50, Organization 40, Team 30, User 20, UserOnly 10), plus JSON columns
  `canread`/`canwrite`/`canbook` listing extra teams, team groups and users.
- `Elabftw\Permissions` turns those into an `AccessPermissions` (read, write, book) for a given user.
- In models, call `$this->canOrExplode(AccessType::Read|Write)` before acting. It throws, and sets
  `isReadOnly` for locked or deleted entries. `bypassReadPermission`/`bypassWritePermission` exist for
  access-key views and internal operations: don't use them to silence a permission error.
- User roles: `users.is_sysadmin` (instance-wide) and, per team, `users2teams.is_admin`, `is_owner`,
  `is_archived`, `is_restricted`. `Enums\Usergroup` (Sysadmin 1, Admin 2, User 4) is the API/UI
  representation of the per-team role. Helpers on
  `Users`: `isSysadmin()`, `isAdmin()`, `isAdminOf($userid)`, `isAdminOfTeam($team)`, `isRestricted()`,
  and the `...OrExplode()` variants.

## Users

`Models/Users/Users` is both the "current user" object and the REST model for `/api/v2/users`.

| Class | Meaning |
|---|---|
| `Users` | Base; `userData` array holds the row plus the current `team` |
| `ExistingUser` / `AuthenticatedUser` | A real logged-in user (session or API key) |
| `ValidatedUser` | Exists in the DB (has a userid) but not necessarily a team yet; used during login/registration |
| `AnonymousUser` | Visitor through an access key or anonymous login: read-only |
| `UltraAdmin` | Internal "can do everything" user for CLI commands and system tasks |

`$App->Users` is the requester for HTML pages; `Apiv2Controller` receives it as `$requester`.

## Database access

- `Elabftw\Elabftw\Db::getConnection()` is a PDO singleton; `AbstractRest` exposes it as `$this->Db`.
- Pattern: `$req = $this->Db->prepare($sql); $req->bindParam(...); $this->Db->execute($req);` then
  `$this->Db->fetch($req)` (throws `ResourceNotFoundException` when empty) or `$req->fetchAll()`.
- Always use bound parameters. Column names from user input go through an enum or a whitelist
  (e.g. `ContentParams` targets, `Enums\Orderby`).
- Transactions: `$this->Db->beginTransaction()` / `commit()` / `rollBack()`.
- `Models\Config::getConfig()` is a cached singleton of the `config` table (`configArr`).
- `Elabftw\Elabftw\Env::asString|asInt|asBool('NAME')` reads environment variables; don't use `getenv`.

## Writing a model method

```php
#[Override]
public function patch(Action $action, array $params): array
{
    $this->canOrExplode(AccessType::Write);
    return match ($action) {
        Action::Update => $this->update(new ContentParams('title', Guard::getNonEmptyStringValueOfRequiredParam('title', $params))),
        default => throw new ImproperActionException('Incorrect action for this endpoint.'),
    };
}
```

- `Action` (enum) comes from the request body's `action` key; models decide which ones they accept.
- `AbstractRest` gives "not allowed" defaults for every verb: override only what the model supports.
- Return `readOne()` after a `patch` so the API answers with the new state.
- Throw from `Elabftw\Exceptions` (`ImproperActionException` 400, `ForbiddenException` 403,
  `ResourceNotFoundException` 404, `UnprocessableContentException` 422…). Never a bare `Exception`.

## Audit logs, notifications, webhooks

- Security-relevant events: create a class in `src/AuditEvent/` and call `AuditLogs::create(new MyEvent(...))`.
- User notifications: a class in `src/Models/Notifications/` built with the target user
  (`new CommentCreated($targetUser, ...)`), then `->create()` inserts it into `notifications`; email
  delivery is done later by `notifications:send`.
- Webhooks: entity changes are recorded through the changelog, and `Services/WebhookEmitter::fromChangelog()`
  turns them into queued events (`Enums\WebhookEvent`, table `webhooks_queue`); `webhooks:send`
  (`Services/WebhookDispatcher`) delivers them. Scopes: instance, team, user (`InstanceWebhooks`, `TeamsWebhooks`, `UsersWebhooks`).
