---
name: add-api-endpoint
description: Expose a model through the eLabFTW REST API v2, as a new top-level endpoint (/api/v2/foo) or a submodel of an entity, team or user (/api/v2/experiments/{id}/foo). Use when adding API routes, new RestInterface models, or new actions on an existing endpoint.
---

# Add an API v2 endpoint

Background: [../../api.md](../../api.md) (routing) and [../../backend.md](../../backend.md) (models).

## 1. The model

Create `src/Models/Foo.php` (copy the header docblock and `declare(strict_types=1);` from a neighbour):

- `final class Foo extends AbstractRest` (or implement `Interfaces\RestInterface` directly).
- Constructor takes what it needs to scope access: the requester (`Users`), the parent model for a
  submodel (`AbstractEntity $Entity`, `Teams $Teams`…), and `?int $id`. Use `SetIdTrait` for the id.
- Implement `getApiPath()` returning the path with a trailing slash, e.g.
  `sprintf('%s%d/foo/', $this->Entity->getApiPath(), $this->Entity->id)` or `'api/v2/foo/'`.
- Override only the verbs you support: `readOne`, `readAll`, `postAction` (return the new id),
  `patch` (return `readOne()`), `destroy`. The defaults in `AbstractRest` already throw
  "No X action for this endpoint!".
- Check permissions first: `$this->Entity->canOrExplode(AccessType::Write)` for submodels, or
  `$this->requester->isAdminOrExplode()` etc.
- Validate the body with `Params\Guard`, dispatch on `Enums\Action`, throw `ImproperActionException`
  for an unsupported action. If you need a new action name, add a case to `src/Enums/Action.php`.

## 2. The route

- **Top-level**: add a case to `src/Enums/ApiEndpoint.php` (value = URL segment), then an arm in
  `Apiv2Controller::getModel()`.
- **Submodel**: add a case to `src/Enums/ApiSubModels.php`, then an arm in the right block of
  `Apiv2Controller::getSubModel()` (entity, team, user, compound…). The parent's `readOne()` has
  already run there, so read access to the parent is checked.
- If the endpoint must accept `multipart/form-data` or a binary GET (`?format=binary`), extend the
  explicit lists in `applyRestrictions()` / `handleGet()` / `handlePost()`.

## 3. The OpenAPI spec (`apidoc/v2/`)

- Add `paths/foo.yaml` (and `paths/foo-id.yaml` for `/foo/{id}`); file names follow the path with `-`
  separators. Copy the shape of a similar endpoint, e.g. `paths/todolist.yaml`.
- Reference them from `openapi.yaml` under `paths:` as the only key of their block:
  `/foo:` → `$ref: './paths/foo.yaml'`.
- Add response schemas as `components/schemas/foo.yaml` and list them in `openapi.yaml` under `components`.
- Reference components with relative file paths (`'../components/schemas/foo.yaml'`), never `#/components/...`.
- Check: `yarn apidocv2:bundle` (fails on unreferenced files or bad refs).

## 4. Frontend (if the UI uses it)

Call it with `ApiC` from `src/ts/api.ts`; if `src/ts/interfaces.ts` has a matching `Model`/`Action`
enum, add the new value there instead of hard-coding the string.

## 5. Tests

- `tests/unit/models/FooTest.php`: each verb, plus the permission failure
  (`expectException(...)`) using users from `TestsUtilsTrait`.
- If routing logic changed, add a case to `tests/unit/controllers/Apiv2ControllerTest.php`.
- Run: `docker exec elabftw php vendor/bin/phpunit tests/unit/models/FooTest.php`, then
  `docker exec elabftw yarn static`.
