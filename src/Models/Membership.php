<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Auth\Users;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Admin\Panel;
use Sunrice\ContentRestriction\Restrictions;

/**
 * A time-limited grant of a site role (a membership level) to an account,
 * managed in Administration → Memberships. It names a role for content
 * access only: Restrictions::visitorRoles() merges the active grants' names
 * into what a rule or an audience block asks about. The account's actual
 * roles are never touched, and no level opens the admin.
 *
 * A grant counts while it is not revoked and not expired. The expiry is
 * exact: at its moment the grant stops counting, read at each request, so
 * nothing (no cron) has to notice it.
 *
 * @property int $id
 * @property int $account_id
 * @property string $role the membership level: an existing site role's name
 * @property Carbon|null $expires_at null: no expiry
 * @property Carbon|null $revoked_at
 */
final class Membership extends Model
{
    protected $table = 'content_memberships';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['account_id' => 'integer', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::saving(function (self $grant): void {
            if ($grant->isDirty('role')) {
                $grant->setAttribute('role_id', Role::findByName($grant->role, app(Panel::class)->getGuard())->getKey());
            }
        });
        // A grant changed: read roles again, and the site's caches start over,
        // as after Settings → Restricted content or an Access card.
        self::saved(fn () => app(Restrictions::class)->changed());
        self::deleted(fn () => app(Restrictions::class)->changed());
    }

    /** @return BelongsTo<Model&Authenticatable, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Users::model(), 'account_id');
    }

    /**
     * Grants that count now: not revoked, and not expired (expires_at null:
     * no expiry; otherwise strictly after now).
     *
     * @param  Builder<Membership>  $query
     * @return Builder<Membership>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** Whether this grant counts now. */
    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * The role names of an account's active grants, sorted.
     *
     * @return list<string>
     */
    public static function activeRoleNames(int|string $accountId): array
    {
        $names = self::query()->active()->where('account_id', $accountId)
            ->whereExists(Role::query()->selectRaw('1')
                ->whereColumn('id', 'content_memberships.role_id')
                ->whereColumn('name', 'content_memberships.role')
                ->where('guard_name', app(Panel::class)->getGuard())
                ->whereNotIn('name', array_keys(AccountSettings::staffRoles()))->toBase())
            ->orderBy('role')->pluck('role')->all();

        return array_values(array_filter($names, is_string(...)));
    }
}
