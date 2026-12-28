<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Throwable;

/** For a server with a restart at hand or a blood moon to announce: is it time, and does the game's own clock allow it? */
final class Look implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    /** The clock of the game is only asked every so many seconds for the announcement. */
    private const int EVERY = 300;

    private const int MORNING = 8;

    public int $tries = 1;

    public int $timeout = 50;

    public string $queue = 'standard';

    /** One per server in the queue: a queue that is behind does not fill up with the same question. */
    public int $uniqueFor = 120;

    public function __construct(private readonly int $server) {}

    public function uniqueId(): string
    {
        return (string) $this->server;
    }

    public function handle(): void
    {
        $lock = Cache::lock('sevendays:minute:'.$this->server, 55);
        if (! $lock->get()) {
            return;
        }
        try {
            $plan = Plan::query()->find($this->server);
            $server = Server::query()->find($this->server);
            if ($plan === null || $server === null) {
                $plan?->delete();

                return;
            }
            if (! Place::fits($server) || ! Allowed::open($server) || $server->isSuspended() || $server->status !== null || $server->transfer !== null) {
                // What came due meanwhile is not made up for later.
                $plan->ahead();

                return;
            }
            if (! Round::leftOut($server->node_id)) {
                self::one($plan, $server);
            }
        } catch (Throwable $problem) {
            if (isset($server) && Round::noAnswer($problem)) {
                Round::leaveOut($server->node_id);
            }
            // A node that is away is not a fault of this extension.
            logger()->info('sevendays: a server could not be looked at', ['server' => $this->server, 'problem' => $problem->getMessage()]);
        } finally {
            $lock->release();
        }
    }

    public static function one(Plan $plan, Server $server): void
    {
        $want = $plan->restart;
        $lead = max([0, ...($want['minutes'] ?? [])]);
        $due = ($want['on'] ?? false) && $plan->next_at !== null && time() >= $plan->next_at - $lead * 60 - 30;
        $asks = $plan->tell && Cache::add('sevendays:tell:'.$server->id, true, self::EVERY - 20);
        if (! $due && ! $asks) {
            return;
        }
        if ((new Console($server))->state() !== 'running') {
            $plan->ahead();

            return;
        }
        $asks && self::tell($plan, $server);
        $due && self::restart($plan, $server, $lead);
    }

    /** Once, on the morning of the day. */
    private static function tell(Plan $plan, Server $server): void
    {
        $user = $plan->teller();
        if (! $user?->can('ext.sevendays.restart', $server) || ! $user->can('control.console', $server)) {
            // Whoever may no longer speak in the console does not go on speaking through this.
            $plan->tell = false;
            $plan->save();

            return;
        }
        $moon = Moon::of(new Sheet(Place::of($server)));
        $game = new Game($server, new Console($server));
        $time = $moon === null ? null : $game->time();
        $next = $time === null ? null : $moon->next(...$time);
        // A server that began a new game counts from the first day again.
        if ($next !== null && $next['exact'] && $next['day'] === $time['day'] && ! $next['now'] && $time['hour'] >= self::MORNING && $plan->told !== $time['day']) {
            $game->say(Say::words('moon', $user));
            $plan->told = $time['day'];
            $plan->save();
        }
    }

    private static function restart(Plan $plan, Server $server, int $lead): void
    {
        $want = $plan->restart;
        $at = $plan->next_at;
        if (time() > $at + 900) {
            $plan->ahead($at);

            return;
        }
        if ($want['moon'] ?? true) {
            $wait = self::moon($server, max(0, (int) ceil(($at - time()) / 60)));
            if ($wait === null) {
                // Whether it is the night of the horde is not known, so nothing is stopped. The page says why.
                $plan->ahead($at);
                $plan->note = 'no_clock';
                $plan->save();

                return;
            }
            if ($wait > 0) {
                $plan->fill(['next_at' => $at + $wait * 60, 'moved' => true, 'note' => null])->save();

                return;
            }
        }
        $plan->ahead($at);
        $files = $want['copy'] ? ['ext.sevendays.worlds', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.archive'] : [];
        try {
            Jobs::begin($server, $plan->user(), 'planned', ['do' => $want['copy'] ? [['type' => 'copy', 'why' => 'plan']] : [], 'rights' => ['ext.sevendays.restart', 'control.start', 'control.stop', ...$files], 'minutes' => $want['minutes'], 'message' => $want['message'],
                'from' => $at - $lead * 60, 'about' => ['name' => '']]);
            $plan->note = null;
            $lead > 0 && Say::event('restart_coming', $server, ['minutes' => $lead]);
        } catch (Refused $problem) {
            $plan->note = $problem->getMessage();
        }
        $plan->save();
    }

    /** Real minutes to wait so that a restart in $minutes falls into no blood moon. Null: the game did not say what time it is. */
    private static function moon(Server $server, int $minutes): ?int
    {
        $moon = Moon::of(new Sheet(Place::of($server)));
        if ($moon?->every === 0) {
            return 0;
        }
        $time = $moon === null ? null : new Game($server, new Console($server))->time();

        return $time === null ? null : $moon->wait($moon->later(Moon::minutes(...$time), $minutes));
    }
}
