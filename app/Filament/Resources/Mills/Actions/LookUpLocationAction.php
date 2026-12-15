<?php

namespace App\Filament\Resources\Mills\Actions;

use App\Filament\Resources\Mills\MillResource;
use App\Models\Mill;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * Mills → Look up location: queue a fresh geocoding lookup (Mill::queueGeocodeLookup()), for one mill from its
 * view and edit pages, or for the selected mills on the list. Meant for the "Not on the map", "Map pin may be wrong"
 * and "No county" lists in Mills needing attention. Needs permission to edit the mill.
 * The lookup runs on the queue, so the notification only says it's queued.
 */
class LookUpLocationAction
{
    public static function make(): Action
    {
        return Action::make('lookUpLocation')
            ->label('Look up location')
            ->icon(Heroicon::OutlinedMapPin)
            ->color('gray')
            ->visible(fn (Mill $record): bool => MillResource::canEdit($record) && static::canLookUp($record))
            ->authorize(fn (Mill $record): bool => MillResource::canEdit($record))
            ->action(function (Mill $record): void {
                if (! $record->queueGeocodeLookup()) {
                    Notification::make()->warning()->title('Nothing to look up')
                        ->body('Add an address or map coordinates first.')->send();

                    return;
                }

                Notification::make()->success()->title('Location lookup queued')
                    ->body('The address, map location and county update in a minute or two. Refresh to see them. '
                        .'If they don’t change, the address couldn’t be found.')
                    ->send();
            });
    }

    public static function bulk(): BulkAction
    {
        return BulkAction::make('lookUpLocations')
            ->label('Look up locations')
            ->icon(Heroicon::OutlinedMapPin)
            ->authorize(fn (): bool => MillResource::getAuthorizationResponse('update')->allowed())
            ->requiresConfirmation()
            ->modalHeading('Look up locations for the selected mills?')
            ->modalDescription('Each mill is looked up with the geocoding service in the background. Mills with '
                .'neither an address nor map coordinates are skipped.')
            ->modalSubmitActionLabel('Look up')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records): void {
                $queued = $records->filter(fn (Mill $mill): bool => MillResource::canEdit($mill) && $mill->queueGeocodeLookup())->count();
                $skipped = $records->count() - $queued;

                Notification::make()
                    ->status($queued > 0 ? 'success' : 'warning')
                    ->title($queued > 0 ? trans_choice('{1} Location lookup queued for 1 mill|[2,*] Location lookups queued for :count mills', $queued) : 'Nothing to look up')
                    ->body($skipped > 0
                        ? trans_choice('{1} Skipped 1 mill with no address or map coordinates.|[2,*] Skipped :count mills with no address or map coordinates.', $skipped)
                        : 'Results show up in a minute or two.')
                    ->send();
            });
    }

    /**
     * GeocodeMill needs an address or coordinates to work from.
     */
    private static function canLookUp(Mill $mill): bool
    {
        return $mill->hasAddress() || $mill->hasLatLng();
    }
}
