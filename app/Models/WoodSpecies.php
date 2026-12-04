<?php

namespace App\Models;

use App\Models\Scopes\OrderByName;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Database\Factories\WoodSpeciesFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @mixin IdeHelperWoodSpecies
 */
#[ScopedBy([OrderByName::class])]
class WoodSpecies extends Model
{
    use Concerns\AuditsChanges;

    use CrudTrait;

    /** @use HasFactory<WoodSpeciesFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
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
     * WoodSpecies belongs to many Mills
     */
    public function mills(): BelongsToMany
    {
        return $this->belongsToMany(Mill::class);
    }
}
