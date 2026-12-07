<?php

namespace App\Filament\Resources\States\Pages;

use App\Filament\Resources\States\StateResource;
use App\Models\State;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditState extends EditRecord
{
    protected static string $resource = StateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // states.mills and counties restrict on delete: only a state with neither can go
            DeleteAction::make()
                ->hidden(fn (State $record): bool => $record->mills()->withoutGlobalScopes()->exists() || $record->counties()->exists()),
        ];
    }

    /**
     * The disabled State tab isn't submitted, but Livewire state can be tampered with.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! StateResource::canEditStateFields()) {
            return [];
        }

        return $data;
    }
}
