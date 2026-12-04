<?php

namespace App\Models;

use App\Models\Scopes\OrderByName;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Database\Factories\MillTypeFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * @mixin IdeHelperMillType
 */
#[ScopedBy([OrderByName::class])]
class MillType extends Model
{
    use Concerns\AuditsChanges;

    use CrudTrait;

    /** @use HasFactory<MillTypeFactory> */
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
     * MillType belongs to many Mills
     */
    public function mills(): BelongsToMany
    {
        return $this->belongsToMany(Mill::class);
    }

    public static function rawToIds(string $raw): array
    {
        /**
         * I have mixed feelings about handling the separator this way, we'll see how it goes.
         */
        $raw = Str::lower($raw);
        $separator = Str::contains($raw, '|') ? '|' : ',';
        $types = array_map(
            fn ($item) => Str::trim($item),
            explode($separator, $raw),
        );

        return self::namesToIds($types);
    }

    public static function namesToIds(array $names): array
    {
        $ids = MillType::whereIn('name', $names, boolean: 'and', not: false)
            ->pluck('id', 'name')
            ->all();

        $idCount = \count($ids);
        $nameCount = \count($names);
        if ($idCount !== $nameCount) {
            Log::warning(self::class.'::rawToIds(): different number of names supplied than ids found.', [
                'ids' => $ids,
                'idCount' => $idCount,
                'names' => $names,
                'nameCount' => $nameCount,
            ]);
        }

        return $ids;
    }
}
