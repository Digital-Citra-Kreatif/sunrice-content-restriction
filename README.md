# Sunrice Content Restriction

Members-only content for [Sunrice CMS](https://github.com/Digital-Citra-Kreatif/sunrice), built on
`sunrice/account`:

- Settings → Restricted content: the collections and taxonomies whose pages only signed-in
  accounts open, the roles that may open them, and what other visitors get (the sign-in page and
  back, a page of the site, or a message).
- An **Access** card in the entry and term editors, so each entry or term can differ.
- Public previews of restricted entries and audience-specific sections on open pages.
- Visitors without access can see teasers in listings when enabled. Restricted entries stay out of their search results.
- An overridable Blade view for the message.

Requires Sunrice Admin and CMS 0.8.20 or later in the 0.8 series and `sunrice/account` 0.2.1 or later in the 0.2 series, or 0.3.11 or later in the 0.3 series.
When switching Account versions, run `php artisan view:clear` to discard compiled sign-in forms.

```bash
composer require sunrice/content-restriction
php artisan migrate
php artisan sunrice:assets
```

```php
$panel->plugin(CmsPlugin::make())->plugin(AccountPlugin::make())->plugin(ContentRestrictionPlugin::make());
```

See [docs/index.md](docs/index.md).
