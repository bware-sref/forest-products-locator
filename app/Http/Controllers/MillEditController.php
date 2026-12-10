<?php

namespace App\Http\Controllers;

use App\Enums\PublicationStatus;
use App\Jobs\ProcessMill;
use App\Jobs\SendMillEditApprovalNotice;
use App\Jobs\SendMillEditRejectionNotice;
use App\Mail\MillAddNotification;
use App\Mail\MillEditNotification;
use App\Models\Mill;
use App\Models\MillEdit;
use App\Models\Scopes\ApprovedScope;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MillEditController extends Controller
{
    /**
     * Approve a MillEdit
     */
    public function approve(MillEdit $millEdit)
    {
        if ($millEdit->status !== PublicationStatus::Pending) {
            return self::alreadyReviewed($millEdit);
        }

        /**
         * I think it might be as simple as using fill(), then looping over the N_to_N relations.
         * In any case, that stuff should go in a model method.
         * I suppose we should wrap this in try{}
         *
         * Hmm...we need to send this to ProcessMill if the address changed, or if it's a new Mill.
         */
        try {
            $millEdit->approve();
        } catch (Throwable $e) {
            $msg = "Failed to process approval of MillEdit #{$millEdit->id}!";
            Log::error("\n".self::class."::approve():\n{$msg}", [
                "\nerror\n" => $e->getMessage(),
                "\nmillEdit\n" => $millEdit->toArray(),
            ]);
            Inertia::flash([
                'type' => 'error',
                'message' => $msg,
            ]);

            return to_route('mill-edits.show', $millEdit);
        }

        /**
         * Dispatch a ProcessMill job to make sure coordinates, et al, are filled in.
         *
         * @todo test it
         * Yeah, I think we need to refresh the $millEdit before dispatching.
         */
        $millEdit->refresh();
        ProcessMill::dispatch($millEdit->mill);

        $msg = "Approved MillEdit #{$millEdit->id} for Mill #{$millEdit->mill->id}.";
        Log::debug("\n".self::class."::approve():\n{$msg}");

        /**
         * trigger sending MillEditApprovalNotice
         */
        SendMillEditApprovalNotice::dispatch($millEdit);

        return self::reviewedNow($millEdit);
    }

    public function reject(Request $request, MillEdit $millEdit)
    {
        if ($millEdit->status !== PublicationStatus::Pending) {
            return self::alreadyReviewed($millEdit);
        }

        $reason = $request->input('rejection_reason', null);

        if (! $millEdit->reject($reason)) {
            /**
             * What to do if it fails?
             */
            $msg = "Failed to reject MillEdit #{$millEdit->id}";
            Log::error("\n".self::class."::rejected():\n{$msg}");
            Inertia::flash([
                'type' => 'error',
                'message' => $msg,
            ]);

            return to_route('mill-edits.show', $millEdit);
        }

        $msg = "Rejected MillEdit #{$millEdit->id}.";
        Log::debug("\n".self::class."::rejected():\n{$msg}\n");

        /**
         * trigger sending rejection notice.
         */
        SendMillEditRejectionNotice::dispatch($millEdit);

        return self::reviewedNow($millEdit);
    }

    /**
     * Perhaps we should pull Mill::create(), store(), edit(), update() into this controller?
     * I say that because those methods actually act on (or soon will) MillEdit models instead of Mills.
     */

    /**
     * show() shows the differences along with approve and reject buttons.
     *
     * @return Response
     */
    public function show(MillEdit $millEdit)
    {
        if ($millEdit->status !== PublicationStatus::Pending) {
            return $this->result($millEdit);
        }

        /**
         * we need this for all paths
         */
        $submitted = $millEdit->prepareSubmitted();

        /**
         * If there's no mill, this is a new mill submission
         */
        if ($millEdit->isNewMill()) {
            return Inertia::render('review-new-mill', [
                'submitted' => $submitted,
                'millEdit' => $millEdit,
            ]);
        }

        /**
         * We extracted the mess below into a MillEdit model method.
         */
        $original = $millEdit->originalMill();

        return Inertia::render('mill-edit-show', [
            'original' => $original,
            'submitted' => $submitted,
            'millEdit' => $millEdit,
            // I don't think we need changes or diff in the view
        ]);
    }

    /**
     * Preview a MillEdit notification email.
     * Note: this route is only defined when the environment is 'local'.
     *
     * @return MillAddNotification | MillEditNotification
     */
    public function previewNotification(MillEdit $millEdit)
    {
        if ($millEdit->isNewMill()) {
            return new MillAddNotification($millEdit);
        }

        return new MillEditNotification($millEdit);
    }

    /**
     * Should we just pass the status?
     *
     * @return void
     */
    /**
     * What a reviewed edit's review link shows: approved or rejected, when, and where to go next. Only to whoever
     * just reviewed it (they may have come from an email, without logging in) and to logged-in admins; anyone else
     * gets the 404 a reviewed edit always got, so a forwarded link says nothing.
     */
    protected function result(MillEdit $millEdit): Response
    {
        $reviewedNow = session('reviewed_now') === $millEdit->id;
        if (! $reviewedNow && ! self::isAdmin()) {
            abort(404);
        }

        $mill = $millEdit->mill_id ? Mill::withoutGlobalScope(ApprovedScope::class)->find($millEdit->mill_id) : null;
        // millName() reads the relation, which would skip a mill that isn't published
        $millEdit->setRelation('mill', $mill);

        return Inertia::render('review-result', [
            'status' => $millEdit->status->value,
            'reviewedNow' => $reviewedNow,
            'reviewedAt' => $millEdit->reviewed_at?->toIso8601String(),
            'rejectionReason' => $millEdit->rejection_reason,
            'millName' => $millEdit->millName(),
            'isNewMill' => $millEdit->isNewMill(),
            // only a published mill has a public page
            'millUrl' => $mill?->status === PublicationStatus::Approved ? route('mills.show', $mill) : null,
            'dashboardUrl' => self::isAdmin() ? url('/filament') : null,
        ]);
    }

    /**
     * After approving or rejecting: the review link again, which now shows the result.
     */
    protected static function reviewedNow(MillEdit $millEdit): RedirectResponse
    {
        return to_route('mill-edits.show', $millEdit)->with('reviewed_now', $millEdit->id);
    }

    /**
     * Approve or Reject on an edit someone already reviewed (two reviewers got the same email): the review link,
     * which says what happened, for admins.
     */
    protected static function alreadyReviewed(MillEdit $millEdit): RedirectResponse
    {
        Log::info(self::class.": MillEdit #{$millEdit->id} was already {$millEdit->status->value}.");

        return to_route('mill-edits.show', $millEdit);
    }

    /**
     * Logged in to either admin panel (Filament's web guard, or Backpack's own while both exist).
     */
    protected static function isAdmin(): bool
    {
        $user = auth('web')->user() ?? backpack_auth()->user();

        return $user instanceof User && $user->hasAdminAccess();
    }
}
