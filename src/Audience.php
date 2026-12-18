<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction;

use Sunrice\Cms\Site\PageCache;

/**
 * Who a part of a template is for: the `@restricted` Blade directive and
 * plugins' own templates ask it about the visitor, by mode and, for
 * `roles` and `except`, by role name. The visitor's roles are
 * Restrictions' (read once per request). Anything unknown, missing or
 * invalid fails closed: the part is not shown. A page whose rendering
 * asked who is looking is never kept in the whole-page cache
 * (PageCache::dontKeep()), so no cache gives one visitor's page to
 * another.
 *
 * In a template, with @else and @endrestricted: @restricted('premium')
 * shows the part to the holders of that role, @restricted(['premium',
 * 'gold']) to the holders of any of them, @restricted() to any
 * signed-in account (members), @restricted('guests', []) to guests
 * only, and @restricted('except', ['staff']) to everyone but staff.
 *
 * @api
 */
final class Audience
{
    /**
     * Whether the visitor may see what the mode guards. `roles`: signed in
     * and holding any of the roles. `except`: everyone, guests included,
     * but the holders of any of the roles. Missing or invalid roles in
     * `roles` and `except`, and any other mode, fail closed.
     *
     * @param  array<mixed>  $roles
     */
    public function allows(string $mode, array $roles = []): bool
    {
        if ($mode !== 'everyone') {
            // The answer depends on who is looking: this page is never kept in the whole-page cache.
            app(PageCache::class)->dontKeep();
        }

        $visitor = app(Restrictions::class)->visitorRoles();

        return match ($mode) {
            'everyone' => true,
            'guests' => $visitor === null,
            'members' => $visitor !== null,
            'roles' => $this->holdsAny($visitor, $roles),
            'except' => $this->holdsNone($visitor, $roles),
            default => false,
        };
    }

    /**
     * The @restricted directive's arguments, as Blade passes them to the
     * condition. No arguments (`@restricted()`): members. One string: a
     * single role, including a role named after a mode. One array:
     * `roles` with those roles. A mode and an array: explicit. Anything
     * else fails closed.
     */
    public function allowsDirective(mixed ...$args): bool
    {
        return match (count($args)) {
            0 => $this->allows('members'),
            1 => $this->allowsOne($args[0]),
            2 => is_string($args[0]) && is_array($args[1]) ? $this->allows($args[0], $args[1]) : false,
            default => false,
        };
    }

    private function allowsOne(mixed $arg): bool
    {
        if (is_array($arg)) {
            return $this->allows('roles', $arg);
        }
        if (! is_string($arg) || $arg === '') {
            return false;
        }

        return $this->allows('roles', [$arg]);
    }

    /**
     * Signed in and holding any of the roles; a guest holds none. Missing
     * or invalid roles fail closed.
     *
     * @param  list<string>|null  $visitor
     * @param  array<mixed>  $roles
     */
    private function holdsAny(?array $visitor, array $roles): bool
    {
        $names = $this->roleNames($roles);

        return $visitor !== null && $names !== null && array_intersect($names, $visitor) !== [];
    }

    /**
     * Everyone but the holders of any of the roles: a guest, holding no
     * role, is let in. Missing or invalid roles fail closed.
     *
     * @param  list<string>|null  $visitor
     * @param  array<mixed>  $roles
     */
    private function holdsNone(?array $visitor, array $roles): bool
    {
        $names = $this->roleNames($roles);
        if ($names === null) {
            return false;
        }

        return $visitor === null || array_intersect($names, $visitor) === [];
    }

    /**
     * The role names, or null when they are missing or invalid (fail closed).
     *
     * @param  array<mixed>  $roles
     * @return list<string>|null
     */
    private function roleNames(array $roles): ?array
    {
        if ($roles === []) {
            return null;
        }
        $names = [];
        foreach ($roles as $role) {
            if (! is_string($role) || $role === '') {
                return null;
            }
            $names[] = $role;
        }

        return $names;
    }
}
