<?php

namespace App\Filament\Resources\PageSeos;

use App\Filament\Concerns\UsesTablePermissions;
use App\Filament\Resources\PageSeos\Pages\ManagePageSeos;
use App\Models\PageSeo;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

/**
 * Admin overrides of a static page's title, description and social share image. Blank fields fall back to the
 * page's own defaults (PageSeo::resolve()). One override per page.
 */
class PageSeoResource extends Resource
{
    use UsesTablePermissions;

    protected static ?string $model = PageSeo::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?string $navigationLabel = 'Page SEO';

    protected static ?string $modelLabel = 'page SEO override';

    protected static ?string $pluralModelLabel = 'page SEO overrides';

    protected static ?string $slug = 'page-seo';

    public static function pageLabel(?string $routeName): string
    {
        return PageSeo::MANAGED_ROUTES[$routeName] ?? (string) $routeName;
    }

    /**
     * A social share image upload, on the public disk under seo/ (PageSeo::imageUrl() makes it a URL).
     * Also used for the state pages' SEO.
     */
    public static function shareImageUpload(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->label('Social share image')
            ->image()
            ->disk('public')
            ->directory('seo')
            ->visibility('public')
            ->maxSize(5120)
            ->columnSpanFull();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('route_name')
                ->label('Page')
                ->options(PageSeo::MANAGED_ROUTES)
                // one override per page: pages that already have one can't be picked again
                ->disableOptionWhen(fn (string $value, ?PageSeo $record): bool => $value !== $record?->route_name
                    && PageSeo::where('route_name', $value)->exists())
                ->unique(ignoreRecord: true)
                ->required()
                ->native(false)
                ->helperText('Which page this override applies to.')
                ->columnSpanFull(),
            TextInput::make('title')
                ->label('Title override')
                ->maxLength(255)
                ->helperText("Leave blank to use the page's own default title.")
                ->columnSpanFull(),
            Textarea::make('description')
                ->label('Description override')
                ->rows(3)
                ->helperText("Leave blank to use the page's own default description, or the site-wide default if it has none. Search results usually show about 155 characters.")
                ->columnSpanFull(),
            static::shareImageUpload('og_image')
                ->helperText('Shown when the page is shared on social media. Leave blank to use the site logo.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        // the image before an edit, within the save's request
        $previousImage = null;

        return $table
            ->defaultSort('route_name')
            ->columns([
                TextColumn::make('route_name')
                    ->label('Page')
                    ->formatStateUsing(fn (?string $state): string => static::pageLabel($state))
                    ->sortable(),
                TextColumn::make('title')
                    ->placeholder('Default')
                    ->searchable(),
                TextColumn::make('description')
                    ->placeholder('Default')
                    ->limit(80)
                    ->wrap(),
                ImageColumn::make('og_image')
                    ->label('Share image')
                    ->disk('public')
                    ->imageHeight(32)
                    // the cell is the row's edit button: the image is its name
                    ->extraImgAttributes(fn (PageSeo $record): array => ['alt' => 'Share image for '.static::pageLabel($record->route_name)])
                    ->placeholder('Site logo')
                    ->toggleable(),
            ])
            ->recordActions([
                // like Backpack's withFiles: a replaced, removed or deleted image's file is deleted
                EditAction::make()
                    ->before(function (PageSeo $record) use (&$previousImage): void {
                        $previousImage = $record->getOriginal('og_image');
                    })
                    ->after(function (PageSeo $record) use (&$previousImage): void {
                        if (filled($previousImage) && $previousImage !== $record->og_image) {
                            Storage::disk('public')->delete($previousImage);
                        }
                    }),
                DeleteAction::make()
                    ->after(fn (PageSeo $record) => filled($record->og_image) && Storage::disk('public')->delete($record->og_image)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePageSeos::route('/'),
        ];
    }
}
