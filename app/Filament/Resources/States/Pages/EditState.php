<?php

namespace App\Filament\Resources\States\Pages;

use App\Filament\Resources\States\StateResource;
use App\Models\State;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;

class EditState extends EditRecord
{
    protected static string $resource = StateResource::class;

    /**
     * The hero image before this save, so a replaced or removed one can be deleted from disk afterward
     * (as Backpack's withFiles did).
     */
    private ?string $previousHeroImage = null;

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

    protected function beforeSave(): void
    {
        $this->previousHeroImage = $this->getRecord()->statePage()->value('hero_img_dt');
    }

    protected function afterSave(): void
    {
        $current = $this->getRecord()->statePage()->value('hero_img_dt');

        if (filled($this->previousHeroImage) && $this->previousHeroImage !== $current) {
            Storage::disk('public')->delete($this->previousHeroImage);
        }
    }
}
