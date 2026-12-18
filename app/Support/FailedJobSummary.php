<?php

namespace App\Support;

use App\Models\FailedJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Collapses failed jobs into one group per job class and error, so that a hundred copies of one problem read as one line.
 */
class FailedJobSummary
{
    /**
     * @param  iterable<FailedJob>  $failedJobs  oldest first
     * @return list<array{job: string, error: string, count: int, first: Carbon, last: Carbon}>
     *                                                                                          most frequent first; `error` is the first one seen, as a sample
     */
    public static function group(iterable $failedJobs): array
    {
        $groups = [];

        foreach ($failedJobs as $failedJob) {
            $job = $failedJob->job_name;
            $key = $job.'|'.self::normalize($failedJob->error);

            $groups[$key] ??= [
                'job' => $job,
                'error' => Str::limit(self::withoutLocation($failedJob->error), 300),
                'count' => 0,
                'first' => $failedJob->failed_at,
                'last' => $failedJob->failed_at,
            ];

            $groups[$key]['count']++;
            $groups[$key]['last'] = $failedJob->failed_at;
        }

        return collect($groups)->sortByDesc('count')->values()->all();
    }

    /**
     * Drops the " in /path/to/File.php:12" that PHP appends to the first line of an exception.
     */
    private static function withoutLocation(string $error): string
    {
        return preg_replace('/ in \/\S+:\d+$/', '', $error);
    }

    /**
     * Blanks the parts that differ between occurrences of the same problem: UUIDs, quoted values and numbers.
     */
    private static function normalize(string $error): string
    {
        return preg_replace(
            ['/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', '/\'[^\']*\'|"[^"]*"/', '/\d+/'],
            '?',
            self::withoutLocation($error),
        );
    }
}
