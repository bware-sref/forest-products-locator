<?php

namespace App\Filament\Resources\States\RelationManagers;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Like Backpack's withFiles, a replaced, removed or deleted icon's file is deleted from disk.
 */
class StateForestTypesRelationManager extends StateSectionRelationManager
{
    protected static string $relationship = 'stateForestTypes';

    protected static ?string $title = 'Forest Types';

    protected static ?string $modelLabel = 'forest type';

    protected static ?string $recordTitleAttribute = 'title';

    /**
     * The icon before an edit, within the save's request.
     */
    protected ?string $previousIcon = null;

    public static function permissionTable(): string
    {
        return 'state_forest_types';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(255)->columnSpanFull(),
            Textarea::make('description')->rows(3)->columnSpanFull(),
            FileUpload::make('icon')
                ->disk('public')
                ->visibility('public')
                ->acceptedFileTypes(['image/svg+xml', 'image/png'])
                ->maxSize(1024)
                ->helperText('SVG or PNG icon shown alongside this forest type.')
                ->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $this->sectionTable($table)
            ->columns([
                ImageColumn::make('icon')
                    ->disk('public')
                    ->imageHeight(32)
                    // the cell is the row's edit button: the image is its name
                    ->extraImgAttributes(fn ($record): array => ['alt' => "{$record->title} icon"]),
                TextColumn::make('title'),
                TextColumn::make('description')->limit(80)->wrap(),
            ])
            ->recordActions([
                EditAction::make()
                    ->before(fn (Model $record) => $this->previousIcon = $record->getOriginal('icon'))
                    ->after(function (Model $record): void {
                        if (filled($this->previousIcon) && $this->previousIcon !== $record->icon) {
                            Storage::disk('public')->delete($this->previousIcon);
                        }
                    }),
                DeleteAction::make()
                    ->after(fn (Model $record) => filled($record->icon) && Storage::disk('public')->delete($record->icon)),
            ]);
    }
}
