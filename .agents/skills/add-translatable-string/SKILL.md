---
name: add-translatable-string
description: Add or change user-facing text in eLabFTW so it can be translated, in PHP, Twig templates or TypeScript. Use whenever a change shows new words to users (labels, messages, errors, notifications, emails).
---

# Add a translatable string

Background: [../../i18n.md](../../i18n.md). Write the English source text only; never edit `.po`,
`.mo` or `src/ts/langs/*.ts` by hand.

## Before writing a new string

Search for an existing one with the same meaning and reuse it:

```bash
grep -n 'msgid "Save"' src/langs/fr_FR/LC_MESSAGES/messages.po
grep -n "=> _('Save" src/Elabftw/i18n4Js.php
```

Use "Resource" / "Resource template" in user-facing text (code says `Items` / `ItemsTypes`).

## PHP

```php
use function _;
use function sprintf;

throw new ImproperActionException(sprintf(_('The file %s is too big.'), $name));
```

Plural: `ngettext('%d entry', '%d entries', $n)`. One sentence per string, placeholders instead of
concatenation.

## Twig

```twig
{{ 'Save changes'|trans }}
{% trans %}Your session will expire soon.{% endtrans %}
```

Put `%s` placeholders in the string and fill them after translating: `{{ 'Requested by %s'|trans|format(user.fullname) }}`.

## TypeScript

1. Add the term to `getTerms()` in `src/Elabftw/i18n4Js.php`, near its alphabetical neighbours:
   `'file-too-big' => _('The file {{name}} is too big.'),` (i18next interpolation: `{{name}}`,
   `{{count, number}}`).
2. Regenerate: `docker exec elabftw bin/console dev:i18n4js`. This rewrites every
   `src/ts/langs/*.ts`; commit them with the change. (No container: skip and tell the user to run it.)
3. Use it:

   ```ts
   import i18next from './i18n';
   notify.error(i18next.t('file-too-big', { name: file.name }));
   ```

## Check

`yarn twigcs` for templates, `yarn jslint` for TypeScript, and `yarn codespell` catches typos in
the English text.
