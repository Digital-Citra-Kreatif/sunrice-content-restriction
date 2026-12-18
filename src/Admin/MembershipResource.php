<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;
use Sunrice\Account\Settings\AccountSettings;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Resources\Forms\BelongsToSelect;
use Sunrice\Admin\Resources\Forms\DatePicker;
use Sunrice\Admin\Resources\Forms\Form;
use Sunrice\Admin\Resources\Forms\Section;
use Sunrice\Admin\Resources\Forms\Select;
use Sunrice\Admin\Resources\Resource;
use Sunrice\Admin\Resources\Tables\Action;
use Sunrice\Admin\Resources\Tables\Column;
use Sunrice\Admin\Resources\Tables\Filter;
use Sunrice\Admin\Resources\Tables\Table;
use Sunrice\ContentRestriction\Models\Membership;

/**
 * Administration → Memberships: time-limited grants of a site role (a
 * membership level) to an account, behind `content-restriction.memberships.view`,
 * `.create`, `.update` and `.delete`. A grant names a role for restricted
 * content only (Restrictions::visitorRoles() merges the active ones in):
 * it never changes the account's actual roles, and the levels offered never
 * include a role that opens the admin.
 */
final class MembershipResource extends Resource
{
    public static function model(): string
    {
        return Membership::class;
    }

    public static function key(): string
    {
        return 'memberships';
    }

    public static function label(): string
    {
        return 'Memberships';
    }

    public static function singularLabel(): string
    {
        return 'Membership';
    }

    public static function navigationGroup(): string
    {
        return 'Administration';
    }

    public static function navigationIcon(): string
    {
        return 'star';
    }

    public static function navigationSort(): int
    {
        return 902;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('Membership')
                ->description('A grant of a site role for restricted content, until it expires or is revoked. It never changes the account\'s actual roles, and no level opens the admin.')
                ->columns(2)
                ->schema([
                    BelongsToSelect::make('account')->label('Account')->span(2)
                        ->title(fn (Model $user): string => self::accountName($user))
                        ->searchColumns('name', 'email')
                        ->required(),
                    Select::make('role')->label('Level')->searchable()
                        ->options(fn (): array => self::levelOptions())
                        ->required()
                        ->help('The site roles a grant may name. A role that opens the admin is never offered.'),
                    DatePicker::make('expires_at')->label('Expires at')->withTime()
                        ->help('Empty: no expiry. At the moment itself the grant stops counting; nothing has to run.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Column::make('account')->label('Account')
                    ->state(fn (Model $grant): string => $grant instanceof Membership ? self::accountName($grant->account) : ''),
                Column::make('role')->label('Level')->badge()->sortable(),
                Column::make('expires_at')->label('Expires')->date('j M Y H:i')->sortable(),
                Column::make('status')->label('Status')
                    ->state(fn (Model $grant): string => $grant instanceof Membership ? self::status($grant) : ''),
                Column::make('created_at')->label('Created')->date()->sortable(),
            ])
            ->filters([
                Filter::make('role')->label('Level')->options(fn (): array => self::levelOptions())
                    ->query(fn (Builder $query, string $role) => $query->where('role', $role)),
                Filter::make('status')->options(['active' => 'Active', 'expired' => 'Expired', 'revoked' => 'Revoked'])
                    ->query(fn (Builder $query, string $status) => match ($status) {
                        'active' => $query->whereNull('revoked_at')->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now())),
                        'expired' => $query->whereNull('revoked_at')->whereNotNull('expires_at')->where('expires_at', '<=', now()),
                        'revoked' => $query->whereNotNull('revoked_at'),
                        default => $query,
                    }),
            ])
            ->actions([
                Action::make('revoke')->label('Revoke')
                    ->confirm('Revoke this membership? The account loses the level at once, whatever the expiry says.')
                    ->visible(fn (Model $grant): bool => $grant instanceof Membership && $grant->revoked_at === null)
                    ->handle(function (Model $grant): string {
                        if ($grant instanceof Membership) {
                            $grant->forceFill(['revoked_at' => now()])->save();
                        }

                        return 'Membership revoked.';
                    }),
            ])
            ->defaultSort('-created_at');
    }

    /** A record's name in headings and messages: the account and the level. */
    public static function title(Model $record): string
    {
        if (! $record instanceof Membership) {
            return parent::title($record);
        }

        return self::accountName($record->account).' · '.$record->role;
    }

    /**
     * The membership levels a grant may name: the panel guard's roles that
     * don't open the admin, by name.
     *
     * @return array<string, string>
     */
    public static function levelOptions(): array
    {
        $options = [];
        $staff = array_keys(AccountSettings::staffRoles());
        foreach (Role::query()->where('guard_name', app(Panel::class)->getGuard())->whereNotIn('name', $staff)->orderBy('name')->pluck('name')->all() as $name) {
            if (is_string($name)) {
                $options[$name] = $name;
            }
        }

        return $options;
    }

    /** How an account is named in the picker, the list and messages. */
    private static function accountName(mixed $account): string
    {
        if (! $account instanceof Model) {
            return '—';
        }
        $name = $account->getAttribute('name');
        $email = $account->getAttribute('email');

        return trim((is_string($name) ? $name : '').' ('.(is_string($email) ? $email : '').')', ' ()');
    }

    private static function status(Membership $grant): string
    {
        if ($grant->revoked_at !== null) {
            return 'Revoked';
        }

        return $grant->expires_at !== null && ! $grant->expires_at->isFuture() ? 'Expired' : 'Active';
    }
}
