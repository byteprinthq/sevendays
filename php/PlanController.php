<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/** Blood moon and planned restarts. */
final class PlanController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view');
        $user = $request->user();
        $plan = Plan::of($server);
        $moon = $user->can('file.read', $server) && $user->can('file.read-content', $server) ? Moon::of(new Sheet($place)) : null;
        // What the overview or the list of players asked last; this page writes nothing into the console.
        $look = Cache::get('sevendays:look:'.$server->id);

        return new JsonResponse(['state' => (new Console($server))->state(), 'restart' => $plan->restart, 'next' => $plan->next_at, 'moved' => $plan->moved, 'note' => $plan->note, 'tell' => $plan->tell, 'rule' => $moon === null ? null : ['every' => $moon->every, 'range' => $moon->range, 'dawn' => $moon->dawn, 'length' => $moon->length],
            'time' => $look['time'] ?? null, 'moon' => $moon !== null && isset($look['time']) ? $moon->next(...$look['time']) : null,
            'done' => Job::query()->where('server_id', $server->id)->whereIn('status', ['done', 'failed', 'cancelled'])->latest('id')->limit(12)->get()->map(fn (Job $job): array => $job->shown())->all()]);
    }

    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', ...self::POWER);
        $data = $request->validate([
            'on' => ['required', 'boolean'], 'times' => ['required_if:on,true', 'array', 'list', 'max:12'], 'times.*' => ['string', 'distinct', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/D'],
            'days' => ['required_if:on,true', 'array', 'list', 'max:7'], 'days.*' => ['integer', 'distinct', 'between:1,7'], 'zone' => ['required_if:on,true', 'string', 'timezone:all'],
            'minutes' => ['present', 'array', 'list', 'max:6'], 'minutes.*' => ['integer', 'distinct', 'in:1,2,5,10,15,30,60'], 'message' => ['nullable', 'string', 'max:200'], 'copy' => ['required', 'boolean'], 'moon' => ['required', 'boolean'],
        ]);
        throw_if($data['on'] && (($data['times'] ?? []) === [] || ($data['days'] ?? []) === []), new Refused('no_time', 422));
        $data['copy'] && $this->may($request, $server, 'worlds', ...self::WRITE, ...['file.archive']);
        $plan = Plan::of($server);
        $want = ['on' => (bool) $data['on'], 'times' => $data['times'] ?? [], 'days' => array_map(intval(...), $data['days'] ?? []), 'zone' => $data['zone'] ?? 'UTC', 'minutes' => self::minutes($data['minutes']), 'message' => Say::clean((string) ($data['message'] ?? '')), 'copy' => (bool) $data['copy'], 'moon' => (bool) $data['moon']];
        // Not at once, when the time comes so soon that nobody could be warned.
        $plan->fill(['user_id' => $request->user()->id, 'restart' => $want, 'note' => null, 'moved' => false, 'next_at' => $want['on'] ? Plan::next($want['times'], $want['days'], $want['zone'], time() + ($want['minutes'][0] ?? 0) * 60) : null])->save();
        $this->log($server, $want['on'] ? 'plan' : 'plan_off', ['times' => implode(', ', $want['times'])]);

        return new JsonResponse(['next' => $plan->next_at]);
    }

    /** A word to the players on the morning of the blood moon. */
    public function tell(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', 'control.console');
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $plan = Plan::of($server);
        $plan->fill(['tell' => $on, 'told' => null, 'teller_id' => $request->user()->id])->save();
        $this->log($server, $on ? 'tell' : 'tell_off');

        return new JsonResponse(['ok' => true]);
    }
}
