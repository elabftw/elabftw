# eLabFTW Official Documentation

Source code for doc.elabftw.net, powered by [Docusaurus](https://docusaurus.io/).

## Installation

~~~bash
npm i
~~~

## Local Development

~~~bash
npm run start
~~~

This command starts a local development server and opens up a browser window. Most changes are reflected live without having to restart the server.

## Build

~~~bash
npm run build
~~~

This command generates static content into the `build` directory.

## French translations

English is the default language. Run `npm run start -- --locale fr` to preview
French at `/fr/`. A normal `npm run build` builds both languages.

Keep the same paths and filenames under `docs/` and
`i18n/fr/docusaurus-plugin-content-docs/current/`. When translating a page,
keep relative Markdown links and preserve any referenced heading IDs with
MDX comments such as `## Sauvegardes {/* #backups */}`.

Run `npm run write-translations -- --locale fr` to extract new interface
messages, then translate the new entries in the JSON files under `i18n/fr/`.
This command does not translate Markdown. Create version snapshots with
the matching translations in place so Docusaurus copies them with the docs.
