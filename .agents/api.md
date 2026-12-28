# REST API v2

The web UI and external clients use the same API. Only v2 is live; `/api/v1` returns 410 and
`Apiv3Controller` answers "Not implemented".

## Request path

```
/api/v2/<endpoint>[/<id>|me|current][/<submodel>[/<subid>]][?query]
        └─ Enums\ApiEndpoint          └─ Enums\ApiSubModels
```

1. nginx rewrites `/api/v2/*` to `web/app/controllers/ApiController.php` with `ELABFTW_API_VERSION=2`.
2. `ApiController.php` authenticates:
   - `Authorization: <key>` header → `Models\ApiKeys::readFromApiKey()` → `AuthenticatedUser`; the key's
     `can_write` decides `$canWrite`; the key id is kept for webhook payloads.
   - Otherwise the PHP session must be authenticated (`is_auth`), which is how the frontend calls it.
   - Public branding assets need no auth.
3. `Controllers/Apiv2Controller` (`AbstractApiController::parseReq()` first):
   - splits the path, resolves `ApiEndpoint`, the id (`me` = current user id, `current` = current team id),
     then the submodel and subid;
   - reads `limit`, `offset`, `search`, `format` query parameters;
   - decodes the JSON body into `$reqBody`; its `action` key becomes an `Enums\Action` (default `Create`
     for POST, `Update` for PATCH);
   - refuses writes from anonymous users and read-only keys; restricts `config` to sysadmins.
4. `getModel()` maps the endpoint to a model; `getSubModel()` maps the submodel given the parent model.
   Every model implements `Interfaces\RestInterface`.
5. Verb dispatch:

| Verb | Calls | Response |
|---|---|---|
| GET with id (or subid) | `readOne()` | JSON object |
| GET without id | `readAll($Model->getQueryParams($query))` | JSON array |
| GET `?format=binary` | `readBinary()` (uploads, exports, branding, reactions) | file |
| GET `?format=pdf|zip|eln|csv|json…` | `MakeController` | file |
| POST | `postAction($action, $reqBody)` → new id | 201, `Location: <SITE_URL>/<getApiPath()><id>` |
| PATCH | `patch($action, $reqBody)` | JSON (usually the updated `readOne()`) |
| DELETE | `destroy($recursive)` | 204 |

`multipart/form-data` is only accepted for POST to `uploads`, `import` and `branding`.

Errors: any `AppException` becomes `{"code", "message", "description"}` with the exception's HTTP code;
other exceptions become a 500 with the same shape.

## Endpoints and submodels

The authoritative lists are the enums `src/Enums/ApiEndpoint.php` and `src/Enums/ApiSubModels.php`,
and the `match` blocks in `Apiv2Controller::getModel()` / `getSubModel()`.

- Entities: `experiments`, `items`, `experiments_templates`, `items_types` (all through
  `EntityType::toInstance()`), with submodels `comments`, `steps`, `step_groups`, `tags`, `uploads`,
  `upload_groups`, `experiments_links`, `items_links`, `compounds_links`, `containers`, `revisions`,
  `request_actions`, `reactions`, `events`.
- `teams/<id>/…`: `experiments_status`, `items_status`, `experiments_categories`, `resources_categories`,
  `procurement_requests`, `tags`, `teamgroups`, `webhooks`, `rors`.
- `users/<id>/…`: `notifications`, `request_actions`, `sig_keys`, `rors`, …
- Others: `apikeys`, `audit_logs`, `batch`, `compounds`, `config`, `event(s)` (scheduler), `exports`,
  `extra_fields_keys`, `favtags`, `ghs_statements`, `idps`, `idps_sources`, `import`, `info`,
  `instance`, `reports`, `storage_units`, `todolist`, `unfinished_steps`, `dspace`, `inveniordm`.

## OpenAPI specification (`apidoc/v2/`)

- `openapi.yaml` is the entry point; each path and component has its own file under `paths/` and
  `components/`. Path files are named after the path: `/teams/{id}/tags/{subid}` →
  `paths/teams-id-tags-subid.yaml`.
- Rules (from `apidoc/v2/README.md`): every new file must be listed in `openapi.yaml`; refer to other
  components by relative file path, not `#/components/...`; no YAML anchors across files.
- `yarn apidocv2:bundle` produces a single file in `apidoc/v2/dist/` (git-ignored) and fails on
  unreferenced files or dangling references. `yarn apidocv2` serves Swagger UI on port 8085.
- Any behaviour change to an endpoint should update its spec file in the same change.

## Frontend client

`src/ts/Apiv2.class.ts` defines the `Api` class; import the shared instance with
`import { ApiC } from './api';`. Methods: `get`, `getJson`, `post`, `post2location` (returns the new id
from `Location`), `patch`, `delete`. It sends the CSRF token from `<meta name="csrf-token">` and shows
the "Saved"/error notification automatically; add `notifOnSaved: 0` / `notifOnError: 0` to the params
(or `'0'` in a `FormData`) to silence it.

## Tests

`tests/unit/controllers/Apiv2ControllerTest.php` exercises routing; model behaviour is tested in
`tests/unit/models/`. Cypress tests in `tests/cypress/integration/` hit the API through the UI.

To add an endpoint, follow [skills/add-api-endpoint](skills/add-api-endpoint/SKILL.md).
