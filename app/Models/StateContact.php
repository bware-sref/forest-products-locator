<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Database\Factories\StateContactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @mixin IdeHelperStateContact
 */
class StateContact extends Model
{
    use Concerns\AuditsChanges;

    use CrudTrait;

    /** @use HasFactory<StateContactFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'state_id',
        'name',
        'title',
        'address',
        'phone',
        'phone_label',
        'phone_2',
        'phone_2_label',
        'email',
        'sort_weight',
    ];

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }
}
