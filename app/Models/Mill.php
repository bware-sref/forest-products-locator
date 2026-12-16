<?php

namespace App\Models;

use App\Enums\ImportSourceType;
use App\Enums\MillAttention;
use App\Enums\MillRawImportStatus;
use App\Enums\PublicationStatus;
use App\Helpers\Geo;
use App\Jobs\GeocodeMill;
use App\Models\Concerns\HasCoordinates;
use App\Models\Scopes\ApprovedScope;
use Carbon\Carbon;
use Closure;
use Database\Factories\MillFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\hasMany;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Sitemap\Contracts\Sitemapable;
use Spatie\Sitemap\Tags\Url;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Tag scoping method to prevent false positive syntax errors.
 *
 * @method static Builder pending()
 *
 * TypeScript attribute marks data objects for transformation to TypeScript type for front-end
 *
 * @mixin IdeHelperMill
 */
#[TypeScript]
#[ScopedBy([ApprovedScope::class])]
class Mill extends Model implements Sitemapable
{
    use Concerns\AuditsChanges;
    use HasCoordinates;

    /** @use HasFactory<MillFactory> */
    use HasFactory;

    /**
     * These model attributes are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'match_id',
        'mill_id',
        'mill_name',
        'latitude',
        'longitude',
        'year',
        'physical_address',
        'physical_city',
        // need to rename county to prevent conflict with relationship field
        'county_name',
        'physical_state',
        'physical_zip',
        'mailing_address',
        'mailing_city',
        'mailing_state',
        'mailing_zip',
        'telephone',
        'fax',
        'type',
        'species',
        'email',
        'web_site',
        'size',
        'modification_date',

        // foreign keys
        'state_id',
        'county_id',
        // more foreign keys!
        'mailing_state_id',
        'mailing_county_id',
        // even more foreign keys!
        'import_id',
        'user_id',

        /**
         * raw address fields to preserve pre-normalized addresses
         */
        'raw_physical_address',
        'raw_mailing_address',

        /**
         * new fields to handle user submitted mills
         * I think we're moving these to another table, mill_edits maybe?
         */
        'status',
        'submitter_email',
        'submitter_ip',
        'approve_hash',
        'reject_hash',
        'reviewed_at',

