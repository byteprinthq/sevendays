<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

final class OverviewController extends Controller
{
    use Guards;

    /** Whoever may start such a thing may call it off. */
    private const array CALLS_OFF = ['settings' => 'settings', 'mend' => 'settings', 'copy' => 'worlds', 'back' => 'worlds', 'choose' => 'worlds', 'fresh' => 'worlds', 'mods' => 'mods', 'install' => 'mods'];

    public function here(Request $request, Server $server): JsonResponse
    {
        return new JsonResponse(['fits' => Place::fits($server)]);
    }

    public function overview(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view');
        $user = $request->user();
        $details = (array) json_decode((string) json_encode(Daemon::server($server)->details()), true);
        $state = (string) ($details['state'] ?? 'offline');
        $use = (array) ($details['utilization'] ?? []);
        $up = (int) (((int) ($use['uptime'] ?? 0)) / 1000);
        $reads = $user->can('file.read', $server) && $user->can('file.read-content', $server);
        // One question a minute at most, for whoever may see the page: the console itself stays closed to them.
        $look = $state === 'running' ? rescue(fn (): array => new Game($server, new Console($server))->look(), report: false) : null;
        $data = ['state' => $state, 'reads' => $reads, 'memory' => ['now' => (int) round(((int) ($use['memory_bytes'] ?? 0)) / 1_048_576), 'limit' => (int) $server->memory], 'up' => $up, 'job' => self::job($server), 'next' => Plan::of($server)->next_at,
            'address' => $server->allocation === null ? null : ($server->allocation->ip_alias ?: $server->allocation->ip).':'.$server->allocation->port, 'count' => isset($look['players']) ? count($look['players']) : null,
            'names' => $user->can('ext.sevendays.players', $server) ? array_column($look['players'] ?? [], 'name') : [], 'time' => $look['time'] ?? null, 'version' => $look['version'] ?? null, 'frames' => $look['frames'] ?? null, 'raw' => $user->can('control.console', $server) ? $look['raw'] ?? [] : [],
            'moon' => null, 'rule' => null, 'name' => null, 'world' => null, 'game' => null, 'most' => null, 'problems' => []];
        if ($reads) {
            $sheet = new Sheet($place);
            $moon = Moon::of($sheet);
            $data['rule'] = $moon === null ? null : ['every' => $moon->every, 'range' => $moon->range, 'dawn' => $moon->dawn, 'length' => $moon->length];
            $data['moon'] = $moon === null || $data['time'] === null ? null : $moon->next(...$data['time']);
            [$data['name'], $data['world'], $data['game']] = array_map(fn (string $id): ?string => $sheet->raw($id) ?: null, ['ServerName', 'GameWorld', 'GameName']);
            $data['most'] = $sheet->number('ServerMaxPlayerCount');
            $data['problems'] = Checks::find($place, $sheet, self::waiting($place, $state, $up), $look);
        }

        return new JsonResponse($data);
    }

    /** Whether the settings file is newer than the start: then the game still plays with the one of before. */
    public static function waiting(Place $place, string $state, int $up): bool
    {
        $changed = $place->files->in(ServerFiles::above($place->config()))[basename($place->config())]['changed'] ?? '';

        return $state === 'running' && $up > 0 && $changed !== '' && strtotime($changed) > time() - $up + 5;
    }

    /** @return array<string, mixed>|null */
    public static function job(Server $server): ?array
    {
        // The one at work, or the last one of the last hour, so that nobody misses how it ended.
        return (Job::running($server) ?? Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed', 'cancelled'])->where('updated_at', '>', now()->subHour())->latest('updated_at')->latest('id')->first())?->shown();
    }

    /** Asked every few seconds while something happens: only our own table. */
    public function now(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');

        return new JsonResponse(['job' => self::job($server)]);
    }

    public function say(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'players', 'control.console');
        $text = Say::clean((string) $request->validate(['text' => ['required', 'string', 'max:200']])['text']);
        throw_if($text === '', new Refused('value', 422));
        $this->game($server)->say($text);
        $this->log($server, 'say', ['text' => $text]);

        return new JsonResponse(['ok' => true]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', 'control.console');
        $this->game($server)->save();
        $this->log($server, 'save');

        return new JsonResponse(['ok' => true]);
    }

    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', ...self::POWER);
        $copy = (bool) ($request->validate(['copy' => ['nullable', 'boolean']])['copy'] ?? false);
        // A copy is a copy, also when it comes with a restart.
        $files = $copy ? ['ext.sevendays.worlds', ...self::WRITE, 'file.archive'] : [];

        return $this->change($request, $server, 'restart', 'restart', $copy ? [['type' => 'copy', 'why' => 'plan']] : [], [], $files);
    }

    public function cancel(Request $request, Server $server, int $job): JsonResponse
    {
        $this->may($request, $server, 'view');
        $job = Job::query()->where('server_id', $server->id)->findOrFail($job);
        abort_unless($request->user()->can('ext.sevendays.'.(self::CALLS_OFF[$job->kind] ?? 'restart'), $server), 403);
        Jobs::cancel($server, $job);
        $this->log($server, 'called_off');

        return new JsonResponse(['ok' => true]);
    }
}
