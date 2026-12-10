<?php

namespace App\Filament\Resources\Mills;

use App\Filament\Concerns\ScopesToAgentState;
use App\Filament\Concerns\UsesTablePermissions;
use App\Filament\Resources\Mills\Pages\CreateMill;
use App\Filament\Resources\Mills\Pages\EditMill;
use App\Filament\Resources\Mills\Pages\ListMills;
use App\Filament\Resources\Mills\Pages\ViewMill;
use App\Filament\Resources\Mills\Schemas\MillForm;
use App\Filament\Resources\Mills\Schemas\MillInfolist;
use App\Filament\Resources\Mills\Tables\MillsTable;
use App\Models\Mill;
use App\Models\Scopes\ApprovedScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class MillResource extends Resource
{
    use ScopesToAgentState;
    use UsesTablePermissions;

    protected static ?string $model = Mill::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Mills';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'mill_name';

    /**
     * The public site only shows approved mills (ApprovedScope); admins need all of them, or a mill set to
     * Pending can't be found again to approve it. State Agents only get their own state's mills.
     */
    public static function getEloquentQuery(): Builder
    {
        return static::scopeToAgentState(
            parent::getEloquentQuery()->withoutGlobalScope(ApprovedScope::class),
        );
    }

    public static function form(Schema $schema): Schema
    {
        return MillForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return MillInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MillsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMills::route('/'),
            'create' => CreateMill::route('/create'),
            'view' => ViewMill::route('/{record}'),
            'edit' => EditMill::route('/{record}/edit'),
        ];
    }
}
