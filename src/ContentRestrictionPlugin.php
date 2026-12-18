<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction;

use Illuminate\Support\Facades\Route;
use Sunrice\Account\AccountPlugin;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Navigation\NavigationItem;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Permissions\Permission;
use Sunrice\Cms\CmsPlugin;
use Sunrice\ContentRestriction\Admin\MembershipResource;
use Sunrice\ContentRestriction\Admin\PaywallResource;
use Sunrice\ContentRestriction\Http\Controllers\Admin\ProtectedFilesController;
use Sunrice\ContentRestriction\Settings\RestrictionSettings;

/**
 * Members-only content, added to the panel after accounts in the app's
 * panel provider:
 *
 *     $panel->plugin(CmsPlugin::make())->plugin(AccountPlugin::make())->plugin(ContentRestrictionPlugin::make());
 *
 * Adds restriction settings, entry and term access controls, memberships,
 * protected files, the optional paywall report and developer documentation.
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
        $panel->permissions(
            Permission::make('content-restriction.files.view', 'View protected files', 'Content restriction'),
            Permission::make('content-restriction.files.create', 'Upload protected files', 'Content restriction'),
            Permission::make('content-restriction.files.delete', 'Delete protected files', 'Content restriction'),
        );
        $panel->navigation(
            NavigationItem::make('content-restriction-files')->label('Protected files')->url('content-restriction/files')
                ->icon('lock')->group('Content')->sort(60)->permission('content-restriction.files.view'),
        );
        // The Protected files page, under the panel's path and sign-in, each
        // route behind its permission. Linked from Settings → Restricted content.
        $panel->routes(function (): void {
            Route::prefix('content-restriction/files')->name('content-restriction.files.')->group(function (): void {
                Route::get('', [ProtectedFilesController::class, 'index'])->name('index')->middleware('can:content-restriction.files.view');
                Route::post('', [ProtectedFilesController::class, 'store'])->name('store')->middleware('can:content-restriction.files.create');
                Route::delete('{file}', [ProtectedFilesController::class, 'destroy'])->name('destroy')->middleware('can:content-restriction.files.delete');
            });
        });
        // Administration → Paywall report, behind content-restriction.paywall.view (hidden while analytics is off).
        $panel->resources(PaywallResource::class);
        $panel->docs('Restricted content', dirname(__DIR__).'/docs');
    }
}
