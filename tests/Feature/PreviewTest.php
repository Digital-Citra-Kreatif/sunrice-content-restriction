<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;
use Sunrice\Cms\Actions\Entries\CreateEntry;
use Sunrice\Cms\Actions\Entries\PublishEntry;
use Sunrice\Cms\Content;
use Sunrice\Cms\Models\Blueprint;
use Sunrice\Cms\Models\Collection;
use Sunrice\ContentRestriction\Editor\AccessCard;
use Sunrice\ContentRestriction\Site\Preview;

beforeEach(function () {
    site();
    Blueprint::query()->where('handle', 'post')->firstOrFail()->update(['fields' => [['handle' => 'body', 'type' => 'rich_text'], ['handle' => 'intro', 'type' => 'text']]]);
    $blog = Collection::query()->where('handle', 'blog')->firstOrFail();
    $this->story = app(PublishEntry::class)->handle(app(CreateEntry::class)->handle($blog, ['title' => 'Story', 'data' => [
        'intro' => 'Special excerpt',
        'body' => '<p>One two three</p><section data-audience="roles" data-roles="[&quot;premium&quot;]"><p>Goldtext</p></section><section data-audience="guests"><p>Guesttext</p></section><p>four five</p><hr data-paywall="1"><p>Membertext</p>',
    ]]));
    $this->key = 'c'.$blog->id.': ';
});

it('delivers only matching blocks and member suffixes to page and data consumers', function () {
    $story = $this->story;
    expect($story->values()['body'])->toContain('Guesttext', 'content-paywall', __('content-restriction::restriction.continue_reading'))->not->toContain('Goldtext', 'Membertext', 'data-audience')
        ->and(json_encode($story->toData(['body'])))->not->toContain('Membertext', 'Goldtext')
        ->and($story->search_text)->toContain('One')->not->toContain('Membertext', 'Goldtext', 'Guesttext');
    signIn(siteUser([], 'premium'));
    expect($story->values()['body'])->toContain('Goldtext', 'Membertext')->not->toContain('Guesttext', 'content-paywall', __('content-restriction::restriction.continue_reading'));
});

it('shows only the configured public excerpt', function ($setting, $visible, $hidden) {
    restrictions(['collections' => ['blog'], 'teasers' => ['blog'], 'previews' => $this->key.$setting]);
    $this->get('/blog/story')->assertOk()->assertSee($visible)->assertDontSee($hidden)->assertDontSee('Goldtext')->assertDontSee('Guesttext')->assertDontSee('Membertext');
    expect(json_encode($this->story->toData(['body', 'intro'])))->not->toContain('Membertext', 'Special excerpt', 'Goldtext');
})->with([['1 paragraph', 'One two three', 'four five'], ['2 words', 'One two', 'three'], ['20%', 'One', 'two three'], ['manual intro', 'Special excerpt', 'One two'], ['divider', 'four five', 'Membertext']]);

it('allows an entry to replace or disable the inherited preview without changing access', function () {
    restrictions(['collections' => ['blog'], 'previews' => $this->key.'2 words']);
    $editor = siteUser();
    AccessCard::make()->store($this->story->entry, ['access' => 'default', 'preview' => 'manual', 'excerpt' => '<b>Test</b>'], $editor);
    $this->get('/blog/story')->assertOk()->assertSee('<b>Test</b>')->assertDontSee('One two');
    AccessCard::make()->store($this->story->entry, ['access' => 'default', 'preview' => 'none'], $editor);
    $this->get('/blog/story')->assertRedirect();
});

it('keeps title teasers but excludes denied search matches for template queries', function () {
    restrictions(['collections' => ['blog'], 'teasers' => ['blog'], 'previews' => $this->key.'1 paragraph']);
    expect(Content::entries('blog')->count())->toBe(1)
        ->and(Content::entries('blog')->search('Special')->count())->toBe(0);
    signIn(siteUser());
    expect(Content::entries('blog')->search('Special')->count())->toBe(1);
});

it('keeps audiences separate on a cached site', function () {
    config(['sunrice-cms.cache.pages' => true, 'sunrice-cms.cache.enabled' => true, 'responsecache.debug.enabled' => true]);
    Route::middleware(['web', CacheResponse::class])->get('/story-audience', fn () => $this->story->values()['body']);
    $this->get('/story-audience')->assertOk()->assertSee('Guesttext')->assertDontSee('Goldtext')->assertDontSee('Membertext');
    signIn(siteUser([], 'premium'));
    $this->get('/story-audience')->assertOk()->assertSee('Goldtext')->assertSee('Membertext')->assertDontSee('Guesttext');
});

it('keeps nested roles inside a members-only block', function () {
    $data = $this->story->data;
    $data['body'] = '<section data-audience="members"><p>Membertext</p><section data-audience="roles" data-roles="[&quot;premium&quot;]"><p>Goldtext</p></section></section>';
    $this->story->data = $data;
    expect($this->story->values()['body'])->not->toContain('Membertext', 'Goldtext');
    signIn(siteUser());
    expect($this->story->values()['body'])->toContain('Membertext')->not->toContain('Goldtext');
});

it('does not reveal the body when a requested divider or a source is missing', function () {
    $this->story->data = ['body' => '<p>No boundary</p>'];
    foreach (['divider', '20% missing', 'manual intro'] as $setting) {
        restrictions(['collections' => ['blog'], 'previews' => $this->key.$setting]);
        expect(Preview::paragraphs($this->story))->toBe([]);
    }
});

it('counts characters for an unspaced CJK preview', function () {
    $this->story->data = ['body' => '<p>一二三四五六七八九十</p>'];
    restrictions(['collections' => ['blog'], 'previews' => $this->key.'20%']);
    expect(Preview::paragraphs($this->story))->toBe(['一二']);
});
