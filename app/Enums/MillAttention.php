<?php

namespace App\Enums;

use Illuminate\Database\Eloquent\Builder;

/**
 * Reasons a mill needs an admin's attention: problems someone can act on, not just incomplete data.
 * One SQL condition per reason, shared by Mill::needsAttention() (the Mills table filter), the dashboard widget and
 * the By State statistics, so they always agree.
 *
 * The conditions read mills.* columns and don't depend on ApprovedScope: callers remove it (Invalid and Pending
 * mills are hidden from the public site, which is why they need attention).
 */
enum MillAttention: string
{
    /**
     * Approved, but no coordinates: geocoding failed and the import published it anyway.
     * No map pin, and not in searches by location (the API still returns it, with no geometry).
     */
    case NoLocation = 'no_location';

    /**
     * Approved with coordinates, but the address changed since and the lookup for the new one hasn't succeeded
     * (or never ran: approving a suggested address change doesn't queue one yet). The pin may be in the wrong place.
     */
    case StaleLocation = 'stale_location';

    /**
     * Invalid (or Error, which nothing sets today): GeocodeMill marks an imported mill Invalid when it has neither an
     * address nor coordinates. Hidden from the public site; the state's next full import deletes it.
     */
    case Invalid = 'invalid';

    /**
     * Approved without a county: still public, but missing from searches by county.
     */
    case NoCounty = 'no_county';

    /**
     * Pending and not part of an import that's still running: left over from a failed import (its last step, which
     * publishes the mills, never ran), or set to Pending by hand. Hidden from the public site.
     */
    case StuckPending = 'stuck_pending';

    public function label(): string
    {
        return match ($this) {
            self::NoLocation => 'Not on the map',
            self::StaleLocation => 'Map pin may be wrong',
            self::Invalid => 'Invalid',
            self::NoCounty => 'No county',
            self::StuckPending => 'Stuck in Pending',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::NoLocation => 'Published, but geocoding found no coordinates: no map pin, and left out of nearby searches.',
            self::StaleLocation => 'The address changed, but its new coordinates haven’t been found yet.',
            self::Invalid => 'Hidden. Imported with neither an address nor a map location.',
            self::NoCounty => 'Published, but missing from searches by county.',
            self::StuckPending => 'Hidden. Left over from a failed import, or set to Pending by hand.',
        };
    }

    /**
     * SQL that's true for a mill with this problem. Built from constants only: safe to put in raw SQL.
     */
    public function condition(): string
    {
        $approved = "mills.status = '".PublicationStatus::Approved->value."'";
        // hasLatLng() treats 0 as missing too
        $noCoordinates = '(mills.latitude IS NULL OR mills.longitude IS NULL OR mills.latitude = 0 OR mills.longitude = 0)';

        return match ($this) {
            self::NoLocation => "{$approved} AND {$noCoordinates}",
            self::StaleLocation => "{$approved} AND mills.needs_geocode = 1 AND NOT {$noCoordinates}",
            self::Invalid => "mills.status IN ('".PublicationStatus::Invalid->value."', '".PublicationStatus::Error->value."')",
            self::NoCounty => "{$approved} AND mills.county_id IS NULL",
            self::StuckPending => "mills.status = '".PublicationStatus::Pending->value."' AND NOT EXISTS ("
                .'SELECT 1 FROM imports WHERE imports.id = mills.import_id'
                ." AND imports.status IN ('".ImportStatus::Pending->value."', '".ImportStatus::Processing->value."'))",
        };
    }

    /**
     * SQL that's true for a mill with any of these problems.
     */
    public static function anyCondition(): string
    {
        return implode(' OR ', array_map(fn (self $reason): string => "({$reason->condition()})", self::cases()));
    }

    /**
     * How many of the query's mills have each problem, in one query. A mill can have several (an approved mill
     * with neither coordinates nor county counts in both).
     * The query must already be without ApprovedScope, or Invalid and Stuck in Pending always count 0.
     *
     * @return array<string, int> reason value => count, every reason present
     */
    public static function counts(Builder $mills): array
    {
        $selects = array_map(
            fn (self $reason): string => "SUM(CASE WHEN {$reason->condition()} THEN 1 ELSE 0 END) AS {$reason->value}",
            self::cases(),
        );

        $row = $mills->toBase()->selectRaw(implode(', ', $selects))->first();

        return collect(self::cases())
            ->mapWithKeys(fn (self $reason): array => [$reason->value => (int) ($row->{$reason->value} ?? 0)])
            ->all();
    }

    /**
     * @return array<string, string> value => label, for select filters
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $reason): array => [$reason->value => $reason->label()])->all();
    }
}
