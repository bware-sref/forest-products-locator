<?php

namespace App\Console\Commands\Concerns;

use App\Models\AlertMarker;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * The admin panel's side of a queue alert: a notice under the bell for each Superadmin. Used with
 * ResolvesReviewRecipients.
 */
trait NotifiesSuperadminsInPanel
{
    /**
     * At most once per cooldown. Written straight away: Filament's database notification is queued by default, and the
     * queue may be what's broken. A failure here is reported and doesn't stop the email.
     */
    protected function notifyInPanel(AlertMarker $marker, int $cooldownMinutes, string $title, string $body, string $linkLabel, string $url): void
    {
        if ($marker->panel_notified_at?->gt(now()->subMinutes($cooldownMinutes))) {
            return;
        }

        $notification = Notification::make()
            ->danger()
            ->title($title)
            ->body($body)
            ->actions([
                Action::make('view')->label($linkLabel)->button()->url($url)->markAsRead(),
            ]);

        rescue(function () use ($marker, $notification): void {
            foreach ($this->superadminUsers() as $user) {
                $user->notifyNow($notification->toDatabase());
            }

            $marker->fill(['panel_notified_at' => now()])->save();
        });
    }
}