        /**
         * Fields added for ArcGis imports
         */
        'mill_raw_import_id',
        'contact_name',
        'contact_title',
        'telephone_2',
        'email_2',
        'extended_attributes',
        'needs_geocode',
    ];

    /**
     * Keys correspond to spreadsheet headings
     * Values are DB column names
     * zOMG, this is too specific.
     * Also, we nixed match_id and mill_id because they're only meaningful in our system.
     * And lastly, I think county => county_name is the only deviation from actual DB field names.
     */
    public const array IMPORT_COLUMNS = [
        /**
         * match_id and mill_id have been removed from import configs
         */
        // "match_id" => "match_id",
        // "mill_id" => "mill_id",
        'mill_name' => 'mill_name',
        'latitude' => 'latitude',
        'longitude' => 'longitude',
        'year' => 'year',
        /**
         * I don't remember how this works.
         * I think that we need to change the values for physical_address and mailing_address to point at the raw fields
         * if those are the fields where we want to store the unaltered imported address data
         */
        // "physical_address" => "physical_address",
        'physical_address' => 'raw_physical_address',
        'physical_city' => 'physical_city',
        'county' => 'county_name',
        'physical_state' => 'physical_state',
        'physical_zip' => 'physical_zip',
        // "mailing_address" => "mailing_address",
        'mailing_address' => 'raw_mailing_address',
        'mailing_city' => 'mailing_city',
        'mailing_state' => 'mailing_state',
        'mailing_zip' => 'mailing_zip',
        'telephone' => 'telephone',
        'fax' => 'fax',
        'type' => 'type',
        'species' => 'species',
        'email' => 'email',
        'web_site' => 'web_site',
        'size' => 'size',
        'modification_date' => 'modification_date',

    /**
     * Raw address fields should be used above instead of the actual fields.
     */
    ];

    /**
     * Physical and mailing addresses are both composed of the following parts, each prefixed with 'physical_' or 'mailing_'
     * accordingly.
     *
     * @var array
     */
    public const array ADDRESS_PARTS = [
        'address',
        'city',
        'state',
        'zip',
    ];

    /**
     * Addresses are one of these two types.
     *
     * @var array
     */
    public const array ADDRESS_TYPES = [
        'physical',
        'mailing',
    ];

    public const array STATE_FIELDS = [
        'state_id',
        'mailing_state_id',
    ];

    /**
     * These are the fields present in the add/edit form.
     * They all correspond to model attributes except for millTypes/mill_types and
     * woodSpecies/wood_species, which correspond to n-to-n relationships.
     * Also, we need to add state and mailingState to "cleanly?" handle getting the State names.
     *
     * @var array
     */
    public const array FORM_FIELDS = [
        'mill_name',
        'physical_address',
        'physical_city',
        'state',            // see above
        'state_id',
        'physical_zip',
        'mailing_address',
        'mailing_city',
        'mailingState',    // see above - also note the lack of underscore!
        'mailing_state_id',
        'mailing_zip',
        'contact_name',
        'contact_title',
        'telephone',
        'telephone_2',
        'fax',
        'email',
        'email_2',
        'web_site',
        'size',
        'year',
        // 'millTypes',        // see above
        // 'woodSpecies',      // see above
        'mill_types',
        'wood_species',
    ];

    /**
     * Mill's n-to-n relationships.
     * They're referenced in so many places (often as an array), it seems silly to always use literals.
     * Added class names as keys to simplify getting them since WoodSpecies doesn't properly transform
     * when run through Str::singular()
     *
     * @var array
     */
    public const array N_TO_N = [
        'MillType' => 'mill_types',
        'WoodSpecies' => 'wood_species',
    ];

    /**
     * List of accessors to append to the model's array/JSON form.
     * Accessors with the same name as the underlying attribute do not need to be appended.
     *
     * @var array
     */
    protected $appends = [
        'physical_address_two',
        'mailing_address_same_as_physical',
    ];

    protected $casts = [
        'status' => PublicationStatus::class,
        'extended_attributes' => 'array',
        'needs_geocode' => 'boolean',
    ];

    /**
     * Fields whose change makes a mill's coordinates stale (see booted()).
     */
    public const float METERS_PER_MILE = 1609.344;

    public const array GEOCODE_ADDRESS_FIELDS = [
        'physical_address',
        'physical_city',
        'physical_state',
        'physical_zip',
        'raw_physical_address',
    ];

    /**
     * Register event handlers in booted
     */
    /**
     * Leave mills out of the activity log while an import is still working on them: an import creates every row
     * as Pending, then several jobs per mill fill it in, which would be thousands of entries per import.
     * FinalizeMillImport logs one summary entry per import instead. Changes after the import has published the
     * mill are logged as usual.
     */
    protected function skipsAudit(string $eventName): bool
    {
        return $this->import_id !== null && $this->status === PublicationStatus::Pending;
    }

    protected static function booted(): void
    {
        /**
         * I kinda think this should go on saving...but then again we shouldn't need it except when creating
         * either way, kill the Log output.
         */
        static::creating(function (Mill $mill) {
            /**
             * Now that I think about it, match_id should never be populated here (except maybe when created by a Factory)
             */
            if (! empty($mill->match_id)) {
                // Log::debug("Mill '$mill->mill_name' already has match_id: '$mill->match_id'");
                return;
            }
            $mill->match_id = Mill::makeMatchId($mill);

            // Log::debug("Made match_id '$mill->match_id' for '$mill->mill_name'.");
        });

        /**
         * A changed physical address means the coordinates may no longer match it, so flag the mill for GeocodeMill.
         * Not when the same save also brings coordinates: those came with the address (state data, or an admin who
         * entered both) and are trusted as-is.
         * GeocodeMill saves its own results through applyGeocodeResults(), which skips this hook.
         */
        static::saving(function (Mill $mill) {
            /**
             * raw_*_address is the address as an import delivered it, and getRawAddress() prefers it. Once someone
             * edits the address it's out of date, so drop it: otherwise GeocodeMill would look up the old one.
             */
            foreach (self::ADDRESS_TYPES as $type) {
                $parts = ["{$type}_address", "{$type}_city", "{$type}_state", "{$type}_zip"];
                if ($mill->isDirty($parts) && ! $mill->isDirty("raw_{$type}_address")) {
                    $mill->{"raw_{$type}_address"} = null;
                }
            }

            $addressChanged = $mill->isDirty(self::GEOCODE_ADDRESS_FIELDS);
            $coordinatesProvided = $mill->isDirty(['latitude', 'longitude']) && $mill->hasLatLng();

            if ($addressChanged && ! $coordinatesProvided) {
                $mill->needs_geocode = true;
            }
        });
    }

    /**
     * Save a geocoding lookup's results and clear needs_geocode.
     * Saved quietly so the saving hook in booted() doesn't re-flag the mill: a lookup normalizes the address, which
     * looks like an address change, and a reverse lookup may not move the coordinates at all.
     */
    public function applyGeocodeResults(array $updates): bool
    {
        return $this->fill([...$updates, 'needs_geocode' => false])->saveQuietly();
    }

    /**
     * Accessors for physical and mailing address
     */
    protected function physicalAddressTwo(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => self::buildAddressTwo(
                $attributes['physical_city'] ?? '',
                // hopefully averting an undefined array key error
                $this->state?->abbreviation ?? $attributes['physical_state'] ?? '',
                $attributes['physical_zip'] ?? '',
            ),
        );
    }

    protected function mailingAddressTwo(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => self::buildAddressTwo(
                $attributes['mailing_city'] ?? '',
                $attributes['mailing_state'] ?? '',
                $attributes['mailing_zip'] ?? '',
            ),
        );
    }

    /**
     * Attribute indicating whether the mailing and physical addresses of this Mill are the same.
     * Added to simplify working with the Mill add/edit form schema which contains a pseudo-dummy field
     * with the same name, but in snake_case.
     */
    protected function mailingAddressSameAsPhysical(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => self::doAddressesMatch(),
        );
    }

    /*****************************************
     *
     * Relationships
     *
     *****************************************/

    /**
     * belongsTo State
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    /**
     * belongsTo County
     */
    public function county(): BelongsTo
    {
        return $this->belongsTo(County::class);
    }

    /**
     * @tada: add mailingState and mailingCounty relationships
     */
    public function mailingState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'mailing_state_id');
    }

    /**
     * I don't think we actually use this because so far we haven't been given data with mailing address county in it
     */
    public function mailingCounty(): BelongsTo
    {
        return $this->belongsTo(County::class, 'mailing_county_id');
    }

    // belongsToMany MillTypes
    public function millTypes(): BelongsToMany
    {
        return $this->belongsToMany(MillType::class);
    }

    // belongsToMany WoodSpecies
    public function woodSpecies(): BelongsToMany
    {
        return $this->belongsToMany(WoodSpecies::class);
    }

    // hasMany MillEdits
    public function millEdits(): hasMany
    {
        return $this->hasMany(MillEdit::class);
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }

    public function millRawImport(): BelongsTo
    {
        return $this->belongsTo(MillRawImport::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Contract: Sitemappable
     */
    public function toSitemapTag(): array|string|Url
    {
        /**
         * We may want to make a method that checks the various fields that might contain the actual last modified time
         * and returns the most likely one.
         * Actually, we could go ahead and do that now, but just make it return updated_at most of the time.
         */
        return Url::create(route('mills.show', $this))
            ->setLastModificationDate(Carbon::create($this->lastModified()));
    }

    /**
     * Peels through the various fields which might contain the actual last modified timestamp.
     * Actually, it looks like we already set modification_date based on the relevant fields in ArcGIS data.
     * I wonder if Florida data does something similar...it does not.
     * The last Florida file we received is dated 6/30/2026.
     * In future, we could add an additional column modification_date to subsequent Florida files if they are similarly dated.
     * If the files are not dated, we could just use the date of receipt.
     *
     * Defaults to modification_date, then updated_at.
     *
     * @return string|\Illuminate\Support\Carbon|null
     */
    public function lastModified(): Carbon|string|null
    {
        return $this->modification_date ?? $this->updated_at;
    }

    /**
     * Record a per-row processing failure against this mill's import and raw
     * import record, without failing the current job.
     *
     * Used by the per-mill job chain (GeocodeMill, ProcessMillState, etc.)
     * instead of $this->fail(): calling fail() mid-chain aborts every
     * remaining job in that chain, which permanently orphans them in the
     * enclosing batch's pending-job count (Laravel only advances a chain or
     * records a batch job as done when the job did NOT fail) — so the
     * batch's then()/finally() callbacks never fire and FinalizeMillImport
     * never dispatches. Catching the error and returning normally instead
     * keeps the chain — and the batch's bookkeeping — intact.
     */
    public function recordProcessingFailure(string $message): void
    {
        $this->import?->increment('failed_rows', 1);
        $this->millRawImport?->update([
            'status' => MillRawImportStatus::Failed,
            'errors' => $message,
        ]);
    }

    /**
     * helper to jam together the second line of addresses
     * Probably should have been named buildAddressLine2() or something more accurate.
     * jamTogetherSecondAddressLine()
     * cityStateZipOrBust()
     */
    protected static function buildAddressTwo(string $city = '', string $state = '', string $zip = ''): string
    {
        /**
         * @var array
         */
        // $parts = array_map(fn ($item) => trim($item, " \n\r\t\v\0,"), compact('city', 'state', 'zip'));
        $parts = array_map(
            // fn ($item) => mb_trim(mb_trim($item), ","),
            fn ($item) => trimp($item, ','),
            // instead of compact, we could just do [$var1, $varN]
            // compact('city', 'state', 'zip')
            [$city, $state, $zip],
        );
        // undo compact
        // extract($parts);
        [$city, $state, $zip] = $parts;

        /**
         * Should probably use string interpolation instead of sprintf.
         * Also, I'm tempted to trim each value before mashing them together.
         * Also also, this method would probably be helpful with comparing addresses, no?
         *
         * @var string
         */
        $address = "{$city}, {$state}  {$zip}";

        // $address = \sprintf(
        //     '%s, %s  %s',
        //     $city,
        //     $state,
        //     $zip
        // );

        // note the comma among the trimmed characters
        // it handles the case of empty city values
        // if we just trim twice then we don't have to specify the defaults
        // return trim($address, " \n\r\t\v\0,");
        // return mb_trim(mb_trim($address), ",");
        return trimp($address, ',');
    }

    /**
     * creates and executes a query based on the pre-validated API parameters
     */
    public static function apiSearch($validated = [])
    {
        /**
         * we need to check for the following:
         * and I almost forgot that everything except mill_name needs to query a relationship
         * - q
         * - millType
         * - woodSpecies
         * - state
         * - county
         * Also!
         * Need to incorporate location!
         */
        $query = Mill::with(['millTypes', 'woodSpecies', 'state', 'county']);

        /**
         * We need to exclude Mills which have mills.state_id === null (or empty) because they break MillResources logic.
         * Actually, I fixed the MillResources logic. However, excluding mills without state_id is probably a good thing
         * because it means that Mills that haven't been fully processed would automagically be excluded from search results.
         * However, we can do that later, perhaps with a scope...
         */

        /**
         * Need to add query parameters for specifying a search location and search radius
         * Okay.
         * Proximity fields are only used if all are present.
         * Arguably this should be first (or near first) because it (usually) limits the mills significantly.
         */
        if (! empty($validated['lat']) && ! empty($validated['lng']) && ! empty($validated['radius'])) {
            /**
             * longitudeDistanceInMilesAtLatitude = 69.17 miles * cos(latitude)
             * make local variables for readability
             */
            $latitude = (float) $validated['lat'];
            $longitude = (float) $validated['lng'];
            $radius = (float) $validated['radius'];

            $latitudeRadius = Geo::distanceToDegreesLatitude($radius);
            $longitudeRadius = Geo::distanceToDegreesLongitude($radius, $latitude);
            Log::debug('proximity params in API request: ', ['lng' => $validated['lng'], 'lat' => $validated['lat']]);
            Log::debug(\sprintf('radius %s miles at latitude %f =~ %f degrees longitude', $radius, $latitude, $longitudeRadius));

            // a cheap box around the search circle first; plain column comparisons, so an index could serve them
            $query->whereBetween('latitude', [$latitude - $latitudeRadius, $latitude + $latitudeRadius])
                ->whereBetween('longitude', [$longitude - $longitudeRadius, $longitude + $longitudeRadius]);

            /**
             * The box above is a square around the search circle, so its corners reach ~1.41x the radius.
             * It stays as a cheap first pass; this trims what's left to the true circle.
             * ST_Distance_Sphere() measures along the earth's surface in meters; POINT() takes (longitude, latitude).
             *
             * Both MySQL and MariaDB raise an error, failing the whole query, if any row's point is out of range
             * (e.g., swapped latitude/longitude). SQL doesn't promise to check the box first, but CASE does evaluate in
             * order, so out-of-range rows get NULL (excluded) instead of breaking every radius search.
             */
            $query->whereRaw(
                'CASE
                    WHEN latitude BETWEEN -90 AND 90
                        AND longitude BETWEEN -180 AND 180
                    THEN ST_Distance_Sphere(
                        POINT(longitude, latitude),
                        POINT(?, ?)
                    )
                END <= ?',
                [$longitude, $latitude, $radius * self::METERS_PER_MILE],
            );
        }

        // add match_id to the fields that get compared to q
        if (! empty($validated['q'])) {
            /**
             * This might need to be whereAny() instead of whereLike() and orWhereLike()...
             * Yes, that seems to be the case.
             * whereAny() prevents the grouping issue introduced by orWhereLike().
             * ...
             * Well shit.
             * I should probably add more fields to this query so we search everything...
             * But is that useful?
             */
            $query->whereAny([
                'mill_name',
                'match_id',
            ], 'like', '%'.$validated['q'].'%');
            // $query->whereLike('mill_name', '%' . $validated['q'] . '%')
            //     ->orWhereLike('match_id', '%' .$validated['q'] . '%');
        }

        if (! empty($validated['millType'])) {
            $query->whereHas('millTypes', function (Builder $query) use ($validated) {
                // update to use id instead of name
                // prefix id with DB table name to disambiguate!
                $query->where('mill_types.id', $validated['millType']);
            });
        }

        if (! empty($validated['woodSpecies'])) {
            $query->whereHas('woodSpecies', function (Builder $query) use ($validated) {
                // update to use id instead of name
                $query->where('wood_species.id', $validated['woodSpecies']);
            });
        }

        if (! empty($validated['state'])) {
            /**
             * Trying to remember why I used whereHas() for state instead of just checking the mill.state_id...
             * Is it because I want to return the state as well?
             * In any case, where mill.state_id seems to work the same.
             * That said, keep an eye out for side-effects related to this change.
             */
            $query->where('state_id', $validated['state']);
            // $query->whereHas('state', function (Builder $query) use ($validated) {
            //     // update to use id instead of abbreviation
            //     // $query->where('abbreviation', $validated['state']);
            //     $query->where('states.id', $validated['state']);
            // });
        }

        if (! empty($validated['county'])) {
            /**
             * If it works for state, probably also works for county...
             * Again, keep an eye out for side-effects.
             * As an aside, neither where() nor whereHas() seems to have an impact on the counties listed in the County dropdown.
             */
            $query->where('county_id', $validated['county']);
            // $query->whereHas('county', function (Builder $query) use ($validated) {
            //     // update to use id instead of name
            //     $query->where('counties.id', $validated['county']);
            // });
        }

        return $query->get();
    }

    /**
     * queries Mills for exporting
     */
    public static function fetchForExport()
    {
        /**
         * if there are mills in the session cache, return them
         */
        if (session()->cache()->has('mills')) {
            $mills = session()->cache()->get('mills');
            Log::debug('found mills in session cache!', ['count' => \count($mills)]);

            return $mills;
        }

        if (session()->has('mills')) {
            $mills = session()->get('mills');
            Log::debug('found mills in session', ['count' => \count($mills)]);

            return $mills;
        }

        Log::debug('no mills in session...');

        /**
         * otherwise, fetch them all
         */
        return Mill::with([
            'state:id,name,abbreviation',
            'county:id,name',
            'millTypes:id,name',
            'woodSpecies:id,name',
        ])->get([
            /**
             * We may need to revise this list
             */
            'id',
            'match_id',
            'mill_name',
            'latitude',
            'longitude',
            'year',
            'physical_address',
            'physical_city',
            'county_id',
            'state_id',
            'physical_zip',
            'mailing_address',
            'mailing_city',
            'mailing_county_id',
            'mailing_state_id',
            'mailing_zip',
            'telephone',
            'fax',
            'email',
            'web_site',
            'size',
            'updated_at',
        ]);
    }

    /**
     * Scopes!
     * as indicated by the #[Scope] attribute/decorator
     * Do we need to remove the Global ApprovedScope for pending() to work right?
     */
    #[Scope]
    protected function pending(Builder $query): Builder
    {
        return $query->withoutGlobalScope(ApprovedScope::class)
            ->where('status', PublicationStatus::Pending);
    }

    /**
     * Mills an admin should look at (see MillAttention): with a reason, only that problem; without, any of them.
     * Includes hidden mills (Invalid, Pending), so it drops ApprovedScope.
     */
    #[Scope]
    protected function needsAttention(Builder $query, ?MillAttention $reason = null): void
    {
        $query->withoutGlobalScope(ApprovedScope::class)
            ->whereRaw('('.($reason?->condition() ?? MillAttention::anyCondition()).')');
    }

    #[Scope]
    protected function rejected(Builder $query): void
    {
        $query->withoutGlobalScope(ApprovedScope::class)
            ->where('status', PublicationStatus::Rejected);
    }

    public static function makeMatchId(Mill|array $mill): string
    {
        $mill = \is_array($mill) ? $mill : $mill->toArray();
        /**
         * go with the default matchId at first
         * should probably throw an exception here
         */
        if (empty($mill['mill_name'])) {
            Log::error(self::class.'makeMatchId(): no mill name?!?', ['mill' => $mill]);
            // dd($mill);
            // throw new exception
        }
        $slug = Str::slug($mill['mill_name']);
        /**
         * shirts!
         * physical_city doesn't always exist at this time
         */
        $slugWithCity = Str::slug($mill['mill_name'].' '.($mill['physical_city'] ?? ''));

        /**
         * The simplest free one wins: the name, then the name and city, then the name and city numbered.
         * Only exact slugs and "{name-city}-N" count as taken: "acme-lumber-co" doesn't stop a new "Acme" from
         * being "acme". Look at all mills, not just approved ones (withoutGlobalScope()).
         */
        $taken = Mill::withoutGlobalScope(ApprovedScope::class)
            ->where(fn (Builder $query) => $query
                ->whereIn('match_id', [$slug, $slugWithCity])
                ->orWhereLike('match_id', "{$slugWithCity}-%"))
            ->pluck('match_id');

        if (! $taken->contains($slug)) {
            return $slug;
        }

        if (! $taken->contains($slugWithCity)) {
            return $slugWithCity;
        }

        // one past the highest number in use, compared as numbers: -10 comes after -9
        $highest = $taken
            ->map(fn (string $matchId) => preg_match('/^'.preg_quote($slugWithCity, '/').'-(\d+)$/', $matchId, $m) ? (int) $m[1] : 0)
            ->max();

        return "{$slugWithCity}-".($highest + 1);
    }

    /**
     * Join all portions of an address into a single string.
     * Used for geocoding.
     *
     * @param  mixed  $type  = 'physical'
     */
    public function getRawAddress(?string $type = 'physical'): string
    {
        $type = static::validAddressType($type);

        if (! empty($this->{"raw_{$type}_address"})) {
            return $this->{"raw_{$type}_address"};
        }

        /**
         * We should just use addressToString() instead of repeating it here.
         */
        return $this->addressToString($type, ' ');
        // $fields = [
        //     $this->{"{$type}_address"} ?? '',
        //     $this->{"{$type}_city"} ?? '',
        //     $this->{"{$type}_state"} ?? '',
        //     $this->{"{$type}_zip"} ?? '',
        // ];

        // return join(' ', $fields);
    }

    public function hasAddress(?string $type = 'physical'): bool
    {
        /**
         * Should we even take raw_physical_address into account here?
         * No.
         * Let getRawAddress() handle it.
         * Also, we don't need to check the value of $type here either, because getRawAddress() will handle it.
         *
         * This check is insufficient because of states like North Carolina, which do not include addresses.
         * But since we already know the state, rawAddress ends up not empty, but only containing the state.
         * So, this does seem like the right place handle that situation.
         */
        // $type = ('mailing' === $type ? $type : 'physical');
        $addy = $this->getRawAddress($type);

        /**
         * We can bail if it's truly empty.
         * However, we have to do an empty check before we can trim it to know for sure.
         * If not empty, go ahead and squish to lower when trimming
         */
        $addy = empty($addy) ? $addy : Str::trim(Str::lower($addy));

        /**
         * if truly empty, return false
         */
        if (empty($addy)) {
            return false;
        }

        /**
         * Crude but effective, replace physical_state and mailing_state if populated
         * Be sure to convert to lower first!!!
         */
        $addy = Str::replace([
            Str::lower($this->physical_state ?? ''),
            Str::lower($this->mailing_state ?? ''),
        ], '', $addy);

        return ! empty($addy);
        // return ! empty($this->getRawAddress($type));
    }

    /**
     * True if this Mill has a street address, not just a city/state/zip.
     * Coordinates plus a street address is a complete location; coordinates plus only a city still needs a
     * reverse lookup to find the street.
     */
    public function hasStreetAddress(): bool
    {
        return ! empty(Str::trim($this->physical_address ?? ''))
            || ! empty(Str::trim($this->raw_physical_address ?? ''));
    }

    /**
     * Returns true if this Mill has valid, non-empty values for both latitude and longitude, false otherwise.
     * Valid latitude values are between -90 and 90, inclusive.
     * Valid longitude values are between -180 and 180 inclusive.
     */
    public function hasLatLng(): bool
    {
        /**
         * do we actually need to do the value?
         * we could take absolute value of both and only compare against positive limits.
         */
        $lat = $this->latitude;
        $lng = $this->longitude;
        if (
            empty($lat) || $lat > 90 || $lat < -90 ||
            empty($lng) || $lng > 180 || $lng < -180
        ) {
            return false;
        }

        return true;
    }

    /**
     * Queue a geocode after an admin save or an approved public submission, when the address changed or there are no
     * coordinates yet.
     * Not for mills with neither address nor coordinates: GeocodeMill would mark those Invalid, which hides them.
     * A lookup that errors fails the job for real (Admin → Queue → Failed Jobs) instead of being swallowed, so a
     * problem with the address or the geocoding service doesn't go unnoticed.
     */
    public function geocodeIfNeeded(): void
    {
        // an admin who adds coordinates to an Invalid mill needs no lookup to make it valid
        $this->restoreIfLocated();

        if (! ($this->hasAddress() || $this->hasLatLng())) {
            return;
        }

        if ($this->needs_geocode || ! $this->hasLatLng()) {
            GeocodeMill::dispatch($this);
        }
    }

    /**
     * Invalid means GeocodeMill found the mill with neither an address nor coordinates. Once it has coordinates
     * (a lookup found them, or an admin entered them) that no longer holds, so it goes back to Approved, as the
     * admin editing it intended. A lookup that finds nothing leaves it Invalid for someone to look at.
     * Returns whether the status changed.
     */
    public function restoreIfLocated(): bool
    {
        if ($this->status !== PublicationStatus::Invalid || ! $this->hasLatLng()) {
            return false;
        }

        return $this->update(['status' => PublicationStatus::Approved]);
    }

    /**
     * Queue a fresh lookup on an admin's request (Mills → Look up location), even for a mill whose address and
     * coordinates look fine: needs_geocode makes GeocodeMill look up the address (or reverse geocode coordinates
     * when there's no address), which also refreshes the county. GeocodeMill clears the flag once a lookup works;
     * until then the mill counts as "Map pin may be wrong".
     * Returns false, queuing nothing, for a mill with neither address nor coordinates: GeocodeMill would mark it
     * Invalid, which hides it.
     */
    public function queueGeocodeLookup(): bool
    {
        if (! ($this->hasAddress() || $this->hasLatLng())) {
            return false;
        }

        // quietly: the request isn't a change worth an activity log entry, and the saving hook has nothing to do
        $this->forceFill(['needs_geocode' => true])->saveQuietly();
        GeocodeMill::dispatch($this);

        return true;
    }

    /**
     * Returns an array containing the longitude and latitude values for this Mill.
     * The array is keyed by the full field names and ordered so that longitude is first to accomodate geocoding.
     *
     * @return array{longitude: float|null, latitude: float|null}
     */
    public function lngLat(): array
    {
        return [
            'longitude' => $this->longitude,
            'latitude' => $this->latitude,
        ];
    }

    /**
     * map type to mill_types
     * maybe this is better for MillTypes to handle?
     * maybe, but we can at least make it easy to explode the raw data into a list
     */
    public function getRawTypeList(): array
    {
        return $this->getRawList('type');
    }

    /**
     * same for wood species
     */
    public function getRawSpeciesList(): array
    {
        return $this->getRawList('species');
    }

    protected function getRawList(string $field = 'type'): array
    {
        /**
         * how do we limit only to a few fields?
         * same as mailing and physical: make the typical the default value, then assert against the other value
         * or else just make an array to check against
         */
        $allowedFields = [
            'type',
            'species',
        ];

        /**
         * If this isn't a valid field, just bail silently and without error.
         * Maybe log it :-D
         */
        if (! \in_array($field, $allowedFields)) {
            Log::error(self::class."::getRawList(): invalid field name '{$field}'. Failing silently...");

            return [];
        }

        /**
         * We need to do an empty check before passing the value to trim to avoid the warning caused by
         * passing null to Str::trim().
         * Return empty array if $field is empty.
         */
        if (empty($this->$field)) {
            // Log::debug(self::class."::getRawList() $field is empty for Mill #{$this->id} ($this->mill_name).");
            return [];
        }

        /**
         * We need to replace /\band\b/i at some point.
         * Doing it before trim seems reasonable, but it'll require another empty
         * check after replacing "and" with nothing.
         *
         * Also, if you see your mom this weekend, be sure and tell her
         * "REMEMBER THE SIGIL ($) BEFORE VARIABLE VARIABLE NAMES, YO!"
         */
        $value = preg_replace('/\band\b/i', '', $this->$field);

        /**
         * Check for empty again since the raw value could have simply been "and"
         */
        if (empty($value)) {
            return [];
        }

        /**
         * now trim after possibly removing 'and'
         */
        $value = Str::trim($value);

        /**
         * get the separator, if any
         * there's an argument for defining separators and possibly even
         * getSeparator() as static members of MillType instead of
         * burying them here
         * Oh right, this is used for WoodSpecies as well.
         * Trait!
         */
        $separators = ['|', ','];
        $separator = null;
        foreach ($separators as $sep) {
            if (Str::contains($value, $sep)) {
                $separator = $sep;
                break;
            }
        }

        /**
         * if we found a separator, explode on it and return
         */
        if (! empty($separator)) {
            return array_map(
                fn ($item) => Str::trim($item),
                explode($separator, $value),
            );
        }

        /**
         * if no separator, return the field in an array.
         */
        return [$value];
    }

    /**
     * Delete Mills from the specified State which belong to an Import other than the one specified by $importId.
     * Mills in the given State which do not belong to any import should not be deleted.
     *
     * @return bool|int|mixed|null
     */
    public static function deleteOldImports(int $importId, int $stateId): int
    {
        /**
         * @suppress PHP1005
         * well that didn't phucking work
         * back to adding optional parameters that already have default values that aren't properly identified by one of the damn
         * things: Intelephense, Laravel VS Code extension, or barryvhd/ide-helper
         *
         * Doh!
         * We need to use withoutGlobalScope() on this query.
         */
        return static::oldImports($importId, $stateId)->delete();
    }

    /**
     * Mills in $stateId from imports other than $importId: what deleteOldImports() deletes.
     */
    public static function oldImports(int $importId, int $stateId): Builder
    {
        return Mill::withoutGlobalScope(ApprovedScope::class)
            ->whereNotNull('import_id', boolean: 'and')
            ->whereNot('import_id', $importId)
            ->where('state_id', $stateId);
    }

    /**
     * Update status of all mills with mill.import_id === $importId to 'Approved'.
     * Yes, the nomenclature is inconsistent.
     *
     * @return bool|int
     */
    public static function publishFromImport(int $importId): bool
    {
        /**
         * Holy mole!
         * After a bunch of BS, going back to using query() first made Intelephense happy.
         */
        return static::query()
            ->pending()
            ->where('import_id', $importId)
            ->update([
                'status' => PublicationStatus::Approved,
            ]);
    }

    /**
     * Scopes a Mill query to limit results to the specified $state.
     */
    #[Scope]
    protected function byState(Builder $query, int|string $state): Builder
    {
        /**
         * $state might be a numeric string
         */
        if (filter_var($state, FILTER_VALIDATE_INT) === false) {
            return $query->where('physical_state', $state);
            // return;
        }

        return $query->where('state_id', $state);
    }

    /**
     * Scopes a Mill query to limit results to the specified $importId.
     */
    #[Scope]
    protected function byImport(Builder $query, int $importId): Builder
    {
        return $query->where('import_id', $importId);
    }

    /**
     * Returns address fields of the kind specified by $type as a single string.
     * Similar to getRawAddress()
     *
     * @param  mixed  $type
     */
    public function addressToString(?string $type = 'physical', string $glue = ' '): string
    {
        $fieldNames = static::getAddressTypePartNames($type);

        // filter fieldNames so we don't try to join emptys
        // we also need to return now if the whole thing is empty
        // we can also double trim instead of specifying the defaults + ,
        $addy = array_map(
            fn ($item) => trimp($item, ','),
            array_filter($this->only($fieldNames)),
        );
        // instead of empty check we could just return the result of array_reduce()
        if (empty($addy)) {
            return '';
        }

        return implode($glue, $addy);
    }

    /**
     * Returns an array containing all field names which compose the specified address type.
     * E.g., $type = 'physical', yields ['physical_street', 'physical_city', ...].
     *
     * @param  mixed  $type
     * @return string[]
     */
    public static function getAddressTypePartNames(?string $type = 'physical'): array
    {
        $type = static::validAddressType($type);

        /**
         * Doh!
         * I just realized that this will fail to include state_id and mailing_state_id because they deviate from the pattern.
         * However, those fields are contained in Mill::STATE_FIELDS
         */
        return array_map(
            fn ($item) => "{$type}_{$item}",
            self::ADDRESS_PARTS,
        );
    }

    /**
     * Validates $type as being one of those specified in Mill::ADDRESS_TYPE.
     * If $type is not a specified address type, returns the first element of Mill::ADDRESS_TYPE.
     *
     * @param  mixed  $type
     * @return mixed|string|null
     */
    public static function validAddressType(?string $type): string
    {
        return \in_array($type, self::ADDRESS_TYPES) ? $type : array_first(self::ADDRESS_TYPES);
    }

    /**
     * Returns true if physical and mailing addresses are equal.
     * Trims and converts fields to lowercase before comparison.
     *
     * We might consider one or more additional cases as equivalent or not, depending.
     * 1. When only one address is included, they are effectively the same for practical purposes.
     */
    public function doAddressesMatch(): bool
    {
        /**
         * @var Closure
         *              make a callable to use with array_map
         */
        $fn = fn ($item) => Str::lower(self::addressToString($item));
        $addresses = array_map(
            // fn ($item) => self::addressToString($item),
            // modern callable syntax?!?
            // Hint: Convert to callable syntax
            // self::addressToString(...),
            $fn(...),
            self::ADDRESS_TYPES,
        );

        // destructuring is what it meant
        [$phys, $mail] = $addresses;

        return $phys === $mail;
    }

    /**
     * This method is used only twice and both invocations pass $withRelations = true.
     * Ergo, we don't need that parameter.
     * However, we do need something to inform how those relations are formatted.
     * Or else we do that after returning from this method?
     * Hmmm...
     * $relationFormat = 'raw' | 'only_id' | 'id_name'
     * We don't have an immediate use for 'raw'
     * 'only_id' is for simple comparison and for use with sync()
     * 'id_name' is for review
     * In fact, id isn't even needed for 'id_name' (i.e., only name is needed).
     * The two we currently use/need are only_id and id_name
     * id => pluck('id')
     * id:name => pluck('name', 'id')
     */
    public function onlyFormFields(string $relationFormat = 'id', ?array $except = []): array
    {
        /**
         * toArray() does not include relationships (except unless the current model has foreignKeys).
         * So we need to slap on millTypes and woodSpecies.
         * No, we need to slap on mill_types and wood_species instead.
         */
        $mill = $this->toArray();

        // Log::debug("\n".self::class."::onlyFormFields(): after toArray(): \n", [
        //     "\nmill\n" => $mill,
        //     "\nexcept\n" => $except,
        // ]);

        /**
         * Should we flatten these to only be lists of ids?
         * Maybe?
         * For the purpose of comparison (and updating relationships), ids work better.
         * For the purpose of review, labels work better.
         *
         * We could add another argument that controls how the relationship values are formatted?
         * Maybe...
         * If we're going to make this a pass-through, we should probably not format the relationship arrays here.
         * But then we have to pass through two parameters, which is fine, but that still doesn't answer how we
         * should handle the formatting argument.
         * Probably we only want two options for formatting relationships.
         */
        foreach (self::N_TO_N as $key) {
            $camel = Str::camel($key);
            $mill[$key] = $this->$camel
                ->toArray();
        }

        /**
         * Make sure the state fields have strings instead of numeric ids!
         */
        foreach (self::STATE_FIELDS as $key) {
            $attr = Str::camel(Str::remove('_id', $key));
            $mill[$attr] = State::find($mill[$key])?->name ?? '';

            // Log::debug("\n".self::class."::onlyFormFields():\n state fields:\n", [
            //     'attr' => $attr,
            //     'key' => $key,
            //     'mill[attr]' => $mill[$attr],
            // ]);
        }

        // Log::debug("\n".self::class."::onlyFormFields():\nafter adding relations: \n", [
        //     'mill' => $mill,
        // ]);
        return static::filterFormFields($mill, $relationFormat, $except);
        // return $mill;
    }

    /**
     * Why don't we need $withRelations on this one?
     * And really, the other method should probably actually just invoke this one.
     * Except that the other method handles relationships differently because it has an actual Mill object to work
     * with.
     */
    public static function filterFormFields(Mill|array $data, ?string $relationFormat = 'id', ?array $except = []): array
    {
        $data = \is_array($data) ? $data : $data->toArray();

        // Log::debug("\n".self::class."::filterFormFields():\nBEFORE filtering:", ['DATA' => $data]);

        /**
         * relationFormat?
         * $format = explode(':')
         * if (1 < count($format))
         *  $keyBy = $format[0]
         *  $fields = $format[1]
         * else
         *  $fields = $format[0]
         *$fields = explode(',', $fields)
         *  if (1 < count($fields))
         *      use only
         *  else
         *      use pluck
         */

        /**
         * Balls.
         * We might need to massage the relationships to make them lists of integers.
         * Also, when showing the diff, it seems better to show the labels instead of the ids.
         * How can we did?
         * Add another parameter to govern how the n-to-n relationships are formatted?
         */
        foreach (self::N_TO_N as $key) {
            if (empty($data[$key])) {
                continue;
            }
            /**
             * just jam it in the middle there
             */
            if ($relationFormat === 'id:name') {
                $data[$key] = collect($data[$key])->pluck('name', 'id')->toArray();

                continue;
            } elseif ($relationFormat === 'name') {
                $data[$key] = collect($data[$key])->pluck('name')->toArray();

                continue;
            } elseif ($relationFormat === 'id') {
                /**
                 * Keep this usage of sort() because the default sort is by name so this one sorts ids.
                 * Capisce?
                 */
                $data[$key] = collect($data[$key])->pluck('id')->sort()->toArray();

                continue;
            }
            /**
             * Keep this usage of sort() as well because :shrugs:
             */
            $data[$key] = collect($data[$key])->sort()->toArray();
        }

        /**
         * just use only()
         * trying to use except here is a lost cause because reorderKeys() adds them back
         */
        $filtered = collect($data)
            ->only(self::FORM_FIELDS)
            ->toArray();

        // Log::debug("\n".self::class."::filterFormFields():\nafter filtering:", ['mill' => $filtered]);

        /**
         * reorderKeys will repopulate anything we've already removed that's part of FORM_FIELDS so we need to
         * prefilter that fucker.
         * But we need to use array_diff() instead of collection->except() because FORM_FIELDS is not an
         * associative array!!!
         */
        $newOrder = array_diff(self::FORM_FIELDS, $except);

        // Log::debug("\n".self::class."::filterFormFields():\nbefore reordering\n", [
        //     "\nmill\n" => $filtered,
        //     "\nnewOrder\n" => $newOrder,
        //     "\nexcept\n" => $except,
        // ]);

        $darth = reorderKeys($filtered, $newOrder);

        // Log::debug("\n".self::class."::filterFormFields():\nafter reordering\n", [
        //     "\nmill\n" => $darth,
        //     "\nnewOrder\n" => $newOrder,
        // ]);

        return $darth;
    }

    public function diff(Mill|array $otherMill): array
    {
        /**
         * or we could do ! is_array()
         * Yeah, we maybe shouldn't allow passing a Mill...
         * If we do though, we need to make sure to slap millTypes and woodSpecies back on it.
         */
        $otherMill = ($otherMill instanceof Mill) ? $otherMill->onlyFormFields('id') : $otherMill;

        /**
         * Use $otherMill to fill the current Mill.
         * Then we can then use getDirty() and original (or getOriginal()) to examine most of the differences.
         */
        $this->fill($otherMill);

        /**
         * getDirty() doesn't include relationships that don't have a foreignKey on the current model.
         * I.e., it doesn't include millTypes or woodSpecies.
         */
        $dirty = $this->getDirty();

        /**
         * @var array
         */
        $original = $this->original;

        foreach (static::N_TO_N as $key) {
            $camel = Str::camel($key);
            $dirty[$key] = $otherMill[$key] ?? [];
            $original[$key] = $this->$camel->toArray();
        }

        /**
         * Now we can let filterFormFields() handle formatting mill_types and wood_species.
         *
         * @var array
         */
        $original = Mill::filterFormFields($original);

        $diff = [];

        /**
         * Do our own comparison because Collection::diffAssocUsing() uses that weird array comparison that you only supply
         * a closure to compare keys and uses basic comparison for the values.
         */
        foreach ($dirty as $k => $v) {
            /**
             * Skip anything not in FORM_FIELDS
             */
            if (! \in_array($k, self::FORM_FIELDS)) {
                unset($dirty[$k]);

                continue;
            }

            /**
             * What are we looking for?
             * False differences between null and empty strings.
             * What else?
             */
            /**
             * If both are empty, we don't care if one is null and the other is "".
             */
            if (empty($v) && empty($original[$k])) {
                // Log::debug("Mill::diff(): unsetting dirty[{$k}] because both values are empty.", [
                //     "dirty[{$k}]" => $dirty[$k],
                //     "original[{$k}]" => $original[$k],
                // ]);
                unset($dirty[$k]);

                continue;
            }

            /**
             * This is what was strippping the mill_types and wood_species when there were no changes.
             */
            if ($v == $original[$k]) {
                // Log::debug(self::class."::diff():\nAllegedly, the values for {$k} are equivalent: ", [
                //     "dirty[$k]" => $v,
                //     "original[$k]" => $original[$k],
                // ]);
                /**
                 * Keep the n-to-n relationship fields or else they'll get removed during the save process.
                 */
                if (! \in_array($k, self::N_TO_N)) {
                    unset($dirty[$k]);
                }

                continue;
            }

            /**
             * If we made it this far, we have a diff!
             * Except...this style of diff cannot be used with Model::fill().
             */
            $from = $original[$k] ?: '';
            $to = $otherMill[$k] ?: '';
            if ($from != $to) {
                $diff[$k] = [
                    'from' => $from,
                    'to' => $to,
                ];
            }

        }

        /**
         * So what are we doing here?
         * We check dirty, maybe remove some elements, then don't use it again?
         */

        // Log::debug('Mill::diff(): after dirty...', $dirty);
        // Log::debug('Mill::diff(): and the diff?', ['diff' => $diff]);

        return [
            'diff' => $diff,
            'changes' => $dirty,
        ];
    }

    /**
     * Infers the original source of this Mill based on the presence of
     * import table foreign keys.
     *
     * @return string
     */
    public function pedigree(): ImportSourceType
    {
        /**
         * It seems better to not explicitly interact with the other tables if we can help it.
         * Also, it seems better to act on presence before absence.
         */
        if (! empty($this->import_id)) {
            if (! empty($this->mill_raw_import_id)) {
                return ImportSourceType::Arcgis;
            }

            return ImportSourceType::Spreadsheet;
        }

        return ImportSourceType::User;
    }

    public function isArcGis(): bool
    {
        return $this->pedigree() === ImportSourceType::Arcgis;
    }

    public function isSpreadsheet(): bool
    {
        return $this->pedigree() === ImportSourceType::Spreadsheet;
    }

    public function isUserSubmitted(): bool
    {
        return $this->pedigree() === ImportSourceType::User;
    }

    public function isPending(): bool
    {
        return $this->status === PublicationStatus::Pending;
    }

    public function isApproved(): bool
    {
        return $this->status === PublicationStatus::Approved;
    }

    public function isPublished(): bool
    {
        return $this->isApproved();
    }

    public function isRejected(): bool
    {
        return $this->status === PublicationStatus::Rejected;
    }

    public function isInvalid(): bool
    {
        return $this->status === PublicationStatus::Invalid;
    }

    public function isError(): bool
    {
        return $this->status === PublicationStatus::Error;
    }
}
