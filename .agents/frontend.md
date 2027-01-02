# Frontend

Server-rendered Twig pages, enhanced by TypeScript bundled with webpack. Rule from `AGENTS.md`:
vanilla TypeScript, no jQuery (some old dependencies still pull jQuery in; don't add new uses).
A few self-contained widgets use Svelte 5 (`src/ts/components/*.svelte`) or React (`*.jsx`: AG Grid
tables, Ketcher chemical editor, spreadsheet editor). Plain TypeScript is the default for new code.

## Build

| What | Source | Output | Command (in the container) |
|---|---|---|---|
| Main bundle + main CSS | `builder.js` entries, `src/scss/main.scss` | `web/assets/main.bundle.js` + lazy chunks | `yarn buildall:dev` (or `yarn watchjs` in the background) |
| Sidebar boot script | `src/ts/sidebar-bootstrap.ts` | `web/assets/sidebar-bootstrap.bundle.js` | same |
| Spreadsheet page | `src/ts/spreadsheet-editor.jsx` | `web/assets/spreadsheet.bundle.js` | same |
| PDF export CSS | `src/scss/pdf.scss` | `web/assets/pdf.min.css` | `yarn buildcss` |
| Node helpers (TeX → SVG for PDFs) | `node-builder.js`, `src/node/` | `web/assets/` | `yarn buildnode` |
| Search grammar parser | `src/node/grammar/` (Peggy) | `src/Services/AdvancedSearchQuery/Grammar/Parser.php` | `yarn buildparser` |

`web/assets/` is build output: never edit or commit it. TypeScript config: `tsconfig.json`; lint:
`eslint.config.mjs` (`yarn jslint`); SCSS lint: `.stylelintrc.json` (`yarn csslint`).

## How code reaches a page

- `src/templates/head.html` loads `main.bundle.js` (deferred) on every page.
- The `main` entry (see `builder.js`) contains `common.ts` (global behaviour), `page-loader.ts`, and a
  few always-needed modules.
- `src/ts/page-loader.ts` dynamically `import()`s page-specific code, chosen by `window.location.pathname`
  or by the presence of an element id (e.g. `#users-table` → `editusers.ts`, `/scheduler.php` →
  `scheduler.ts`). Add new page code there as a lazy chunk instead of growing `common.ts`.
- `src/templates/footer.html` emits `<script type="application/json" id="core">` with
  `isAnon`, `isAuth`, `isAdmin`, `currentTeam`, `currentUserid`; read it with
  `import { core } from './core';`.
- The current entity (type + id from the URL) comes from `import { entity } from './getEntity';`.

## Event handling: `data-action`

Clicks are handled by one delegated listener on `#container` in `common.ts`. An element opts in with
`data-action="<name>"`; modules register handlers through `src/ts/handlers.ts`:

```ts
import { on } from './handlers';
import { ApiC } from './api';
import { entity } from './getEntity';
import { Action, Model } from './interfaces';
import { reloadElements } from './misc';

// simplified from uploads.ts; template: <button data-action='archive-upload' data-id='{{ upload.id }}'>
on('archive-upload', async (el: HTMLElement) => {
  await ApiC.patch(`${entity.type}/${entity.id}/${Model.Upload}/${el.dataset.id}`, { action: Action.Archive });
  await reloadElements(['uploadsDiv']);
});
```

- Several handlers may share an action name; errors are caught and shown with `notify.error()`.
- Other data attributes carry parameters (`data-target`, `data-id`, `data-reload`…), read via `el.dataset`.
- Before adding an action, grep `src/ts` for `on('<name>'` to avoid a collision.

## Updating the page after a change

There is no client-side state store for most pages. After an API call, re-render the affected parts:

- `reloadElements(['id1', 'id2'])` (`misc.ts`) refetches the current page and swaps the `innerHTML` of
  those ids, then re-initialises tom-select, permission pickers and table sorting inside them.
- `handleReloads(el.dataset.reload)` does the same from a comma-separated `data-reload` attribute
  (`page` reloads the whole page).
- So anything that must refresh needs a stable `id` in the Twig template.

## Useful modules in `src/ts/`

| File | Purpose |
|---|---|
| `Apiv2.class.ts`, `api.ts` | `Api` client and its shared `ApiC` instance (see [api.md](api.md)) |
| `misc.ts` | Grab-bag of helpers: `reloadElements`, `handleReloads`, `getEntity`, permission pickers, … |
| `notify.ts` | Toast notifications (`notify.success()`, `notify.error()`) |
| `i18n.ts` | `i18next` instance: `i18next.t('key')` (see [i18n.md](i18n.md)) |
| `interfaces.ts`, `metadataInterfaces.ts` | Shared types and enums (`EntityType`, `Model`, `Action`…) |
| `Editor.class.ts`, `tinymce.ts` | Rich text (TinyMCE) and Markdown editors |
| `metadata.ts`, `Metadata.class.ts`, `JsonEditor*.ts` | Extra fields (JSON metadata) |
| `edit.ts`, `view.ts`, `show.ts` | Entity edit / view / list modes |
| `Step.class.ts`, `steps-links.ts` | Steps and links on entities |
| `uploader.ts`, `uploads.ts` | File uploads (Dropzone) |
| `chem-*.ts`, `ketcher*.jsx` | Chemistry (Ketcher, compounds, reactions) |
| `components/*.svelte` | Svelte widgets mounted with `mount()` |
| `langs/*.ts` | Generated i18next catalogs: do not edit |

## Twig templates (`src/templates/`)

- Rendered by `App::render()`. Pages extend `base.html` and fill `{% block body %}`; `base.html`
  includes `head.html` (assets, sidebar, navbar) and `footer.html`.
- Templates get `App` (request, session, config, current user, team) plus the controller's variables.
- Custom filters/functions: `src/Elabftw/TwigFilters.php`, `src/Elabftw/TwigFunctions.php`, registered in
  `src/Traits/TwigTrait.php`. Translations: `{{ 'Text'|trans }}` or `{% trans %}…{% endtrans %}`.
- Partials are plain files included with `{% include 'name.html' %}`; macros are in `*.macro.html` and
  `sidebar-macros.html`. Modals are separate `*-modal.html` files.
- Style is checked by twigcs (`yarn twigcs`, config `.twig_cs.php`).
- Twig is cached in production; in dev mode it is recompiled. `bin/console cache:twig` warms it.

## Styles (`src/scss/`)

- `main.scss` imports the `_*.scss` partials and is bundled by webpack (so `buildall:dev`, not `buildcss`).
- `pdf.scss` is only for PDF exports (mPDF supports a limited CSS subset).
- Bootstrap 5 utility classes are used in templates (`ms-*`/`me-*`, `form-select` on selects, `data-bs-*` attributes); CSS class names are dash-separated.
- A custom button variant must define the `--bs-btn-hover-*` and `--bs-btn-active-*` properties, see `_buttons.scss`.
- Theme variants (light/dark) use CSS variables from `_variables.scss` and `theme.ts`.
