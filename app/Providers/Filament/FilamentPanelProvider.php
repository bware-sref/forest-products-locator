<?php

namespace App\Providers\Filament;

use App\Enums\UserRoles;
use App\Filament\Support\UploadedFileName;
use Filament\Auth\MultiFactor\App\AppAuthentication;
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
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class FilamentPanelProvider extends PanelProvider
{
    /**
     * The brand green, shade by shade. Color::hex('#475044') can't be used: the color is so muted (OKLCH chroma 0.023)
     * that Filament's generator made a pure gray palette, and white on its dark-mode buttons was 3.9:1.
     *
     * Anchored on the brand colors (the old Backpack theme's tokens): 600 is "nature deep" #475044, which
     * Filament puts behind white text on buttons and uses for links in light mode; 400 is "sage" #b5c2ad, dark mode's links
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
    }

    public function panel(Panel $panel): Panel
    {
        /**
         * The admin panel. Uses the `web` guard, which is where all Spatie roles/permissions live.
         */
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            // Profile (user menu): change your name, email or password (both need your current password), and
            // manage two-factor sign-in: new recovery codes, or moving it to a new phone.
            ->profile(isSimple: false)
            // Everyone signs in with a code from an authenticator app as well as their password; whoever hasn't set
            // it up yet is sent to do so first. Recovery codes cover a lost phone; a Superadmin can reset it too.
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: true)
            // the bell: queue alerts, which only Superadmins are sent
            ->databaseNotifications(fn (): bool => (bool) auth()->user()?->hasRole(UserRoles::SUPER->value))
            ->brandName('FPN Admin')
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
