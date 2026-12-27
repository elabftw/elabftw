---
name: add-frontend-action
description: Make a button, link or other element in an eLabFTW page do something in the browser (call the API, toggle UI, reload part of the page). Use for new interactive behaviour in Twig templates and src/ts, or when adding page-specific TypeScript.
---

# Add a frontend action

Background: [../../frontend.md](../../frontend.md). Vanilla TypeScript, no jQuery.

## 1. Markup (Twig, `src/templates/`)

```twig
<button type='button' class='btn btn-primary' data-action='duplicate-foo' data-id='{{ foo.id }}' data-cy='duplicate-foo'>
  {{ 'Duplicate'|trans }}
</button>
```

- Name the action in kebab-case; grep `src/ts` for `on('duplicate-foo'` to be sure it's free.
- Pass parameters as `data-*` attributes.
- Add `data-cy` if a Cypress test will click it.
- Give the region that must refresh afterwards a stable `id`.
- Accessibility: real `<button>` for actions, `<a>` for navigation, `aria-label` for icon-only buttons.

## 2. Handler (`src/ts/`)

Register it in the module that owns the page or feature:

```ts
import { on } from './handlers';
import { ApiC } from './api';
import { reloadElements } from './misc';

on('duplicate-foo', async (el: HTMLElement) => {
  await ApiC.post(`foo/${el.dataset.id}`, { action: 'duplicate' });
  await reloadElements(['fooList']);
});
```

- The delegated listener on `#container` (in `common.ts`) calls it with the clicked element; thrown
  errors are shown with `notify.error()`.
- `ApiC` already shows the "Saved" toast and error messages.
- Prefer `reloadElements([...])` (or a `data-reload='fooList'` attribute + `handleReloads`) over
  building HTML in TypeScript, so markup stays in Twig.
- Text shown from TypeScript goes through `i18next.t()` (see the add-translatable-string skill).

## 3. Where the module is loaded

- Shared behaviour already in the main bundle (`common.ts`, `show.ts`, `metadata.ts`…): add the
  handler there.
- Page-specific code: create `src/ts/foo.ts` and load it lazily from `src/ts/page-loader.ts`:

  ```ts
  if (document.getElementById('foo-root')) {
    void import(/* webpackChunkName: 'foo' */ './foo');
  }
  ```

New TypeScript files start with the same docblock header as their neighbours.

## 4. Build and check

```bash
docker exec elabftw yarn buildall:dev
docker exec elabftw yarn jslint
docker exec elabftw yarn twigcs
```

Then try it at https://elab.localhost:3148 (login `toto@yopmail.com` / `totototototo` on a populated
dev DB). Consider a Cypress test in `tests/cypress/integration/`.
