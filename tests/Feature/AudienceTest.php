<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;
use Sunrice\ContentRestriction\Audience;

/** A site address that renders the given Blade, as a theme template would. */
function audiencePage(string $blade, array $middleware = ['web']): void
{
    Route::middleware($middleware)->get('/audience', fn (): string => Blade::render($blade));
}

it('lets everyone see the everyone mode, whatever the roles', function () {
    expect(app(Audience::class)->allows('everyone'))->toBeTrue()
        ->and(app(Audience::class)->allows('everyone', ['premium']))->toBeTrue();

    signIn(siteUser([], 'premium'));
    expect(app(Audience::class)->allows('everyone'))->toBeTrue();
});

it('tells guests and members apart', function () {
    expect(app(Audience::class)->allows('guests'))->toBeTrue()
        ->and(app(Audience::class)->allows('members'))->toBeFalse();

    signIn(siteUser());

    expect(app(Audience::class)->allows('guests'))->toBeFalse()
        ->and(app(Audience::class)->allows('members'))->toBeTrue();
});

it('allows the holders of any listed role in roles mode', function () {
    expect(app(Audience::class)->allows('roles', ['premium']))->toBeFalse();

    signIn(siteUser([], 'member'));
    expect(app(Audience::class)->allows('roles', ['premium']))->toBeFalse()
        ->and(app(Audience::class)->allows('roles', ['premium', 'member']))->toBeTrue();

    signIn(siteUser(['email' => 'bo@example.com'], 'gold'));
    expect(app(Audience::class)->allows('roles', ['premium', 'gold']))->toBeTrue();
});

it('fails closed in roles mode without valid roles', function () {
    signIn(siteUser([], 'premium'));

    expect(app(Audience::class)->allows('roles'))->toBeFalse()
        ->and(app(Audience::class)->allows('roles', []))->toBeFalse()
        ->and(app(Audience::class)->allows('roles', ['']))->toBeFalse()
        ->and(app(Audience::class)->allows('roles', ['premium', 42]))->toBeFalse()
        ->and(app(Audience::class)->allows('roles', [null]))->toBeFalse();
});

it('allows everyone but the holders of a listed role in except mode', function () {
    // A guest holds no role, so except lets them in.
    expect(app(Audience::class)->allows('except', ['staff']))->toBeTrue();

    signIn(siteUser([], 'member'));
    expect(app(Audience::class)->allows('except', ['staff']))->toBeTrue()
        ->and(app(Audience::class)->allows('except', ['staff', 'member']))->toBeFalse();

    signIn(siteUser(['email' => 'bo@example.com'], 'staff'));
    expect(app(Audience::class)->allows('except', ['staff']))->toBeFalse();
});

it('fails closed in except mode without valid roles', function () {
    expect(app(Audience::class)->allows('except'))->toBeFalse()
        ->and(app(Audience::class)->allows('except', []))->toBeFalse()
        ->and(app(Audience::class)->allows('except', ['staff', false]))->toBeFalse();

    signIn(siteUser());
    expect(app(Audience::class)->allows('except'))->toBeFalse();
});

it('fails closed on an unknown mode', function () {
    expect(app(Audience::class)->allows('admins'))->toBeFalse()
        ->and(app(Audience::class)->allows(''))->toBeFalse();

    signIn(siteUser([], 'admins'));
    expect(app(Audience::class)->allows('admins'))->toBeFalse();
});

it('renders the block for a single role, an array of roles, and no arguments', function () {
    audiencePage(<<<'BLADE'
        @restricted('premium')
            ALPHA
        @endrestricted
        @restricted(['premium', 'gold'])
            BETA
        @endrestricted
        @restricted()
            GAMMA
        @endrestricted
        BLADE);

    $this->get('/audience')->assertOk()->assertDontSee('ALPHA')->assertDontSee('BETA')->assertDontSee('GAMMA');

    signIn(siteUser([], 'member'));
    $this->get('/audience')->assertOk()->assertSee('GAMMA')->assertDontSee('ALPHA')->assertDontSee('BETA');

    signIn(siteUser(['email' => 'bo@example.com'], 'gold'));
    $this->get('/audience')->assertOk()->assertSee('BETA')->assertSee('GAMMA')->assertDontSee('ALPHA');

    signIn(siteUser(['email' => 'cy@example.com'], 'premium'));
    $this->get('/audience')->assertOk()->assertSee('ALPHA')->assertSee('BETA');
});

