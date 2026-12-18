<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Account;
use Sunrice\Admin\Panel;
use Sunrice\ContentRestriction\Admin\MembershipResource;
use Sunrice\ContentRestriction\Models\Membership;
use Sunrice\ContentRestriction\Restrictions;
use Workbench\App\Models\User;

beforeEach(function () {
    site();
    $this->club = post('Coffee club');
    restrictions(['collections' => ['blog'], 'roles' => ['premium']]);
    Role::findOrCreate('premium', 'web');
    Role::findOrCreate('gold', 'web');
});

/** A staff member with the panel's access and the permissions given. */
function membershipStaff(string ...$permissions): User
{
    $user = siteUser(['name' => 'Rina', 'email' => uniqid().'@staff.test']);
    foreach ([Panel::ACCESS, ...$permissions] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    $user->givePermissionTo([Panel::ACCESS, ...$permissions]);

    return $user;
}

/** A grant of $role to $user, as Administration → Memberships saves it. */
function grant(User $user, string $role, ?DateTimeInterface $expiresAt = null, ?DateTimeInterface $revokedAt = null): Membership
{
    return Membership::query()->create([
        'account_id' => $user->id,
        'role' => $role,
        'expires_at' => $expiresAt,
        'revoked_at' => $revokedAt,
    ]);
}

it('registers Administration → Memberships behind its own permissions', function () {
    expect(app(Panel::class)->getPermissions())->toHaveKeys([
        'content-restriction.memberships.view',
        'content-restriction.memberships.create',
        'content-restriction.memberships.update',
        'content-restriction.memberships.delete',
    ]);

    $this->actingAs(membershipStaff())->get('/admin/content-restriction/memberships')->assertForbidden();
    $this->actingAs(membershipStaff('content-restriction.memberships.view'))->get('/admin/content-restriction/memberships')->assertOk();
});

it('creates, edits, revokes and deletes a grant from the admin', function () {
    $ana = siteUser();
    $this->actingAs(membershipStaff(
        'content-restriction.memberships.view', 'content-restriction.memberships.create',
        'content-restriction.memberships.update', 'content-restriction.memberships.delete',
    ));
    $url = '/admin/content-restriction/memberships';

    $this->post($url, ['account' => $ana->id, 'role' => 'premium', 'expires_at' => '2027-06-01 12:00'])
        ->assertSessionHasNoErrors();
    $grant = Membership::query()->sole();
    expect($grant->account_id)->toBe($ana->id)->and($grant->role)->toBe('premium')
        ->and($grant->expires_at?->format('Y-m-d H:i'))->toBe('2027-06-01 12:00')
        ->and($grant->revoked_at)->toBeNull()->and($grant->isActive())->toBeTrue();

    // Only an offered level and an existing account are accepted.
    $this->post($url, ['account' => $ana->id, 'role' => 'nope'])->assertSessionHasErrors('role');
    $this->post($url, ['account' => 999999, 'role' => 'premium'])->assertSessionHasErrors('account');
    $this->post($url, ['account' => $ana->id, 'role' => ''])->assertSessionHasErrors('role');

    $this->put("{$url}/{$grant->id}", ['account' => $ana->id, 'role' => 'gold', 'expires_at' => null])
        ->assertSessionHasNoErrors();
    $grant->refresh();
    expect($grant->role)->toBe('gold')->and($grant->expires_at)->toBeNull();

    $this->post("{$url}/{$grant->id}/actions/revoke")->assertSessionHasNoErrors();
    expect($grant->refresh()->revoked_at)->not->toBeNull()->and($grant->isActive())->toBeFalse();

    $this->delete("{$url}/{$grant->id}");
    expect(Membership::query()->count())->toBe(0);
});

it('keeps a staff role out of the levels a grant may name', function () {
    $staffRole = Role::findOrCreate('editors', 'web');
    $staffRole->givePermissionTo(Permission::findOrCreate(Panel::ACCESS, 'web'));

    expect(MembershipResource::levelOptions())->toHaveKeys(['premium', 'gold'])->not->toHaveKey('editors');

    $ana = siteUser();
    $this->actingAs(membershipStaff('content-restriction.memberships.create'));
    $this->post('/admin/content-restriction/memberships', ['account' => $ana->id, 'role' => 'editors'])
        ->assertSessionHasErrors('role');
});

it('never changes the actual roles of the account or opens the admin for it', function () {
    $ana = siteUser([], 'member');
    grant($ana, 'premium');

    expect(app(Account::class)->roles($ana))->toBe(['member'])
        ->and(DB::table('model_has_roles')->where('model_id', $ana->id)->count())->toBe(1)
        ->and($ana->can(Panel::ACCESS))->toBeFalse();

    signIn($ana);
    expect(app(Restrictions::class)->visitorRoles())->toBe(['member', 'premium']);
});

it('opens a restricted page and its lists for a new grant, and closes them at the exact expiry', function () {
    $this->travelTo('2027-01-01 10:00:00');
    $ana = siteUser();
    grant($ana, 'premium', new DateTimeImmutable('2027-01-01 12:00:00'));
    signIn($ana);

    $this->get('/blog/coffee-club')->assertOk()->assertSee('About Coffee club.');
    $this->get('/blog')->assertOk()->assertSee('Coffee club');

    // A second before the expiry the grant still counts...
    $this->travelTo('2027-01-01 11:59:59');
    $this->get('/blog/coffee-club')->assertOk()->assertSee('About Coffee club.');

    // ...and at the moment itself it no longer does, without anything running.
    $this->travelTo('2027-01-01 12:00:00');
    $this->get('/blog/coffee-club')->assertOk()->assertDontSee('About Coffee club.');
    $this->get('/blog')->assertOk()->assertDontSee('Coffee club');
});

it('closes a restricted page and its lists once a grant is revoked', function () {
    $ana = siteUser();
    $grant = grant($ana, 'premium');
    signIn($ana);
    $this->get('/blog/coffee-club')->assertOk()->assertSee('About Coffee club.');

    $grant->forceFill(['revoked_at' => now()])->save();
    $this->get('/blog/coffee-club')->assertOk()->assertDontSee('About Coffee club.');
    $this->get('/blog')->assertOk()->assertDontSee('Coffee club');
});

it('preserves the permanent roles of the account when its grant expires or is revoked', function () {
    $this->travelTo('2027-01-01 10:00:00');
    $ana = siteUser([], 'premium');
    grant($ana, 'premium', new DateTimeImmutable('2027-01-01 12:00:00'));
    signIn($ana);

    $this->travelTo('2027-01-01 13:00:00');
    $this->get('/blog/coffee-club')->assertOk()->assertSee('About Coffee club.');
    expect(app(Restrictions::class)->visitorRoles())->toBe(['premium']);
});

it('follows the level of a grant when it changes', function () {
    $gold = post('Gold page', 'pages');
    entryAccess($gold, 'restricted', ['gold']);
    $ana = siteUser();
    $grant = grant($ana, 'premium');
    signIn($ana);

    $this->get('/blog/coffee-club')->assertOk()->assertSee('About Coffee club.');
    $this->get('/gold-page')->assertOk()->assertDontSee('About Gold page.');

    $grant->forceFill(['role' => 'gold'])->save();
    $this->get('/blog/coffee-club')->assertOk()->assertDontSee('About Coffee club.');
    $this->get('/gold-page')->assertOk()->assertSee('About Gold page.');
});

it('shows audience blocks to the holders of an active grant only', function () {
    Route::middleware('web')->get('/membership-audience', fn (): string => Blade::render(<<<'BLADE'
        @restricted('premium')
            ALPHA
        @endrestricted
        BLADE));

    $this->get('/membership-audience')->assertOk()->assertDontSee('ALPHA');

    $this->travelTo('2027-01-01 10:00:00');
    $ana = siteUser();
    $grant = grant($ana, 'premium', new DateTimeImmutable('2027-01-01 12:00:00'));
    signIn($ana);
    $this->get('/membership-audience')->assertOk()->assertSee('ALPHA');

    $this->travelTo('2027-01-01 12:00:00');
    $this->get('/membership-audience')->assertOk()->assertDontSee('ALPHA');

    $this->travelTo('2027-01-01 10:00:00');
    $grant->forceFill(['revoked_at' => now()])->save();
    $this->get('/membership-audience')->assertOk()->assertDontSee('ALPHA');
});

it('never transfers a membership to a replacement role with the same name', function () {
    $ana = siteUser();
    grant($ana, 'premium');
    Role::findByName('premium', 'web')->delete();
    Role::findOrCreate('premium', 'web');
    expect(Membership::activeRoleNames($ana->id))->toBe([]);
});
