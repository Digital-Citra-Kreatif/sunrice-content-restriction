# Restricted content

`sunrice/content-restriction` makes some of a Sunrice CMS site's pages members-only: the entries
of some collections and the term pages of some taxonomies open only for visitors signed in to an
account (from `sunrice/account`), with one of some roles or any. Each entry and term can differ.

```php
$panel->plugin(CmsPlugin::make())
    ->plugin(AccountPlugin::make())
    ->plugin(ContentRestrictionPlugin::make());
```

Run the migrations (`php artisan migrate`): the package adds the `content_restrictions` and
`content_memberships` tables.

## Settings → Restricted content

Choose **A page of the site** and enter `/` to send visitors to the home page in their current language.

Behind the permission `content-restriction.settings.restrictions`.

| Setting | |
| --- | --- |
| Collections | Their entries' pages open for signed-in accounts only. Their listing pages stay open |
| Taxonomies | Their terms' pages open for signed-in accounts only |
| Roles that may open them | One of these roles opens restricted content. None: any signed-in account |
| Still list their entries | Collections whose restricted entries stay in lists as a teaser, leading to their page. Other collections' restricted entries are left out of lists for visitors who can't open them |
| A guest goes to | The sign-in page (and back to the page once signed in), a page of the site, or a message on the page with a link to sign in |
| Page | With "a page of the site": its path (`/members`), opened in the visitor's language (`/en/members`) |

A signed-in account without one of the roles sees the message, or goes to the page set.

## Memberships

**Administration → Memberships** grants an account a membership level: one of the site's existing
roles, kept as a separate, time-limited grant in `content_memberships` rather than in the
account's actual roles. Behind the permissions `content-restriction.memberships.view`, `.create`,
`.update` and `.delete`.

| Field | |
| --- | --- |
| Account | The account the grant is for (a searchable picker) |
| Level | The role the grant names. Roles that open the admin are never offered |
| Expires at | Optional. Empty: no expiry. At the moment itself the grant stops counting; nothing (no cron) has to notice |

The list shows each grant's status (active, expired, revoked) and filters by level and status. **Revoke**
ends a grant at once, whatever its expiry says; Delete removes it.

While a grant is active, its role's name counts everywhere restricted content asks who is
looking: restricted entry and term pages, lists and search, and `@restricted` audience blocks
(`Restrictions::visitorRoles()` merges the active grants' names into the account's own roles).
When it expires or is revoked, the name stops counting at the next request. The account's actual
roles are never touched by a grant, so a grant never opens the admin or changes what the account
is; a role the account holds permanently keeps working after its grant ends. Saving a grant starts
the site's caches over, as saving the settings or an Access card does.

## The Access card

The entry and term editors get an **Access** card in their sidebar, for those who may update the
entry or term. It says what its collection or taxonomy gives ("As Blog is: signed-in accounts
(premium)") and can open the page to everyone, or to signed-in accounts with one of some roles (or
any). It saves at once, apart from the draft, and the site's caches start over.

## What visitors who can't open a page get

| Visitor | Page restricted for them |
| --- | --- |
| Guest, "the sign-in page" | Sent to sign in, and back to the page afterwards |
| Guest, "a page of the site" | Sent to that page |
| Guest, "a message" | The message, with **Sign in** (back to the page afterwards) and **Create an account** while visitors can |
| Signed-in, without the role | The message, or the page set |

Editors' previews always show the page.

The message is the view `content-restriction::restricted`. It extends the site layout the account
pages use (`Sunrice\Account\View\Layout::site()`). Replace it with your own copy in
`resources/views/vendor/content-restriction/restricted.blade.php`. It gets the page's own
variables (`$page`, `$entry` or `$term`, `$title`…) and:

| Variable | |
| --- | --- |
| `$signedIn` | Whether the visitor is signed in to an account (without one of the roles) |
| `$signInUrl` | For a guest: the sign-in page, which brings them back here |
| `$registerUrl` | For a guest: the registration page, or null when visitors can't create an account |

Use the plain text paragraphs that the access policy selected for this page.

