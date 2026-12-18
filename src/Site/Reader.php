<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Site;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;
use Sunrice\Account\Account;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Cms\Site\ContentAudience;
use Sunrice\Cms\Site\PageCache;
use Sunrice\ContentRestriction\Audience;
use Sunrice\ContentRestriction\Restrictions;

/** @internal */
final class Reader implements ContentAudience
{
    public function allows(string $mode, array $roles): bool
    {
        app(PageCache::class)->dontKeep();

        return app(Audience::class)->allows($mode, $roles);
    }

    public function prompt(): string
    {
        $account = app(Account::class);
        $url = $account->signInUrl();
        $join = $account->settings()->registration && Route::has('sunrice.account.register') ? ' <a href="'.e($account->registerUrl()).'">'.e(__('content-restriction::restriction.register')).'</a>' : '';

        return '<p class="content-paywall"><a href="'.e($url).'">'.e(__('content-restriction::restriction.continue_reading')).'</a>'.$join.'</p>';
    }

    public function fields(EntryTranslation $entry, array $data): array
    {
        $access = app(Restrictions::class);

        return $access->allows($access->forEntry($entry->entry)) ? $data : [];
    }

    public function search(Builder $query): void
    {
        app(Restrictions::class)->hide($query, false, true);
    }
}
