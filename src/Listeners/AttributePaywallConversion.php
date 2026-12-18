<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Listeners;

use Sunrice\Account\Events\Registered;
use Sunrice\Account\Events\SignedIn;
use Sunrice\ContentRestriction\Analytics\PaywallAnalytics;

/**
 * A successful site sign-in or registration, attributed to a recent
 * paywall impression through the session marker PaywallAnalytics left.
 */
final class AttributePaywallConversion
{
    public function handle(SignedIn|Registered $event): void
    {
        $analytics = app(PaywallAnalytics::class);
        if ($event instanceof Registered) {
            $analytics->registered();
        } else {
            $analytics->signedIn($event->method);
        }
    }
}
