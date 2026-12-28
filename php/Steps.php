<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Support\Facades\Auth;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Throwable;

/** warn, save, stop, act, start. Every step can run again without harm. */
final class Steps
{
    private const int STOP = 600;

    private const int AWAY = 1800;

    private Server $server;

    private Place $place;

    private Console $console;

    private Game $game;

    public function __construct(private readonly SendsServerPower $power) {}

    /** @return int seconds to wait before the next step */
    public function run(Job $job): int
    {
        if (! $this->prepare($job)) {
            return 0;
        }
        // In the worker nobody is signed in: the log names who asked. In a request the person who is there stays.
        $user = $job->user();
        $borrowed = ! Auth::check() && $user !== null;
        if ($borrowed) {
            Auth::setUser($user);
        }
        try {
            throw_if($this->server->isSuspended() || $this->server->transfer !== null || $this->server->status !== null, new Refused('busy'));
            throw_unless(Allowed::open($this->server), new Refused('closed'));
            // The second look only reads: what is written stays written, whoever may do what by then.
            if (in_array($job->step, ['warn', 'save', 'stop', 'act'], true) && ! isset($job->data['check'])) {
                throw_unless(self::may($job, $this->server), new Refused('rights'));
            }
            $wait = $this->{$job->step}($job);
            $this->remember($job, ['away' => null]);

            return $wait;
        } catch (Refused $problem) {
            $this->fail($job, $problem->getMessage());
        } catch (DaemonConnectionException $problem) {
            if (ServerFiles::full($problem)) {
                $this->fail($job, 'full');

                return 0;
            }
            $since = $job->data['away'] ?? time();
            $this->remember($job, ['away' => $since]);
            if (time() - $since < self::AWAY) {
                return 20;
            }
            $this->fail($job, 'node');
        } catch (Throwable $problem) {
            report($problem);
            $this->fail($job, 'trouble');
        } finally {
            $borrowed && Auth::forgetGuards();
        }

        return 0;
    }

    /** Whether the person in whose name it runs may still do all it does. */
    private static function may(Job $job, Server $server): bool
    {
        $user = $job->user();

        return array_all($job->data['rights'] ?? [], fn (string $right): bool => $user !== null && $user->can($right, $server));
    }

    private function prepare(Job $job): bool
    {
        $server = $job->server();
        // Gone, or another game by now: there is nothing left to do here.
        if ($server === null || ! Place::fits($server)) {
            $job->status = 'failed';
            $job->note = 'gone';
            $job->save();

            return false;
        }
        $this->server = $server;
        $this->place = Place::of($server);
        $this->console = new Console($server);
        $this->game = new Game($server, $this->console);

        return true;
    }

    /** The work on it died three times: it is not given out again. */
    public function abandon(Job $job): void
    {
        if ($this->prepare($job)) {
            $job->data = array_diff_key($job->data, ['tried' => 0]);
            $this->fail($job, 'trouble');
        }
    }

    /** Messages in the game at the minutes chosen, then on. */
    private function warn(Job $job): int
    {
        if ($this->console->state() === 'offline') {
            return $this->to($job, 'act');
        }
        $minutes = $job->data['minutes'] ?? [];
        // Nobody is there who would have to be warned. Only the game itself can say that for certain.
        if ($minutes === [] || (! isset($job->data['warned']) && ($job->data['empty'] ?? true) && ($look = rescue(fn () => $this->game->look(true), report: false)) !== null && $look['players'] === [])) {
            return $this->to($job, 'save');
        }
        $from = $job->data['from'] ?? time();
        $this->remember($job, ['from' => $from]);
        $zero = $from + max($minutes) * 60;
        $said = $job->data['warned'] ?? [];
        foreach ($minutes as $before) {
            if (! in_array($before, $said, true) && time() >= $zero - $before * 60) {
                // A message that is very late would say the wrong time.
                time() - ($zero - $before * 60) < 90 && Say::loud($this->game, Say::restart((string) ($job->data['message'] ?? ''), $before, $job->user()));
                $said[] = $before;
                $this->remember($job, ['warned' => $said]);
            }
        }

        return time() >= $zero ? $this->to($job, 'save') : max(2, min(15, $zero - time()));
    }

    private function save(Job $job): int
    {
        if ($this->console->state() === 'offline') {
            return $this->to($job, 'act');
        }
        if (! isset($job->data['saved']) && ! ($job->data['quiet'] ?? false)) {
            // The game saves when it stops as well, so a restart does not hang on this. A copy does.
            rescue(fn () => $this->game->save(), report: false);
            $this->remember($job, ['saved' => time()]);

            return 5;
        }

        return $this->to($job, ($job->data['off'] ?? true) ? 'stop' : 'act');
    }