```blade
@extends(\Sunrice\Account\View\Layout::site())

@section('content')
    <h1>{{ $title }}</h1>
    @foreach ($previewParagraphs as $paragraph)
        <p>{{ $paragraph }}</p>
    @endforeach
    @unless ($signedIn)
        <a href="{{ $signInUrl }}">Sign in to read on</a>
    @endunless
@endsection
```

Its lines are in `content-restriction::restriction` (English and Indonesian). Publish them with
`php artisan vendor:publish --tag=content-restriction-translations`.

## Customize the paywall

Open **Settings → Restricted content → Paywall**. Edit the guest heading, explanation,
sign-in and registration labels, and the message for signed-in readers without access.
Choose a sign-in button color with the picker or enter a six-digit hex value. Its text
automatically switches between black and white. Clear the color to follow your theme.

These settings apply to both the full-page message and inline paywall dividers. They
change presentation only. The registration link appears only when registration is available.
Custom text is plain text shared across languages. Leave fields blank for the localized
defaults. For language-specific wording, override the translation keys described above.

### Theme styles

The prompt inherits your site's typography and text color. Set CSS variables in your
site stylesheet, leaving the button color blank in Settings when styling it here.

```css
:root {
    --paywall-accent: #173d33;
    --paywall-on-accent: white;
    --paywall-line: #9aaba6;
    --paywall-radius: 2rem;
    --paywall-width: 42rem;
    --paywall-focus: #007a68;
}
```

Use `.content-paywall--inline` or `.content-paywall--page` for context-specific changes.
The default CMS layout loads the styles once through `@stack('head')`. For an independent
article layout, add `@include('content-restriction::push-styles')` before that stack.
Set `'styles' => false` in `config/content-restriction.php` to supply all paywall styles yourself.

For a different layout, copy `vendor/sunrice/content-restriction/resources/views/paywall.blade.php`
to `resources/views/vendor/content-restriction/paywall.blade.php`. This partial receives
`$inline`, `$signedIn`, `$signInUrl` and `$registerUrl`. Preserve the supplied return URLs
and check for a null registration URL. Keep preview paragraphs in the outer restricted
view. Existing custom restricted views can include the shared prompt with
`@include('content-restriction::paywall', ['inline' => false])`.

## Public previews

Under **Settings → Restricted content → Public previews**, set a default next to each collection.
Leave it blank or enter `none` to keep the normal redirect or message. In the entry's **Access**
card choose **Use collection settings** or pick a different preview. A preview keeps visitors
on the restricted page with the access message. Access permissions still decide who sees the full page.

| Example | Public text |
| --- | --- |
| `2 paragraphs` | First two nonempty top-level paragraphs, up to 100 |
| `50 words` | First 50 whitespace-separated words, up to 5000 |
| `20%` | First fifth of the words, rounded down. Accepts 1–99% |
| `manual intro` | The translated intro field. An entry can also supply a plain excerpt shared across languages |
| `divider` | Everything before the first paywall divider. No divider gives no preview |

The default field is `body`. Append a field handle as in `20% article` or set **Source field**
in the card. Use a dedicated field for a manual excerpt. Text, textarea and rich text work.
For a single unspaced CJK passage the count uses characters. A count larger than a short
article can show the entire passage. Automatic previews omit audience blocks and stop at the
first divider. The preview uses escaped text. Custom message views should use
`$previewParagraphs` instead of reading fields directly.

## Restrict parts of an open page

In the rich text toolbar insert **Paywall divider** where members-only reading begins.
A guest sees a sign-in link and, when registration is open, a registration link.
For a specific section select its paragraphs and choose **Audience**. Choose everyone,
guests, members, any of the selected roles, or everyone except holders of the selected
roles (including guests in the audience). Reopen **Audience** inside a section to edit
or remove its rule. A section cannot grant access to the page itself or bypass a divider.

For Blade templates use the site account guard through the directive.

```blade
@restricted('premium')
    <p>Premium content</p>
@else
    <p>Premium membership required.</p>
@endrestricted
```

