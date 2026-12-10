<?php

namespace App\Filament\Resources\States\Pages;

use App\Filament\Resources\States\StateResource;
use App\Models\State;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Storage;

class EditState extends EditRecord
{
    protected static string $resource = StateResource::class;

    /**
     * Each section image before this save ("relation.column" => path), so a replaced or removed one can be
     * deleted from disk afterward (as Backpack's withFiles did).
     *
     * @var array<string, ?string>
     */
    private array $previousImages = [];

    /**
     * No <form> element around the form: the section lists (relation managers) sit inside its tabs, and their
     * modals' forms can't be nested in another form. Save calls save() directly.
     */
    public function hasFormWrapper(): bool
    {
        return false;
    }

    /**
     * Just the form: the relation managers are placed in its tabs (StateResource::form), not listed below it.
     */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
        ]);
    }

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
        $this->previousImages = $this->sectionImages();
    }

    protected function afterSave(): void
    {
        $current = $this->sectionImages();

        foreach ($this->previousImages as $key => $previous) {
            if (filled($previous) && $previous !== $current[$key]) {
                Storage::disk('public')->delete($previous);
            }
        }
    }

    /**
     * @return array<string, ?string>
     */
    private function sectionImages(): array
    {
        $images = [];

        foreach (StateResource::SECTIONS as $relation => $section) {
            if ($section['images'] === []) {
                continue;
            }

            $paths = $this->getRecord()->{$relation}()->first($section['images'])?->only($section['images']) ?? [];

            foreach ($section['images'] as $column) {
                $images["{$relation}.{$column}"] = $paths[$column] ?? null;
            }
        }

        return $images;
    }
}
