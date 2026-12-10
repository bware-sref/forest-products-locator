import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';
import { CircleCheck, CircleX } from 'lucide-react';

interface ReviewResultProps {
    status: 'approved' | 'rejected' | string;
    /** this browser just approved or rejected it (otherwise someone already had) */
    reviewedNow: boolean;
    reviewedAt: string | null;
    rejectionReason: string | null;
    millName: string | null;
    isNewMill: boolean;
    /** the mill's public page, when it has one */
    millUrl: string | null;
    /** the admin dashboard, for logged-in admins */
    dashboardUrl: string | null;
}

/**
 * What a review link shows once the submission has been approved or rejected: right after reviewing it, or when a
 * second reviewer follows the same email link.
 */
export default function ReviewResult({
    status,
    reviewedNow,
    reviewedAt,
    rejectionReason,
    millName,
    isNewMill,
    millUrl,
    dashboardUrl,
}: ReviewResultProps) {
    const approved = status === 'approved';
    const what = isNewMill ? 'new business' : 'change';
    const subject = millName ? ` for ${millName}` : '';
    const when = reviewedAt
        ? new Date(reviewedAt).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })
        : null;

    const heading = reviewedNow
        ? `${approved ? 'Approved' : 'Rejected'}`
        : `Already ${approved ? 'approved' : 'rejected'}`;
    const Icon = approved ? CircleCheck : CircleX;

    return (
        <AppLayout>
            <Head title={heading} />
            <div className="flex min-h-120 flex-col items-center bg-nature p-6 text-beluga lg:p-10">
                <div className="flex w-full max-w-xl flex-col gap-4">
                    <h1 className="flex items-center gap-3 text-3xl font-bold">
                        <Icon aria-hidden="true" className="size-8 shrink-0" />
                        {heading}
                    </h1>

                    <p className="text-lg">
                        {reviewedNow
                            ? `You ${status} this ${what}${subject}.`
                            : `This ${what}${subject} was ${status}${when ? ` on ${when}` : ''}, so there's nothing left to review.`}
                        {reviewedNow && approved && ' The person who submitted it will get an email, and the mill page updates shortly.'}
                        {reviewedNow && !approved && ' The person who submitted it will get an email.'}
                    </p>

                    {!approved && rejectionReason && (
                        <div>
                            <h2 className="font-semibold">Reason given</h2>
                            <p className="whitespace-pre-line">{rejectionReason}</p>
                        </div>
                    )}

                    {reviewedNow && <p>You can close this tab.</p>}

                    {(millUrl || dashboardUrl) && (
                        <ul className="flex flex-wrap gap-x-6 gap-y-2">
                            {millUrl && (
                                <li>
                                    <a href={millUrl} className="font-semibold underline underline-offset-4">
                                        View {millName ?? 'the mill'}
                                    </a>
                                </li>
                            )}
                            {dashboardUrl && (
                                <li>
                                    <a href={dashboardUrl} className="font-semibold underline underline-offset-4">
                                        Go to the admin dashboard
                                    </a>
                                </li>
                            )}
                        </ul>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
