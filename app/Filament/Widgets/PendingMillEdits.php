<?php

namespace App\Filament\Widgets;

use App\Models\MillEdit;
use App\Models\Scopes\ApprovedScope;
use App\Models\State;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Dashboard list of mill edits and new businesses waiting for review: every state for Superadmins and
 * Administrators, their own state for State Agents. Reviewing happens on the existing public review page (the one
 * the review emails link to), so approving and rejecting stay in one place.
 */
class PendingMillEdits extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    /** @var array<int, string>|null state id => name, for new businesses (they have no mill to ask) */
    private ?array $stateNames = null;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->isSuper() || $user->isAdmin() || $user->isStateAgent());
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Pending mill edits')
            ->description('Suggested changes and new businesses waiting for review, oldest first.')
            ->query(fn (): Builder => $this->pendingEdits())
            ->defaultSort('created_at')
            // reviews happen in another tab (or from the emails): drop the ones done since
            ->poll('30s')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            // the review page is the public site's, with no way back here: keep the dashboard open
            ->recordUrl(fn (MillEdit $record): ?string => static::reviewUrl($record), shouldOpenInNewTab: true)
            ->emptyStateHeading('Nothing waiting for review')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->columns([
                TextColumn::make('mill')
                    ->label('Mill')
                    ->state(fn (MillEdit $record): ?string => $record->millName())
                    ->description(fn (MillEdit $record): ?string => match (true) {
                        static::reviewUrl($record) === null => 'No review page: submitted before review links existed',
                        $record->isNewMill() => 'New business',
                        default => null,
                    }),
                TextColumn::make('state')
                    ->state(fn (MillEdit $record): ?string => $this->stateName($record)),
                TextColumn::make('changes')
                    ->label('Changes')
                    ->state(fn (MillEdit $record): ?string => $this->changedFields($record))
                    ->wrap(),
                TextColumn::make('submitter_email')->label('Submitted by'),
                TextColumn::make('created_at')->label('Submitted')->since()->dateTimeTooltip()->sortable(),
            ])
            ->recordActions([
                Action::make('review')
                    ->label('Review')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (MillEdit $record): ?string => static::reviewUrl($record), shouldOpenInNewTab: true)
                    // says which mill, and that it opens a new tab; starts with the visible "Review" (WCAG 2.5.3)
                    ->extraAttributes(fn (MillEdit $record): array => ['aria-label' => 'Review '.$record->millName().' (opens in a new tab)'])
                    ->visible(fn (MillEdit $record): bool => static::reviewUrl($record) !== null),
            ]);
    }

    /**
     * The public review page, or null for an edit without a review hash (made before edits got one on creation).
     */
    public static function reviewUrl(MillEdit $record): ?string
    {
        return filled($record->review_hash) ? route('mill-edits.show', $record) : null;
    }

    protected function pendingEdits(): Builder
    {
        $user = auth()->user();
        $query = MillEdit::query()
            ->pending()
            ->with(['mill' => fn ($mill) => $mill->withoutGlobalScope(ApprovedScope::class)->with('state:id,name')]);

        return $user instanceof User && $user->isStateAgent() ? $query->forState($user->state_id) : $query;
    }

    protected function stateName(MillEdit $record): ?string
    {
        if ($record->mill) {
            return $record->mill->state?->name;
        }

        $this->stateNames ??= State::pluck('name', 'id')->all();

        return $this->stateNames[$record->getChanges()['state_id'] ?? null] ?? null;
    }

    /**
     * "Email, Web Site": the fields an edit changes. A new business proposes every field, so it gets none.
     */
    protected function changedFields(MillEdit $record): ?string
    {
        if ($record->isNewMill()) {
            return null;
        }

        // the diff holds only what changed; the changes hold the whole form ("state_id" reads as "State")
        $fields = array_keys($record->getDiff());

        return $fields === [] ? null : collect($fields)->map(fn (string $field): string => Str::headline(Str::chopEnd($field, '_id')))->join(', ');
    }
}
