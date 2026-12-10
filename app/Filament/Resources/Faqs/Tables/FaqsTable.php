<?php

namespace App\Filament\Resources\Faqs\Tables;

use App\Models\Faq;
use App\Models\Scopes\PublishedDateScope;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class FaqsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('order')
            // Drag-and-drop ordering writes straight to faqs.order.
            ->reorderable('order')
            ->columns([
                TextColumn::make('question')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('order')
                    ->label('Sort Weight')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('status')
                    ->state(fn ($record): string => self::statusOf($record->published_at, $record->unpublished_at))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Published' => 'success',
                        'Scheduled' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('published_at')
                    ->label('Publish At')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('unpublished_at')
                    ->label('Unpublish At')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'published' => 'Published',
                        'scheduled' => 'Scheduled',
                        'expired' => 'Unpublished',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $now = now();

                        return match ($data['value'] ?? null) {
                            // exactly what the public site shows
                            'published' => tap($query, fn (Builder $q) => (new PublishedDateScope)->apply($q, new Faq)),
                            'scheduled' => $query->where('published_at', '>', $now),
                            'expired' => $query->where('unpublished_at', '<', $now),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Faq has no date casts (adding them would change the public site's JSON), so parse here.
     */
    private static function statusOf(?string $publishedAt, ?string $unpublishedAt): string
    {
        $now = now();
        $publishedAt = $publishedAt ? Carbon::parse($publishedAt) : null;
        $unpublishedAt = $unpublishedAt ? Carbon::parse($unpublishedAt) : null;

        // mirrors PublishedDateScope: visible from published_at through unpublished_at, inclusive
        if ($unpublishedAt && $unpublishedAt->lt($now)) {
            return 'Unpublished';
        }

        if ($publishedAt && $publishedAt->gt($now)) {
            return 'Scheduled';
        }

        return 'Published';
    }
}