    private function stop(Job $job): int
    {
        if ($this->console->state() === 'offline') {
            return $this->to($job, 'act');
        }
        if (! isset($job->data['stopping'])) {
            $this->power->send($this->server, 'stop');
            $this->remember($job, ['stopping' => time()]);

            return 3;
        }
        $for = time() - $job->data['stopping'];
        // The egg stops the game its own way. If nothing comes of it, the game is asked directly.
        if ($for > 40 && ! isset($job->data['asked'])) {
            $this->remember($job, ['asked' => true]);
            rescue(fn () => $this->game->leave(), report: false);
        }
        // Never a kill: a world half written is lost.
        throw_if($for > self::STOP, new Refused('stubborn'));

        return 3;
    }

    private function act(Job $job): int
    {
        $off = $job->data['off'] ?? true;
        // Files the game has open are only changed while it is off.
        throw_if($off && $this->console->state() !== 'offline', new Refused('running'));
        // The second look after writing while off: nothing is written again, a newer change may be there by now.
        if (isset($job->data['check'])) {
            return $this->end($job, 'done');
        }
        $all = $job->data['do'] ?? [];
        for ($at = (int) ($job->data['i'] ?? 0); $at < count($all); $at++) {
            $do = $all[$at];
            $tasks = new Tasks($this->place, $job, fn (array $state): mixed => $this->remember($job, ['s' => $state]));
            $wait = $tasks->{$do['type']}($do);
            if ($wait !== null) {
                return $wait;
            }
            $this->remember($job, ['i' => $at + 1, 's' => null]);
        }
        // A server that was just told to start still says "off" for some seconds, and then it may have read the file of before.
        // So a written file is looked at once more, a little later.
        if ($off && ! ($job->data['start'] ?? false) && in_array('settings', array_column($all, 'type'), true)) {
            $this->remember($job, ['check' => time()]);

            return 8;
        }

        return ($job->data['start'] ?? false) ? $this->to($job, 'start') : $this->end($job, 'done');
    }

    private function start(Job $job): int
    {
        if (! isset($job->data['starting'])) {
            $this->power->send($this->server, 'start');
            $this->remember($job, ['starting' => time()]);

            return 3;
        }
        // A busy node says "offline" for a while after it was told to start. Until it moves, nothing else may take the server for one that is off.
        if (time() - $job->data['starting'] < 60 && rescue(fn (): string => $this->console->state(), 'offline', false) === 'offline') {
            return 3;
        }

        return $this->end($job, 'done');
    }

    private function to(Job $job, string $step): int
    {
        $job->step = $step;
        $job->save();

        return 0;
    }

    private function end(Job $job, string $status, ?string $note = null): int
    {
        $job->status = $status;
        $job->note = $note;
        $job->save();
        if ($status === 'done') {
            Activity::event("server:sevendays.{$job->kind}")->subject($this->server)->property(['name' => (string) ($job->data['about']['name'] ?? '')])->log();
        }

        return 0;
    }

    /** What was stopped for this is started again. */
    private function fail(Job $job, string $why): void
    {
        // Only the second look went wrong: the files are written.
        if (isset($job->data['check'])) {
            $this->end($job, 'done', 'unsure');

            return;
        }
        // What was put aside for a way back that did not work comes back first.
        $whole = true;
        if (isset($job->data['s']['aside'])) {
            try {
                new Tasks($this->place, $job, fn (): null => null)->undo($job->data['s']);
            } catch (Throwable $problem) {
                report($problem);
                $whole = false;
                $why = 'half';
            }
        }
        // With half a world the game would make a new one over it: it stays off.
        if ($whole && isset($job->data['stopping']) && ($job->data['start'] ?? false) && $job->step !== 'start') {
            try {
                if ($this->console->state() === 'offline') {
                    $this->power->send($this->server, 'start');
                }
            } catch (Throwable $problem) {
                report($problem);
            }
        }
        $job->status = 'failed';
        $job->note = $why;
        $job->save();
        rescue(fn () => new Tasks($this->place, $job, fn (): null => null)->clear(), report: false);
        Activity::event("server:sevendays.failed_{$job->kind}")->subject($this->server)->log();
        $job->kind === 'planned' && Say::event('restart_failed', $this->server);
    }

    private function remember(Job $job, array $more): void
    {
        $data = array_filter($more + $job->data, fn (mixed $value): bool => $value !== null);
        if ($data !== $job->data) {
            $job->data = $data;
            $job->save();
        }
    }
}
