<?php

namespace App\Models;

use App\Enums\ImportStatus;
use App\Enums\MillRawImportStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $file_path
 * @property string $original_file_name
 * @property string $disk
 * @property string|null $model_primary_key
 * @property string $model
 * @property array<array-key, mixed>|null $config
 * @property bool $delete_file_after_import
 * @property int $total_rows
 * @property int $imported_rows importing happens before processing
 * @property int $processed_rows
 * @property int $failed_rows
 * @property int|null $state_id The state in which the mills in this import are located.
 * @property bool $delete_from_state Should any existing mills in this state be deleted?
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int $duration
 * @property-read string|null $file_url
 * @property-read Collection<int, Mill> $mills
 * @property-read int|null $mills_count
 * @property-read State|null $state
 * @property-read User|null $user
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereCompletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereConfig($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereDeleteFileAfterImport($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereDeleteFromState($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereDisk($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereFailedRows($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereFilePath($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereImportedRows($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereModel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereModelPrimaryKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereOriginalFileName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereProcessedRows($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereStateId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereTotalRows($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Import whereUserId($value)
 *
 * @mixin \Eloquent
 * @mixin IdeHelperImport
 */
class Import extends Model
{
    /**
     * Originally from the Backpack import plugin's ImportLog model, which this used to extend.
     *
     * @var string
     */
    protected $table = 'imports';

    protected $primaryKey = 'id';

    public $timestamps = true;

    protected $guarded = ['id'];

    protected $fillable = [
        'user_id',
        'file_path',
        'original_file_name',
        'disk',
        'model_primary_key',
        'model',
        'config',
        'delete_file_after_import',
        'total_rows',
        'imported_rows',
        'processed_rows',
        'failed_rows',
        'state_id',
        'delete_from_state',
        'started_at',
        'completed_at',

        /**
         * new for ArcGIS imports!!!
         */
        'status',
        'api_url',
        'errors',
    ];

    protected $casts = [
        'config' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'delete_file_after_import' => 'boolean',
        'delete_from_state' => 'boolean',
        'status' => ImportStatus::class,
    ];

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    /**
     * Who started it: null for the command line and the ArcGIS fetch.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rawImports(): HasMany
    {
        return $this->hasMany(MillRawImport::class);
    }

    public function failedRawImports(): HasMany
    {
        return $this->rawImports()->where('status', MillRawImportStatus::Failed);
    }

    /**
     * Import hasMany Mills
     * However, we don't want to accidentally fetch mills whenever we fetch an import
     */
    public function mills(): HasMany
    {
        return $this->hasMany(Mill::class);
    }

    /**
     * Is this import still open?
     * Or has it failed or completed?
     */
    public function isOpen(): bool
    {
        return \in_array($this->status, [
            ImportStatus::Pending,
            ImportStatus::Processing,
        ]);
    }

    public function isClosed(): bool
    {
        return ! $this->isOpen();
    }

    public function isArcGis(): bool
    {
        return ! empty($this->api_url) && empty($this->original_file_name);
    }

    public function isSpreadsheet(): bool
    {
        return Str::of($this->original_file_name ?? '')
            ->lower()
            ->endsWith(['xls', 'xlsx', 'csv', 'tsv']);
    }
}
