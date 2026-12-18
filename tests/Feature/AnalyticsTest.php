<?php

use Spatie\Permission\Models\Permission;
use Sunrice\Account\Facades\Account;
use Sunrice\Admin\Panel;
use Sunrice\ContentRestriction\Analytics\PaywallAnalytics;
use Sunrice\ContentRestriction\Models\PaywallDay;
use Sunrice\ContentRestriction\Settings\RestrictionSettings;

beforeEach(function () {
    site();
    post('Coffee club');
    restrictions(['collections' => ['blog'], 'unauthorized' => RestrictionSettings::MESSAGE, 'analytics' => true]);
});

it('counts a displayed guest prompt and a subsequent login once', function () {
    siteUser();
    $this->get('/blog/coffee-club')->assertOk()->assertSessionHas(PaywallAnalytics::MARKER);
    $this->post(Account::url('sunrice.account.login.attempt'), ['email' => 'ana@example.com', 'password' => 'secret-pass'])->assertRedirect();
    app(PaywallAnalytics::class)->signedIn('password');
    $this->get('/blog/coffee-club')->assertOk();
    expect(PaywallDay::firstOrFail()->only(['impressions', 'signins', 'registrations']))->toBe(['impressions' => 1, 'signins' => 1, 'registrations' => 0]);
});

it('ignores bots, prefetches, disabled tracking and redirects', function () {
    $this->get('/blog/coffee-club', ['User-Agent' => 'ExampleBot'])->assertOk();
    $this->get('/blog/coffee-club', ['Purpose' => 'prefetch'])->assertOk();
    restrictions(['analytics' => false]);
    $this->get('/blog/coffee-club')->assertOk();
    restrictions(['analytics' => true, 'unauthorized' => 'login']);
    $this->get('/blog/coffee-club')->assertRedirect();
    expect(PaywallDay::count())->toBe(0);
});

it('expires attribution and counts registration only once', function () {
    $this->get('/blog/coffee-club')->assertOk();
    $this->travel(31)->minutes();
    $a = app(PaywallAnalytics::class);
    $a->registered();
    expect(PaywallDay::sum('registrations'))->toEqual(0);
    $this->get('/blog/coffee-club')->assertOk();
    $a->registered();
    $a->signedIn('registration');
    $a->signedIn('password');
    expect(PaywallDay::sum('registrations'))->toEqual(1)->and(PaywallDay::sum('signins'))->toEqual(0);
});

it('requires report permission and keeps totals read-only even for editors', function () {
    $reader = siteUser();
    $url = '/admin/content-restriction/paywall';
    $this->get('/blog/coffee-club')->assertOk();
    $reader->givePermissionTo(Permission::findOrCreate(Panel::ACCESS, 'web'));
    $this->actingAs($reader)->get($url)->assertForbidden();
    foreach (['view', 'create', 'delete', 'update'] as $ability) {
        $reader->givePermissionTo(Permission::findOrCreate('content-restriction.paywall.'.$ability, 'web'));
    }
    $this->get($url)->assertOk();
    $this->post($url, [])->assertForbidden();
    $this->delete($url.'/'.PaywallDay::firstOrFail()->id)->assertForbidden();
    restrictions(['analytics' => false]);
    $this->get($url)->assertForbidden();
    expect(PaywallDay::count())->toBe(1);
});
