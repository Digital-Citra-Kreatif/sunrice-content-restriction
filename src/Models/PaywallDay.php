<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One day's aggregated paywall counts, written by PaywallAnalytics when
 * Settings → Restricted content turns them on: how often guests were
 * shown the paywall, and how many sign-ins and registrations followed.
 * No visitor, identifier or address is stored.
 *
 * @property int $id
 * @property string $day the date (Y-m-d)
 * @property int $impressions
 * @property int $signins
 * @property int $registrations
 */
final class PaywallDay extends Model
{
    protected $table = 'content_paywall_days';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['impressions' => 'integer', 'signins' => 'integer', 'registrations' => 'integer'];
    }
}
