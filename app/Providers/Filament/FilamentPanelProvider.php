<?php

namespace App\Providers\Filament;

use App\Filament\Support\UploadedFileName;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\Activitylog\CauserResolver;

class FilamentPanelProvider extends PanelProvider
{
    /**
     * The brand green, shade by shade. Color::hex('#475044') can't be used: the color is so muted (OKLCH chroma 0.023)
     * that Filament's generator made a pure gray palette, and white on its dark-mode buttons was 3.9:1.
     *
     * Anchored on the Backpack tokens (resources/css/fpn-backpack-color-palette.css): 600 is --fpn-nature-deep, which
     * Filament puts behind white text on buttons and uses for links in light mode; 400 is --fpn-sage, dark mode's links
     * and text. The rest share their hue (OKLCH 137.86). Contrast, white text on 600 / 500: 8.40 / 5.94;
     * 600 on white: 8.40; 400 on the dark cards (gray-900) 9.52.
     */
    private const array PRIMARY = [
        50 => '#f5f8f4',
        100 => '#ebf0e9',
        200 => '#d9e3d6',
        300 => '#c7d4c2',
        400 => '#b5c2ad', // --fpn-sage
        500 => '#5c6758',
        600 => '#475044', // --fpn-nature-deep
        700 => '#394136',
        800 => '#2c332a',
        900 => '#21261f',
        950 => '#111510',
    ];

    public function boot(): void
    {
        /**
         * Clickable rows make every cell a link (or a button, for modal edits), so an empty cell is a link with no
         * name to screen readers (axe: link-name / button-name). Show a dash; screen readers hear "None". Columns
         * that set their own placeholder ("Default", ...) keep it.
         */
        $none = new HtmlString('<span aria-hidden="true">—</span><span class="fi-sr-only">None</span>');
        TextColumn::configureUsing(fn (TextColumn $column) => $column->placeholder($none));
        ImageColumn::configureUsing(fn (ImageColumn $column) => $column->placeholder($none));

        // after Filament's own styles: placeholder contrast, see the file
        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            fn (): string => '<link rel="stylesheet" href="'.e(asset('assets/css/admin/filament-panel.css')).'?v='.@filemtime(public_path('assets/css/admin/filament-panel.css')).'">',
        );

        // uploads keep a readable name, like Backpack's ("georgia-share-a7Kq.png"), instead of a 40-character hash
        FileUpload::configureUsing(fn (FileUpload $upload) => $upload
            ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => UploadedFileName::for($file)));

        /**
         * config('activitylog.default_auth_driver') is 'backpack', so on Filament requests (web guard) activity would
         * be logged with no causer. Only while Filament is serving: resolve the default causer from the web guard.
         * resolveUsing() rather than setCauser() so an explicit causedBy($someone) still wins.
         */
        Filament::serving(function (): void {
            app(CauserResolver::class)->resolveUsing(fn (Model|int|string|null $subject): ?Model => match (true) {
                $subject instanceof Model => $subject,
                $subject === null => auth()->user(),
                default => auth()->getProvider()->retrieveById($subject),
            });
        });
    }

    public function panel(Panel $panel): Panel
    {
        /**
         * Trial panel running alongside Backpack (/admin) on branch spike/filament.
         * Uses the `web` guard, which is where all Spatie roles/permissions live,
         * so $user->can() works here without Backpack's backpack_user() workaround.
         * Logging into Backpack does not log you in here (separate guards).
         */
        return $panel
            ->id('filament')
            ->path('filament')
            ->login()
            ->brandName('FPN Admin (Filament trial)')
            ->colors([
                'primary' => self::PRIMARY,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
