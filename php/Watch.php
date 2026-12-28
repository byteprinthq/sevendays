<?php

declare(strict_types=1);

namespace SevenDays;

use Throwable;

/** Every minute, inside the scheduler: only asks what there is to do and hands it to the queue. */
final class Watch
{
    /** Asked before anything runs: is a server looked after, is something due, or is there something old to forget? */
    public static function waits(): bool
    {
        return (bool) rescue(fn (): bool => Plan::query()->where('next_at', '<=', time() + 3700)->exists() || Plan::query()->where('tell', true)->exists() || Jobs::waits()
            || Job::query()->whereIn('status', ['done', 'failed', 'cancelled'])->where('updated_at', '<', now()->subDays(60))->exists(), false, false);
    }

    /** Inside the schedule: only asks what there is to do and hands it to the queue. */
    public static function tick(): void
    {
        try {
            Jobs::waits() && Round::dispatch();
            foreach (Plan::query()->where(fn ($some) => $some->where('next_at', '<=', time() + 3700)->orWhere('tell', true))->pluck('server_id') as $server) {
                Look::dispatch((int) $server);
            }
            // What is done is remembered for a while, for the list on the page.
            Job::query()->whereIn('status', ['done', 'failed', 'cancelled'])->where('updated_at', '<', now()->subDays(60))->limit(500)->delete();
        } catch (Throwable $problem) {
            // During an update or a removal the tables can be missing.
            logger()->warning('sevendays: the minute could not be looked at', ['problem' => $problem->getMessage()]);
        }
    }
}
