<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Sunrice\Admin\Panel;
use Sunrice\ContentRestriction\Models\Restriction;
use Sunrice\ContentRestriction\Settings\RestrictionSettings;
use Workbench\App\Models\User;

beforeEach(function () {
    site();
    $this->club = post('Coffee club');
    Role::findOrCreate('premium', 'web');
});

function staff(string ...$permissions): User
{
    $user = siteUser(['name' => 'Rina', 'email' => uniqid().'@staff.test']);
    foreach ([Panel::ACCESS, ...$permissions] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    $user->givePermissionTo([Panel::ACCESS, ...$permissions]);

    return $user;
}

it('adds Settings → Restricted content behind its permission', function () {
    expect(app(Panel::class)->getPermissions())->toHaveKey('content-restriction.settings.restrictions');

    $this->actingAs(staff())->get('/admin/settings/restrictions')->assertForbidden();
    $this->actingAs(staff('content-restriction.settings.restrictions'))->get('/admin/settings/restrictions')->assertOk();
});

it('saves the settings, checking the page to send visitors to', function () {
    $this->actingAs(staff('content-restriction.settings.restrictions'));

    $this->put('/admin/settings/restrictions', ['collections' => ['blog'], 'roles' => ['premium'], 'unauthorized' => 'page', 'redirectTo' => ''])
        ->assertSessionHasErrors('redirectTo');
    $this->put('/admin/settings/restrictions', ['collections' => ['blog'], 'roles' => ['premium'], 'unauthorized' => 'page', 'redirectTo' => 'https://example.com'])
        ->assertSessionHasErrors('redirectTo');
    $this->put('/admin/settings/restrictions', ['collections' => ['nope'], 'unauthorized' => 'login'])->assertSessionHasErrors('collections.0');

    $this->put('/admin/settings/restrictions', ['collections' => ['blog'], 'roles' => ['premium'], 'unauthorized' => 'page', 'redirectTo' => '/join'])
        ->assertSessionHasNoErrors();
    $settings = app(RestrictionSettings::class);
    expect($settings->list('collections'))->toBe(['blog'])->and($settings->redirectPath())->toBe('join');
    $this->get('/blog/coffee-club')->assertRedirect('http://localhost/join');
});

it('shows the Access card in the entry editor, saying what the collection gives', function () {
    restrictions(['collections' => ['blog'], 'roles' => ['premium']]);
    $this->actingAs(staff('cms.entries.view', 'cms.entries.update'));

    $this->get("/admin/cms/collections/blog/entries/{$this->club->entry_id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('sunriceAudienceRoles.0', 'premium')->where('cards.0.key', 'access')
        ->where('cards.0.values.access', 'default')->where('cards.0.values.roles', [])->where('cards.0.values.preview', 'inherit')
        ->where('cards.0.sections.0.fields.0.options.0.label', 'As Blog is: signed-in accounts (premium)'));
});

it('saves an entry\'s own access from its card, and back to the collection\'s', function () {
    $this->actingAs(staff('cms.entries.view', 'cms.entries.update'));
    $id = $this->club->entry_id;

    $this->put("/admin/cms/entries/{$id}/cards/access", ['values' => ['access' => 'restricted', 'roles' => ['premium']]])->assertSessionHasNoErrors();
    expect(Restriction::query()->sole()->only('restrictable_type', 'restrictable_id', 'access', 'roles'))
        ->toBe(['restrictable_type' => 'entry', 'restrictable_id' => $id, 'access' => 'restricted', 'roles' => ['premium']]);
    $this->get('/blog/coffee-club')->assertRedirect();

    $this->put("/admin/cms/entries/{$id}/cards/access", ['values' => ['access' => 'restricted', 'roles' => ['nobody']]])->assertSessionHasErrors();
    $this->put("/admin/cms/entries/{$id}/cards/access", ['values' => ['access' => 'default']])->assertSessionHasNoErrors();
    expect(Restriction::query()->count())->toBe(0);
});

it('keeps the card from those who may not update the entry', function () {
    $this->actingAs(staff('cms.entries.view'));

    $this->put("/admin/cms/entries/{$this->club->entry_id}/cards/access", ['values' => ['access' => 'everyone']])->assertForbidden();
});

it('saves a term\'s own access from its card', function () {
    $news = topic('News');
    $this->actingAs(staff('cms.terms.view', 'cms.terms.update'));

    $this->put("/admin/cms/terms/{$news->id}/cards/access", ['values' => ['access' => 'restricted']])->assertSessionHasNoErrors();
    $this->get('/topics/news')->assertRedirect();
});

it('honours the home page as the redirect in each language', function () {
    $this->actingAs(staff('content-restriction.settings.restrictions'))
        ->put('/admin/settings/restrictions', ['collections' => ['blog'], 'unauthorized' => 'page', 'redirectTo' => '/'])
        ->assertSessionHasNoErrors();

    $this->get('/blog/coffee-club')->assertRedirect('http://localhost');
    $this->get('/en/blog/coffee-club')->assertRedirect('http://localhost/en');
});

it('validates preview limits on the settings page and the Access card', function () {
    $this->actingAs(staff('cms.entries.view', 'cms.entries.update', 'content-restriction.settings.restrictions'));
    $key = 'c'.$this->club->collection_id.': ';
    $this->put('/admin/settings/restrictions', ['unauthorized' => 'login', 'previews' => $key.'110%'])->assertSessionHasErrors('previews');
    $this->put('/admin/settings/restrictions', ['unauthorized' => 'login', 'previews' => $key.'20%'])->assertSessionHasNoErrors();
    expect(app(RestrictionSettings::class)->previewFor($this->club->collection_id)['percent'])->toBe(20);
    $url = "/admin/cms/entries/{$this->club->entry_id}/cards/access";
    $values = ['access' => 'restricted', 'preview' => 'percent', 'source' => 'body'];
    $this->put($url, ['values' => $values + ['percent' => 100]])->assertSessionHasErrors();
    $this->put($url, ['values' => $values + ['percent' => 30]])->assertSessionHasNoErrors();
    expect(Restriction::query()->sole()->preview['percent'])->toBe(30);
});

it('saves the paywall words, and clears them back to the localized defaults', function () {
    $this->actingAs(staff('content-restriction.settings.restrictions'));

    $this->put('/admin/settings/restrictions', [
        'unauthorized' => 'message',
        'guestHeading' => 'Members only',
        'guestMessage' => 'Join the club to read on.',
        'deniedMessage' => 'Your plan does not open this page.',
        'signInLabel' => 'Log in',
        'registerLabel' => 'Join the club',
    ])->assertSessionHasNoErrors();

    $settings = app(RestrictionSettings::class);
    expect($settings->guestHeading)->toBe('Members only')
        ->and($settings->guestMessage)->toBe('Join the club to read on.')
        ->and($settings->deniedMessage)->toBe('Your plan does not open this page.')
        ->and($settings->signInLabel)->toBe('Log in')
        ->and($settings->registerLabel)->toBe('Join the club');

    $this->put('/admin/settings/restrictions', [
        'unauthorized' => 'message',
        'guestHeading' => '', 'guestMessage' => '', 'deniedMessage' => '',
        'signInLabel' => '', 'registerLabel' => '',
    ])->assertSessionHasNoErrors();

    $settings = app(RestrictionSettings::class);
    expect($settings->guestHeading)->toBe('')->and($settings->guestMessage)->toBe('')
        ->and($settings->deniedMessage)->toBe('')->and($settings->signInLabel)->toBe('')
        ->and($settings->registerLabel)->toBe('');
});

it('validates the length of the paywall words', function () {
    $this->actingAs(staff('content-restriction.settings.restrictions'));

    foreach (['guestHeading' => 160, 'guestMessage' => 300, 'deniedMessage' => 300, 'signInLabel' => 80, 'registerLabel' => 80] as $field => $max) {
        $this->put('/admin/settings/restrictions', ['unauthorized' => 'message', $field => str_repeat('a', $max + 1)])
            ->assertSessionHasErrors($field);
        $this->put('/admin/settings/restrictions', ['unauthorized' => 'message', $field => str_repeat('a', $max)])
            ->assertSessionHasNoErrors();
    }
});

it('accepts a six-digit button color and chooses contrasting text', function () {
    $this->actingAs(staff('content-restriction.settings.restrictions'));
    $data = ['unauthorized' => 'message'];
    $this->put('/admin/settings/restrictions', $data + ['buttonColor' => 'red;{}'])
        ->assertSessionHasErrors('buttonColor');
    foreach (['#003355' => '#fff', '#FFCC00' => '#000', '' => null] as $color => $foreground) {
        $this->put('/admin/settings/restrictions', $data + ['buttonColor' => $color])->assertSessionHasNoErrors();
        $colors = app(RestrictionSettings::class)->buttonColors();
        expect($colors['foreground'] ?? null)->toBe($foreground);
    }
});
