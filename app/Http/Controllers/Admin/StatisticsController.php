<?php

namespace App\Http\Controllers\Admin;

use App\Statistics\StatisticsPages;
use App\Statistics\StatsAccess;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Admin Statistics: Overview (region), By State (one state), Submissions, Activity, Similar Names, and Compare States.
 *
 * Everything takes statistics.see. Compare States, which puts states' completeness and review times side by side,
 * also takes statistics.compare_states. State Agents can open By State for their own state only.
 * The numbers come from App\Statistics\StatisticsPages, shared with the Filament panel; this controller checks
 * access and picks the view.
 */
class StatisticsController extends Controller
{
    public function index()
    {
        $access = $this->authorizeStats();

        return $this->page('index', $access, (new StatisticsPages($access))->overview());
    }

    public function state(?string $state = null)
    {
        $access = $this->authorizeStats();
        // the state picker submits ?state=
        $state ??= request()->query('state');
        $selected = $access->resolveState($state);
        if (! $selected) {
            abort($state === null ? 404 : 403);
        }

        return $this->page('state', $access, (new StatisticsPages($access))->state($selected));
    }

    public function submissions(Request $request)
    {
        $access = $this->authorizeStats();

        return $this->page('submissions', $access,
            (new StatisticsPages($access))->submissions($access->filterState($request->query('state'))));
    }

    public function activity(Request $request)
    {
        $access = $this->authorizeStats();

        return $this->page('activity', $access,
            (new StatisticsPages($access))->activity($access->filterState($request->query('state'))));
    }

    public function compare()
    {
        $access = $this->authorizeStats();
        abort_unless($access->canCompareStates(), 403);

        return $this->page('compare', $access, (new StatisticsPages($access))->compare());
    }

    /**
     * Mill type and wood species names that may be the same thing written differently: candidates for stakeholders
     * to discuss merging. Read-only; merging also needs the import mappers updated.
     */
    public function similar()
    {
        $access = $this->authorizeStats();

        return $this->page('similar', $access, (new StatisticsPages($access))->similar());
    }

    private function authorizeStats(): StatsAccess
    {
        abort_unless(backpack_user()?->can('statistics.see'), 403);

        return StatsAccess::current();
    }

    private function page(string $view, StatsAccess $access, array $data)
    {
        $title = $data['title'];

        return view("admin.statistics.{$view}", [
            ...$data,
            'title' => "{$title} :: Statistics",
            'heading' => $title,
            'breadcrumbs' => [
                trans('backpack::crud.admin') => backpack_url('dashboard'),
                'Statistics' => backpack_url('statistics'),
                $title => false,
            ],
            'access' => $access,
            'current' => $view,
        ]);
    }
}
