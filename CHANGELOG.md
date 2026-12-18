# Changelog

## Unreleased

- Membership management: Administration → Memberships grants an account a site role as a
  membership level for a time (`content_memberships`), behind
  `content-restriction.memberships.view`, `.create`, `.update` and `.delete`. Active grants are
  merged into `Restrictions::visitorRoles()` for restricted pages, lists and audience blocks; the
  expiry is exact (at its moment the grant stops counting, no cron) and a revoke takes effect at
  once. A grant never changes the account's actual roles, and levels never include a role that
  opens the admin. Run `php artisan migrate`.
- Protected files: PDFs, safe images and documents uploaded to a dedicated private disk outside the public root, at server-generated UUID paths (a client never supplies a storage path; the public media library is never treated as private). Managed on a permission-gated **Protected files** page in the panel (`content-restriction.files.view`/`.create`/`.delete`), linked from Settings → Restricted content, with a role picker of any member vs selected roles. Signed-in accounts download through the stable named URL `content-restriction.files.download` (`ProtectedFile::url()`); guests and wrong roles are refused via `Restrictions::visitorRoles()` and the file's `Rule`. Downloads stream with `readStream()` + `stream_copy_to_stream()` (no `fpassthru`), `X-Content-Type-Options: nosniff` and `Cache-Control: private, no-store`. Run `php artisan migrate` for the `content_protected_files` table.
- Added an optional daily paywall report for guest impressions, sign-ins and registrations. Run `php artisan migrate` before enabling it.

## 0.2.1 (2026-12-18)

- Restricted pages and inline paywalls now share a responsive prompt. Change the messages, button labels and sign-in color in Settings → Restricted content → Paywall. Themes can override CSS variables or a single Blade partial. Custom CSS targeting the old account card should use `.content-restricted` and `.content-paywall` instead.

## 0.2.0 (2026-12-18)

- Configure public previews per collection or entry using paragraphs, words, percentages, a manual excerpt or a paywall divider. Preview limits can reveal the entire text of short entries.
- Restrict sections of a public page with audience blocks, a members-only divider or the Blade `@restricted` condition.
- Restricted teasers stay out of search results for visitors without access. Custom access views should use `$previewParagraphs` in place of raw field values.
- Sign-in and registration links retain the correct return page across tabs. Redirects to `/` respect the visitor’s language.

### Upgrading

- Requires Sunrice Admin and CMS 0.8.20 or later in the 0.8 series. Install `sunrice/account` from Packagist with `^0.2.1 || ^0.3.11`.
- Run `php artisan migrate`, `php artisan sunrice:assets` and `php artisan view:clear`. Clear cached site pages and reload open editors.

## 0.1.0 (2026-11-21)

- Needs `sunrice/account` 0.1 (was its `main`). Follows its prefixed route names (`sunrice.account.login`, `sunrice.account.register`),
  and pushes its styles to the layout as the account pages do (`partials.push-styles`).
- The package: `sunrice/content-restriction`, a Sunrice plugin (`ContentRestrictionPlugin`, id
  `content-restriction`, after accounts).
  - Settings → Restricted content (`RestrictionSettings`, permission
    `content-restriction.settings.restrictions`): restricted collections and taxonomies, the roles
    that may open them (none: any signed-in account), the collections whose lists keep restricted
    entries as teasers, and what a guest gets: the sign-in page and back, a page of the site, or a
    message.
  - The Access card of the entry and term editors: as the collection or taxonomy says, everyone,
    or signed-in accounts with one of some roles. Kept in `content_restrictions`.
  - Restricted entry and term pages send visitors who can't open them to sign in or to the page
    set, or show the message (`content-restriction::restricted`, overridable). Previews show
    everything.
  - Lists, search, menus, entries fields and term counts leave out what the visitor can't open,
    but for teaser collections; the sitemap leaves out every restricted entry.
  - `Restrictions` and `Rule` for plugins.