Use `@restricted()` for any member, `@restricted(['gold', 'premium'])` for either role,
`@restricted('guests', [])` for guests or `@restricted('except', ['staff'])` for exclusions.
One string always means a role name. Pages with visitor-dependent blocks skip whole-page caching.
Use hydrated CMS values in templates and exports. Raw model data, explicit metadata and
direct public media URLs are outside these controls. Keep private files on protected storage.

## Lists, search and the sitemap

Entries a visitor can't open are left out of what the site lists: listing and term pages,
`Cms::entries()` and `<x-sunrice-cms::entries>`, search, menus, entries fields and term counts.
Collections set to "Still list their entries" keep their titles and links in listings. Search still excludes denied entries, and their custom fields are withheld from public data exports. The sitemap never
lists restricted entries, since search engines can't sign in. Cached lists are kept per kind of
visitor (guests, and each set of roles), so a member's list is never shown to a guest.

## The page cache

The CMS's whole-page cache only ever keeps pages for guests: a visitor signed in to an account
always gets fresh pages. A restricted page sends guests elsewhere or shows them the message, and
neither is kept. Saving the settings, an Access card or a membership grant starts the site's
caches over.

## Protected files

Protected files are uploads — PDFs, safe images (JPEG, PNG, GIF, WebP) and documents — kept on a
dedicated private disk outside the public root (`storage/app/content-restriction` by default; the
disk, root, size bound and accepted mime types are in `config/content-restriction.php`). Each
lives at a server-generated `{uuid}/{filename}` path: a client never supplies a storage path, the
mime type is read from the file's contents, and the public media library's files are never treated
as protected.

Manage them on **Protected files** in the panel — behind `content-restriction.files.view`, with
`.create` and `.delete` for uploading and deleting — linked from Settings → Restricted content.
The upload form picks who may download: any signed-in account, or accounts with one of the
selected roles.

Link a file from rich text and templates with its stable named URL:

```php
$file->url(); // route('content-restriction.files.download', ['uuid' => $file->uuid])
```

The download route checks the file's `Rule` against `Restrictions::visitorRoles()`: guests and
accounts without one of the roles get 403; an unknown uuid or bytes missing from the private disk
get 404. Authorized downloads stream through `readStream()` and `stream_copy_to_stream()` (never
`fpassthru()`) with `X-Content-Type-Options: nosniff` and `Cache-Control: private, no-store`.

For plugins, `Sunrice\ContentRestriction\ProtectedFiles` stores (`store($upload, $roles, $title)`,
checked against the configured bounds), deletes, and answers the private `disk()`;
`Sunrice\ContentRestriction\Models\ProtectedFile` answers `rule()`, `roleNames()` and `url()`.
Run `php artisan migrate` for the `content_protected_files` table.

## For plugins

`Sunrice\ContentRestriction\Restrictions` (one per request) answers who may open what:

```php
use Sunrice\ContentRestriction\Restrictions;

$restrictions = app(Restrictions::class);
$rule = $restrictions->forEntry($entry);   // or forTerm($term): a Rule
$restrictions->allows($rule);              // for the visitor
$restrictions->visitorRoles();             // the account's roles + its active membership grants (null: a guest)
$rule->restricted;                         // false: open to everyone
$rule->roles;                              // [] with restricted: any signed-in account
```

A membership is tied to the original role and name. Renaming or deleting the role stops access. Recreating the same name does not transfer existing grants.
## Paywall analytics

Run `php artisan migrate`, then enable **Settings → Restricted content → Paywall analytics**.
Give report readers `content-restriction.paywall.view` for **Administration → Paywall report**.
Tracking starts off. Disabling it hides the report and preserves previous daily totals.

Each successful HTML page showing one or more guest prompts counts once. Keep
`data-paywall-impression` on the guest actions in a custom paywall view to participate.
Redirects, previews, common bots and prefetches are excluded. These are page views,
not unique visitors. A timestamp in the site session attributes the next successful
Account sign-in or registration within 30 minutes, once, on the day of conversion.
Registration counts at signup, even if email verification remains pending.
The report stores daily totals only. Without a persistent session, conversions cannot
be linked to earlier views.
