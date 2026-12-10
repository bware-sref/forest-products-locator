<?php

namespace App\Http\Controllers;

use App\Models\PageSeo;
use App\Models\State;
use Illuminate\Support\Str;
use Inertia\Inertia;

class StatePageController extends Controller
{
    /**
     * List southern states that have a page, linking through to each one's show page.
     */
    public function index()
    {
        $states = State::southeast()
            ->has('statePage')
            ->orderBy('name')
            ->get();

        return Inertia::render('states', [
            'pageTitle' => 'State Resources',
            /**
             * Not sure if we should try to leverage that bonkers PageSeo model or what.
             * Maybe we just add those fields to the base StatePage model?
             */
            'pageSeo' => [
                'title' => 'State Resources',
                'description' => 'Forest industry information, contacts, and resources organized by state.',
            ],
            'states' => $states,
        ]);
    }

    /**
     * Show the full per-state page: hero, contacts, forest overview, economic
     * impact, and forestry agency/assistance sections.
     * Everything but statePage hangs directly off state_id (see State model),
     * so it's all loaded here rather than nested under statePage.
     */
    public function show(State $state)
    {
        $state->load([
            'statePage',
            'stateContacts',
            'stateForestOverview',
            'stateForestTypes',
            'stateForestProducts',
            'stateEconomicImpact',
            'stateForestryAgency.assistanceCategories.links',
        ]);

        $page = $state->statePage;
        $title = $state->name.' Forest Products';
        $description = $page?->hero_copy
            ? Str::limit(strip_tags($page->hero_copy), 160)
            : "Forest industry information, contacts, and resources for {$state->name}.";

        return Inertia::render('state-page', [
            'pageTitle' => $title,
            // the state page's SEO overrides (StatePage seo_*), over these defaults
            'pageSeo' => [
                'title' => $page?->seo_title ?: $title,
                'description' => $page?->seo_description ?: $description,
                'image' => PageSeo::imageUrl($page?->seo_image),
            ],
            'state' => $state,
        ]);
    }
}
