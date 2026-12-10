<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Database\Factories\PageSeoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin IdeHelperPageSeo
 */
class PageSeo extends Model
{
    use Concerns\AuditsChanges;
    use CrudTrait;

    /** @use HasFactory<PageSeoFactory> */
    use HasFactory;

    /**
     * Static pages that support an SEO override: route name => label. Keep in sync with the
     * `seo_for`/`PageSeo::resolve()` call sites in routes/web.php and the
     * relevant controllers -- an entry here with no matching call site (or
     * vice versa) is silently inert.
     */
    public const array MANAGED_ROUTES = [
        'home' => 'Home',
        'about-us' => 'About Us',
        'accessibility' => 'Accessibility',
        'sitemap' => 'Sitemap',
        'faqs' => 'FAQs',
        'contact' => 'Contact',
        'add-business' => 'Add a Business',
        'mill-list' => 'Mill List',
        'mill-map' => 'Mill Map',
        'state-resources' => 'State Resources',
    ];

    protected $fillable = [
        /**
         * FFS, this should have been relative path or URL instead of route_name because route_name is not unique.
         * E.g., "mills.show" is the route name for every individual mill page, but "/mill-list/a-a-mills" is unique.
         * Also, I just noticed that MillController::index() uses the incorrect route name "mill-list" instead of
         * "mills.index"
         * In any case, the solution for state pages is perhaps to add SEO fields to one of the StatePage models, e.g., StatePage.
         */
        'route_name',
        'title',
        'description',
        'og_image',
    ];

    /**
     * Resolve SEO metadata for a static page, layering an admin-managed
     * override (if one exists for $routeName) on top of the page's own
     * code-defined defaults, on top of the site-wide default description.
     *
     * @return array{title: string, description: string, image: ?string}
     */
    public static function resolve(string $routeName, string $defaultTitle, ?string $defaultDescription = null): array
    {
        $record = static::query()->where('route_name', $routeName)->first();

        return [
            'title' => $record?->title ?: $defaultTitle,
            'description' => $record?->description ?: $defaultDescription ?: config('seo.default_description'),
            'image' => static::imageUrl($record?->og_image),
        ];
    }

    /**
     * The absolute URL of a share image (og:image needs one). Uploads are paths on the public disk; values typed
     * into the old text field may be absolute or app-relative URLs.
     */
    public static function imageUrl(?string $value): ?string
    {
        return match (true) {
            blank($value) => null,
            str_starts_with($value, 'http://'), str_starts_with($value, 'https://') => $value,
            str_starts_with($value, '/') => url($value),
            default => url(Storage::disk('public')->url($value)),
        };
    }
}
