<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction;

use Sunrice\Account\AccountPlugin;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Panel;
use Sunrice\Cms\CmsPlugin;
use Sunrice\ContentRestriction\Admin\MembershipResource;
use Sunrice\ContentRestriction\Settings\RestrictionSettings;

/**
 * Members-only content, added to the panel after accounts in the app's
 * panel provider:
 *
 *     $panel->plugin(CmsPlugin::make())->plugin(AccountPlugin::make())->plugin(ContentRestrictionPlugin::make());
 *
 * Adds Settings → Restricted content (behind
 * `content-restriction.settings.restrictions`), the Access card of the
 * entry and term editors, Administration → Memberships (time-limited
 * grants of a site role, behind `content-restriction.memberships.view`,
 * `.create`, `.update` and `.delete`), and the developer docs.
 */
final class ContentRestrictionPlugin extends BasePlugin
{
    public const ID = 'content-restriction';

    public function id(): string
    {
        return self::ID;
    }

    /** @return list<string> */
    public function requires(): array
    {
        return [CmsPlugin::ID, AccountPlugin::ID];
    }

    public function register(Panel $panel): void
    {
        $panel->share('sunriceAudienceRoles', fn () => request()->user($panel->getGuard())?->can(Panel::ACCESS) ? array_map(strval(...), array_keys(RestrictionSettings::roleOptions())) : null);
        $panel->settings(RestrictionSettings::class);
        $panel->resources(MembershipResource::class);
        $panel->docs('Restricted content', dirname(__DIR__).'/docs');
    }
}
