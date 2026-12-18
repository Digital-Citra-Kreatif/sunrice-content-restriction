<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Admin;

use DateTimeInterface;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;
use Sunrice\Admin\Resources\Forms\Form;
use Sunrice\Admin\Resources\Resource;
use Sunrice\Admin\Resources\Tables\Column;
use Sunrice\Admin\Resources\Tables\Table;
use Sunrice\ContentRestriction\Models\PaywallDay;
use Sunrice\ContentRestriction\Settings\RestrictionSettings;

/**
 * Administration → Paywall report: the aggregated daily counts
 * PaywallAnalytics writes when Settings → Restricted content → Paywall
 * analytics is on — impressions, sign-ins and registrations per day, no
 * visitor, identifier or address. Read-only: the counts are written by
 * the site, not edited here. Behind `content-restriction.paywall.view`;
 * hidden while the setting is off.
 */
final class PaywallResource extends Resource
{
    protected static string $model = PaywallDay::class;

    public static function key(): string
    {
        return 'paywall';
    }

    public static function label(): string
    {
        return 'Paywall report';
    }

    public static function singularLabel(): string
    {
        return 'Paywall day';
    }

    public static function navigationGroup(): string
    {
        return 'Administration';
    }

    public static function navigationIcon(): string
    {
        return 'trending-up';
    }

    public static function navigationSort(): int
    {
        return 902;
    }

    public static function form(Form $form): Form
    {
        // Read-only: can() refuses create and update, so no form is shown.
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Column::make('day')->label('Day')->date()->sortable(),
            Column::make('impressions')->label('Impressions')->sortable(),
            Column::make('signins')->label('Sign-ins')->sortable(),
            Column::make('registrations')->label('Registrations')->sortable(),
        ])->defaultSort('-day');
    }

    public static function title(Model $record): string
    {
        $day = $record->getAttribute('day');

        return $day instanceof DateTimeInterface ? $day->format('Y-m-d') : (is_string($day) ? $day : '');
    }

    public static function can(Authorizable $user, string $ability, ?Model $record = null): bool
    {
        // The counts are written by the site; the report is hidden while analytics is off.
        return ! in_array($ability, ['create', 'update', 'delete', 'export'], true)
            && ($ability !== 'view' || app(RestrictionSettings::class)->analytics);
    }
}
