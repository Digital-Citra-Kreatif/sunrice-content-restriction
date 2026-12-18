@if (config('content-restriction.styles', true))
    @pushOnce('head', 'content-restriction-paywall')
        @include('content-restriction::styles')
    @endPushOnce
@endif