it('takes the mode and its roles explicitly', function () {
    audiencePage(<<<'BLADE'
        @restricted('guests', [])
            DELTA
        @endrestricted
        @restricted('except', ['staff'])
            EPSILON
        @endrestricted
        BLADE);

    $this->get('/audience')->assertOk()->assertSee('DELTA')->assertSee('EPSILON');

    signIn(siteUser([], 'member'));
    $this->get('/audience')->assertOk()->assertDontSee('DELTA')->assertSee('EPSILON');

    signIn(siteUser(['email' => 'bo@example.com'], 'staff'));
    $this->get('/audience')->assertOk()->assertDontSee('DELTA')->assertDontSee('EPSILON');
});

it('supports @else and @endrestricted', function () {
    audiencePage(<<<'BLADE'
        @restricted()
            MEMBERS-ONLY
        @else
            GUESTS-ONLY
        @endrestricted
        BLADE);

    $this->get('/audience')->assertOk()->assertSee('GUESTS-ONLY')->assertDontSee('MEMBERS-ONLY');

    signIn(siteUser());
    $this->get('/audience')->assertOk()->assertSee('MEMBERS-ONLY')->assertDontSee('GUESTS-ONLY');
});

it('distinguishes a role named guests from the guests mode', function () {
    audiencePage(<<<'BLADE'
        @restricted('guests', [])
            DELTA
        @endrestricted
        @restricted('guests')
            ZETA
        @endrestricted
        BLADE);

    // A guest: the mode lets them in; the single argument asks for a role they don't hold.
    $this->get('/audience')->assertOk()->assertSee('DELTA')->assertDontSee('ZETA');

    // A member whose role is literally named 'guests': the single string matches.
    signIn(siteUser([], 'guests'));
    $this->get('/audience')->assertOk()->assertDontSee('DELTA')->assertSee('ZETA');
});

it('shows nothing for an unknown mode or missing and invalid roles', function () {
    audiencePage(<<<'BLADE'
        @restricted('admins')
            ALPHA
        @endrestricted
        @restricted('roles')
            BETA
        @endrestricted
        @restricted('except')
            GAMMA
        @endrestricted
        @restricted('roles', ['premium', 42])
            DELTA
        @endrestricted
        BLADE);

    signIn(siteUser([], 'premium'));
    $this->get('/audience')->assertOk()
        ->assertDontSee('ALPHA')->assertDontSee('BETA')->assertDontSee('GAMMA')->assertDontSee('DELTA');
});

it('never keeps a page that asked who is looking, so no cache shares it between visitors', function () {
    config(['sunrice-cms.cache.pages' => true, 'sunrice-cms.cache.enabled' => true, 'responsecache.debug.enabled' => true]);
    Route::middleware(['web', CacheResponse::class])->get('/plain', fn (): string => 'PLAIN-PAGE');
    audiencePage(<<<'BLADE'
        @restricted()
            GAMMA
        @endrestricted
        BLADE, ['web', CacheResponse::class]);

    // A page that never asks who is looking is kept.
    $this->get('/plain')->assertOk()->assertHeader('X-Cache-Status', 'MISS');
    $this->get('/plain')->assertOk()->assertHeader('X-Cache-Status', 'HIT');

    // One whose rendering asked is never kept, for a guest...
    $this->get('/audience')->assertOk()->assertHeader('X-Cache-Status', 'MISS')->assertDontSee('GAMMA');
    $this->get('/audience')->assertOk()->assertHeader('X-Cache-Status', 'MISS')->assertDontSee('GAMMA');

    // ...or a member, who always gets a fresh page.
    signIn(siteUser());
    $this->get('/audience')->assertOk()->assertSee('GAMMA');
    expect($this->get('/audience')->headers->get('X-Cache-Status'))->not->toBe('HIT');
});
