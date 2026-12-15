<?php

namespace App\Models;

use App\Models\Concerns\HasCoordinates;
use Database\Factories\CountyFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin IdeHelperCounty
 */
class County extends Model
{
    use Concerns\AuditsChanges;
    use HasCoordinates;

    /** @use HasFactory<CountyFactory> */
    use HasFactory;

    protected $fillable = [
        'name', // e.g., Clarke
        'type', // e.g., county, parish, et al
        'full_name', // e.g., Clarke County (this might end up as an accessor)
        'latitude',
        'longitude',
        'geo_shape',
        // relics of the data set
        'county_code',
        // two-digit state FIPS code; with fips_code, how the Statistics county map finds the county's shape
        'state_code',
        // Federal Information Processing Standards
        'fips_code',
        // Geographic Names Information System
        'gnis_code',
        // this is state_id local to our DB
        'state_id',
    ];

    /**
     * add attributes to facilitate use with option values
     */
    protected $appends = ['value', 'label'];

    protected function value(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->id,
        );
    }

    protected function label(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->name,
        );
    }

    /**
     * The id of the state's county with this name, as a geocoder gives it ("Clarke" or "Clarke County"), or null.
     */
    public static function idInState(int $stateId, string $name): ?int
    {
        $name = trim($name);

        if ($name === '') {
            return null;
        }

        return static::query()
            ->where('state_id', $stateId)
            ->where(fn ($query) => $query->where('name', $name)->orWhere('full_name', $name))
            ->value('id');
    }

    /**
     * County hasMany Mills
     */
    public function mills(): HasMany
    {
        return $this->hasMany(Mill::class);
    }

    /**
     * Inverse of Mill::mailingCounty()
     */
    public function mailingMills(): HasMany
    {
        return $this->hasMany(Mill::class, 'mailing_county_id');
    }

    /**
     * County belongsTo State
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }
}
