<style nonce="{{ cms_nonce() }}" data-content-paywall>
    @if ($colors = app(\Sunrice\ContentRestriction\Settings\RestrictionSettings::class)->buttonColors())
    .content-paywall {
        --paywall-accent: {{ $colors['background'] }};
        --paywall-on-accent: {{ $colors['foreground'] }};
    }
    @endif
    .content-restricted {
        box-sizing: border-box;
        max-inline-size: var(--paywall-width, 43rem);
        margin-inline: auto;
        padding: clamp(2rem, 6vw, 4.5rem) 1.25rem;
        overflow-wrap: anywhere;
    }
    .content-restricted__title {
        margin: 0;
        font-size: clamp(1.875rem, 4vw, 3rem);
        line-height: 1.14;
        letter-spacing: -.035em;
        text-wrap: balance;
    }
    .content-restricted__preview { margin: 1.15em 0 0; font-size: 1.125rem; line-height: 1.7; }
    .content-paywall {
        clear: both;
        margin-block-start: 2rem;
        text-align: center;
        font: inherit;
        overflow-wrap: anywhere;
    }
    .content-paywall__divider { display: flex; align-items: center; gap: 1rem; margin-block-end: 1rem; }
    .content-paywall__divider::before, .content-paywall__divider::after {
        content: "";
        flex: 1;
        border-block-start: 1px solid var(--paywall-line, color-mix(in srgb, currentColor 22%, transparent));
    }
    .content-paywall__heading { display: block; font-size: 1.375rem; line-height: 1.3; font-weight: 700; }
    .content-paywall__message { margin: .45rem auto 0; max-inline-size: 48ch; font-size: 1rem; line-height: 1.55; }
    .content-paywall__actions { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: center; margin-block-start: 1.25rem; }
    .content-paywall .content-paywall__action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        box-sizing: border-box;
        min-block-size: 46px;
        max-inline-size: 100%;
        padding: .7rem 1.5rem;
        font-size: 1rem;
        font-weight: 600;
        line-height: 1.35;
        text-decoration: none;
        border: 1px solid transparent;
        border-radius: var(--paywall-radius, .5rem);
    }
    .content-paywall .content-paywall__action.content-paywall__primary {
        background: var(--paywall-accent, var(--account-accent, #202725));
        color: var(--paywall-on-accent, var(--account-on-accent, #fff));
    }
    .content-paywall .content-paywall__secondary { color: inherit; border-color: var(--paywall-line, color-mix(in srgb, currentColor 40%, transparent)); }
    .content-paywall .content-paywall__action:hover { text-decoration: underline; text-underline-offset: .2em; }
    .content-paywall .content-paywall__action:focus-visible { outline: 2px solid var(--paywall-focus, Highlight); outline-offset: 3px; }
    @media (max-width: 30rem) {
        .content-paywall .content-paywall__action { flex: 1 0 100%; }
        .content-paywall--inline { padding-inline: 1rem; }
    }
</style>
