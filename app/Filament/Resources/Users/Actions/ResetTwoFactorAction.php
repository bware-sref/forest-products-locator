<?php

namespace App\Filament\Resources\Users\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Users → Reset two-factor: for someone who has lost both their authenticator app and their recovery codes.
 * Clears their two-factor sign-in, so they set it up again the next time they sign in. Superadmins only.
 * The activity log records the reset as two-factor going from on to off, never the secret.
 */
class ResetTwoFactorAction
{
    public static function make(): Action
    {
        return Action::make('resetTwoFactor')
            ->label('Reset two-factor')
            ->icon(Heroicon::OutlinedKey)
            ->color('danger')
            ->visible(fn (User $record): bool => static::allowed() && filled($record->getAppAuthenticationSecret()))
            ->authorize(fn (): bool => static::allowed())
            ->requiresConfirmation()
            ->modalHeading(fn (User $record): string => "Reset two-factor sign-in for {$record->name}?")
            ->modalDescription('Their authenticator app and recovery codes will stop working. The next time they sign in, '
                .'they\'ll be asked to set up two-factor sign-in again. Only do this once you\'re sure the request '
                .'really comes from them.')
            ->modalSubmitActionLabel('Reset')
            ->action(function (User $record): void {
                $record->resetAppAuthentication();

                Notification::make()
                    ->success()
                    ->title('Two-factor sign-in reset')
                    ->body("{$record->name} will set it up again the next time they sign in.")
                    ->send();
            });
    }

    private static function allowed(): bool
    {
        return (bool) auth()->user()?->isSuper();
    }
}
