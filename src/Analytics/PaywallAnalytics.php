<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Analytics;

use Illuminate\Database\QueryException;
use Illuminate\Routing\Events\ResponsePrepared;
use Sunrice\Cms\Site\Page;
use Sunrice\ContentRestriction\Models\PaywallDay;
use Sunrice\ContentRestriction\Settings\RestrictionSettings;

/**
 * Opt-in paywall analytics (Settings → Restricted content → Paywall
 * analytics, off by default): aggregated daily counts of the paywall
 * impressions guests get and of the sign-ins and registrations that
 * follow. No visitor, identifier or address is stored, only the day's
 * totals in `content_paywall_days`.
 *
 * An impression is one HTML page request (GET) in which a guest is
 * stopped by the paywall: shown the
 * message (with or without a public preview), or shown an inline paywall
 * prompt. Bots, prefetches, HEAD and ajax requests, and editors'
 * previews are not counted, and one request counts once.
 *
 * A conversion is attributed through a short-lived session marker the
 * impression leaves (a timestamp, nothing about the visitor): a
 * successful site sign-in or registration within self::MARKER_TTL
 * seconds counts once, and the marker is then cleared, so a
 * registration (which fires Registered and then SignedIn) counts once.
 *
 * @internal
 */
final class PaywallAnalytics
{
    /** The session key of the impression marker: the time it was set. */
    public const MARKER = 'content-restriction.paywall-seen';

    /** How long after an impression a sign-in or registration is still attributed to it. */
    public const MARKER_TTL = 1800;

    /** Request attribute set once an impression was counted, so one request counts once. */
    private const COUNTED = 'content-restriction.paywall-counted';

    /** User agents of crawlers and other automated clients, never counted. */
    private const BOT = '/bot|crawler|spider|slurp|archiver|curl|wget|httpclient|python-requests|headless|preview/i';

    public function enabled(): bool
    {
        return app(RestrictionSettings::class)->analytics;
    }

    /** Counts one impression for this request, when it is a guest's HTML page request that shows the paywall. */
    public function impression(ResponsePrepared $event): void
    {
        if ($event->response->getStatusCode() !== 200 || ! str_starts_with((string) $event->response->headers->get('Content-Type'), 'text/html') ||
            ! str_contains((string) $event->response->getContent(), 'data-paywall-impression')) {
            return;
        }
        $request = request();
        if (! $this->enabled() || $request->attributes->get(self::COUNTED) === true) {
            return;
        }
        if (! $request->isMethod('GET') || $request->prefetch() || $request->ajax() || $request->expectsJson() || self::isBot($request->userAgent())) {
            return;
        }
        $page = Page::current();
        if ($page !== null && ($page->preview || $page->draft)) {
            return;
        }
        $request->attributes->set(self::COUNTED, true);
        if (! $this->bump('impressions')) {
            return;
        }
        if ($request->hasSession()) {
            // The marker makes the lazy session needed, so the visitor's next request carries it.
            $request->session()->put(self::MARKER, now()->getTimestamp());
        }
    }

    /** Attributes a successful site sign-in to a recent impression, once. */
    public function signedIn(string $method): void
    {
        // A registration fires Registered and then SignedIn ('registration'): counted once, as a registration.
        if ($method === 'registration') {
            return;
        }
        $this->convert('signins');
    }

    /** Attributes a successful site registration to a recent impression, once. */
    public function registered(): void
    {
        $this->convert('registrations');
    }

    private function convert(string $column): void
    {
        $request = request();
        if (! $this->enabled() || ! $request->hasSession()) {
            return;
        }
        $session = $request->session();
        $seen = $session->get(self::MARKER);
        $session->forget(self::MARKER);
        if (! is_int($seen) || now()->getTimestamp() - $seen > self::MARKER_TTL) {
            return;
        }
        $this->bump($column);
    }

    private function bump(string $column): bool
    {
        $day = now()->toDateString();
        try {
            PaywallDay::query()->firstOrCreate(['day' => $day]);
            PaywallDay::query()->where('day', $day)->increment($column);

            return true;
        } catch (QueryException $error) {
            report($error);

            return false;
        }
    }

    private static function isBot(?string $userAgent): bool
    {
        return $userAgent !== null && preg_match(self::BOT, $userAgent) === 1;
    }
}
