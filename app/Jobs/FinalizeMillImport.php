<?php

namespace App\Jobs;

use App\Enums\ImportStatus;
use App\Models\Import;
use App\Models\Mill;
use App\Models\Scopes\ApprovedScope;
use App\Models\User;
use App\Support\ActivitySource;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FinalizeMillImport implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $importId,
        // stateId might be null
        public ?int $stateId = null,
        // deleteFromState shouldn't ever be null, but just in case
        public ?bool $deleteFromState = false,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $stateId = $this->stateId ?? 0; // 0 means stateId was null, since we can't use null in a string.
        Log::debug(self::class.": preparing to finalize Import #{$this->importId} for State #{$stateId}.");
        /**
         * What do we need to do?
         *  - Start a transaction
         * if stateId is not null, we need to delete other mills from this state
         *  - delete mills where
         *      - mill.state_id = imports.state_id
         *      - AND
         *      - mill.import_id IS NOT NULL
         *      - AND
         *      - mill.import_id !== import.id
         *  - update mills to set status to approved where mills.import_id === import.id
         */
        DB::transaction(function () {
            $removed = [];
            $keptUrls = 0;
            if ($this->stateId !== null && $this->deleteFromState) {
                // kept for the activity log: the delete is one bulk query, so the mills aren't logged one by one
                $removed = Mill::oldImports($this->importId, $this->stateId)->pluck('mill_name', 'id')->all();
                // read before the delete: the new mills take these URLs over once they're free
                $oldMatchIds = $this->matchIdsByIdentity(Mill::oldImports($this->importId, $this->stateId));
                $howManyDeletes = Mill::deleteOldImports($this->importId, $this->stateId);

                Log::debug(self::class.": deleted {$howManyDeletes} Mills from State #{$this->stateId} for Import #{$this->importId}.");

                $keptUrls = $this->inheritMatchIds($oldMatchIds);
            }
            /**
             * Now publish all of the Mills from this import
             */
            $didItWork = Mill::publishFromImport($this->importId);

            Log::debug(self::class.": did publishing Mills from Import #{$this->importId} work?", [
                'didItWork' => (string) $didItWork,
            ]);

            $import = Import::find($this->importId);
            $import?->update(['status' => ImportStatus::Completed]);

            $this->logSummary($import, $removed, $keptUrls);
        });
        Log::debug(self::class.": finalized Import #{$this->importId} for State #{$stateId}.");
    }

    /**
     * Mill page URLs survive re-imports: a new mill that is clearly the same mill as one this import replaced
     * takes over the old mill's match_id. Nothing outside the replaced mills is considered, and no existing mill
     * is updated: the old ones are gone by now, and only the new ones' match_id changes.
     *
     * @param  array<string, list<string>>  $oldMatchIds  identity key => match_ids of the replaced mills
     * @return int how many new mills kept an old URL
     */
    protected function inheritMatchIds(array $oldMatchIds): int
    {
        if ($oldMatchIds === []) {
            return 0;
        }

        $newMills = Mill::withoutGlobalScope(ApprovedScope::class)->pending()->where('import_id', $this->importId);
        $newIds = $this->identities($newMills);

        $byKey = [];
        foreach ($newIds as $millId => $key) {
            $byKey[$key][] = $millId;
        }

        // only one-to-one matches: when two mills share a key on either side, which is which is a guess
        $moves = [];
        foreach ($byKey as $key => $millIds) {
            if (\count($millIds) === 1 && \count($oldMatchIds[$key] ?? []) === 1) {
                $moves[$millIds[0]] = $oldMatchIds[$key][0];
            }
        }

        // an old URL nobody else holds now: always true unless something outside this import took it meanwhile
        $taken = Mill::withoutGlobalScopes()->whereIn('match_id', $moves)->pluck('match_id')->all();
        $moves = array_diff($moves, $taken);

        foreach ($moves as $millId => $matchId) {
            // a query, not save(): a mill's own update would log an edit and re-run its save hooks
            Mill::withoutGlobalScopes()->whereKey($millId)->update(['match_id' => $matchId]);
        }

        return \count($moves);
    }

    /**
     * @return array<string, list<string>> identity key => match_ids
     */
    protected function matchIdsByIdentity(Builder $mills): array
    {
        $matchIds = (clone $mills)->pluck('match_id', 'id');
        $byKey = [];
        foreach ($this->identities($mills) as $millId => $key) {
            $byKey[$key][] = $matchIds[$millId];
        }

        return $byKey;
    }

    /**
     * What makes two mills from different imports the same mill: the state's own row ID when both imports
     * recorded one (Florida's spreadsheet has them), otherwise the mill's name and county. ArcGIS OBJECTIDs
     * aren't used: a republished layer can number its features afresh.
     *
     * @return array<int, string> mill id => identity key
     */
    protected function identities(Builder $mills): array
    {
        return (clone $mills)
            ->with(['import:id,config', 'millRawImport:id,raw_feature_id'])
            ->get(['id', 'mill_name', 'county_id', 'county_name', 'import_id', 'mill_raw_import_id'])
            ->mapWithKeys(function (Mill $mill): array {
                $idColumn = $mill->import?->config['source_id_column'] ?? null;
                $sourceId = $mill->millRawImport?->raw_feature_id;
                if ($idColumn !== null && filled($sourceId)) {
                    return [$mill->id => "source:{$idColumn}:{$sourceId}"];
                }

                $county = $mill->county_id ?? Str::slug((string) $mill->county_name);

                return [$mill->id => 'name:'.Str::slug((string) $mill->mill_name).'|'.$county];
            })
            ->all();
    }

    /**
     * One activity log entry per import. Mills aren't logged one by one while an import works on them
     * (Mill::skipsAudit()), and both publishing and removing them are bulk queries.
     *
     * @param  array<int, string>  $removed  id => name of the mills this import replaced
     * @param  int  $keptUrls  how many of the new mills took over a replaced mill's URL
     */
    protected function logSummary(?Import $import, array $removed, int $keptUrls = 0): void
    {
        $published = Mill::withoutGlobalScope(ApprovedScope::class)->where('import_id', $this->importId)->count();

        $logger = activity()->useLog(ActivitySource::IMPORT);
        if ($import) {
            $logger->performedOn($import)->causedBy($import->user_id ? User::find($import->user_id) : null);
        }

        $logger
            ->event('finalized')
            ->withProperties([
                'import_id' => $this->importId,
                'state_id' => $this->stateId,
                'published' => $published,
                'removed' => count($removed),
                'removed_mills' => $removed,
                'kept_urls' => $keptUrls,
            ])
            ->log("Import #{$this->importId} published {$published} mills".($removed ? ' and removed '.count($removed) : ''));
    }
}
