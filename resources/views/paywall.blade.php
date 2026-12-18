@include('content-restriction::push-styles')
@php($copy = app(\Sunrice\ContentRestriction\Settings\RestrictionSettings::class))
<div class="content-paywall {{ $inline ? 'content-paywall--inline' : 'content-paywall--page' }}">
    <div class="content-paywall__divider" aria-hidden="true">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
            <rect x="4" y="10" width="16" height="11" rx="2.5"/>
            <path d="M7.5 10V7a4.5 4.5 0 0 1 9 0v3M12 14.5v2"/>
        </svg>
    </div>
    @if ($signedIn)
        <strong class="content-paywall__heading">{{ __('content-restriction::restriction.denied_heading') }}</strong>
        <div class="content-paywall__message">{{ trim($copy->deniedMessage) !== '' ? $copy->deniedMessage : __('content-restriction::restriction.no_access') }}</div>
    @else
        <strong class="content-paywall__heading">{{ trim($copy->guestHeading) !== '' ? $copy->guestHeading : __('content-restriction::restriction.continue_reading') }}</strong>
        <div class="content-paywall__message">{{ trim($copy->guestMessage) !== '' ? $copy->guestMessage : __('content-restriction::restriction.sign_in_to_read') }}</div>
        <div class="content-paywall__actions" @if ($copy->analytics && ! $signedIn) data-paywall-impression @endif>
            <a class="content-paywall__action content-paywall__primary" href="{{ $signInUrl }}">{{ trim($copy->signInLabel) !== '' ? $copy->signInLabel : __('content-restriction::restriction.sign_in') }}</a>
            @if ($registerUrl)
                <a class="content-paywall__action content-paywall__secondary" href="{{ $registerUrl }}">{{ trim($copy->registerLabel) !== '' ? $copy->registerLabel : __('content-restriction::restriction.register') }}</a>
            @endif
        </div>
    @endif
</div>
