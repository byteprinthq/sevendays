<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class PlayersController extends Controller
{
    use Guards;

    /** What each act needs of our own rights. */
    private const array RIGHTS = ['kick' => 'players', 'ban' => 'players', 'unban' => 'players', 'invite' => 'players', 'uninvite' => 'players', 'whisper' => 'players', 'admin' => 'admins', 'unadmin' => 'admins', 'teleport' => 'cheats', 'give' => 'cheats'];

    /** seconds, and how the console says it */
    private const array LENGTHS = ['hour' => [3600, '1 hour'], 'day' => [86_400, '1 day'], 'week' => [604_800, '1 week'], 'month' => [2_592_000, '1 month'], 'year' => [31_536_000, '1 year'], 'ever' => [1_576_800_000, '50 years']];

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players');
        $user = $request->user();
        $state = (new Console($server))->state();
        $speaks = $user->can('control.console', $server);
        // The console is asked only when somebody looks: every question is a line in it.
        $look = $state === 'running' && $speaks ? new Game($server, new Console($server))->look() : null;
        $data = ['state' => $state, 'speaks' => $speaks, 'players' => $look['players'] ?? null, 'raw' => $look['raw'] ?? [], 'reads' => false, 'admins' => [], 'invited' => [], 'bans' => [], 'known' => [], 'trouble' => null, 'before' => []];
        if ($user->can('file.read', $server) && $user->can('file.read-content', $server)) {
            $lists = new Admins($place);
            $data = ['reads' => true, 'trouble' => $lists->trouble, 'admins' => $lists->all('admin'), 'invited' => $lists->all('white'), 'bans' => $lists->all('ban'), 'before' => array_slice(Keep::all($place->files, Admins::COPIES), 0, 1)] + $data;
            $current = new Worlds($place, new Sheet($place))->current();
            if ($current !== null) {
                [, $world, $game] = Worlds::parts($current);
                $data['known'] = Admins::known($place->files->text($place->saves()."/$world/$game/players.xml", 4_000_000) ?? '');
            }
        }

        return new JsonResponse($data);
    }

    /** Which of the commands not every version has this server knows. */
    public function offers(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'players', 'control.console');
        $game = $this->game($server);

        // Not a bare list: the page takes only an object for an answer of ours.
        return new JsonResponse(['offers' => array_map(fn (string $what): array => ['what' => $what, 'command' => $game->offers($what)], array_keys(Game::EXTRA))]);
    }

    public function act(Request $request, Server $server): JsonResponse
    {
        $act = (string) $request->input('act');
        abort_unless(isset(self::RIGHTS[$act]), 422);
        $place = $this->may($request, $server, self::RIGHTS[$act]);
        $data = $request->validate([
            'id' => ['required', 'string', 'max:90', 'regex:/^(?:\d{1,10}|(?:Steam|EOS|XBL|PSN|EGS)_[0-9A-Za-z]{4,64})$/D'], 'name' => ['nullable', 'string', 'max:100'], 'text' => ['nullable', 'string', 'max:200'],
            'length' => ['required_if:act,ban', 'in:'.implode(',', array_keys(self::LENGTHS))], 'level' => ['required_if:act,admin', 'integer', 'between:0,1000'],
            'to' => ['required_if:act,teleport', 'array', 'list', 'size:3'], 'to.*' => ['integer', 'between:-20000,20000'], 'item' => ['required_if:act,give', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9_:]{0,79}$/D'], 'count' => ['required_if:act,give', 'integer', 'between:1,10000'],
        ]);
        $name = Say::clean((string) ($data['name'] ?? ''));
        $text = Say::clean((string) ($data['text'] ?? ''));
        $id = $data['id'];
        // Only for one visit a player has a short number; in a list it would soon be somebody else.
        throw_if(! in_array($act, ['kick', 'whisper', 'teleport', 'give'], true) && preg_match(Admins::ACCOUNT, $id) !== 1, new Refused('no_account', 422));
        $state = (new Console($server))->state();
        $answer = [];
        if ($state === 'offline') {
            throw_if(in_array($act, ['kick', 'whisper', 'teleport', 'give'], true), new Refused('offline'));
            foreach (self::WRITE as $right) {
                abort_unless($request->user()->can($right, $server), 403);
            }
            $this->alone($server, function () use ($place, $act, $id, $name, $text, $data): void {
                $lists = new Admins($place);
                match ($act) {
                    'ban' => $lists->ban($id, $name, time() + self::LENGTHS[$data['length']][0], $text),
                    'unban' => $lists->drop('ban', $id),
                    'invite' => $lists->invite($id, $name),
                    'uninvite' => $lists->drop('white', $id),
                    'admin' => $lists->admin($id, $name, (int) $data['level']),
                    'unadmin' => $lists->drop('admin', $id),
                };
                $lists->save();
            });
        } else {
            abort_unless($request->user()->can('control.console', $server), 403);
            throw_unless($state === 'running', new Refused('moving'));
            $game = new Game($server, new Console($server));
            $extra = isset(Game::EXTRA[$act]) ? $game->offers($act) ?? throw new Refused('not_offered', 409) : '';
            $called = $name === '' ? '' : ' '.Game::quoted($name);
            $answer = $game->tell(match ($act) {
                'kick' => "kick $id ".Game::quoted($text ?: Say::words('kicked', $request->user())),
                'ban' => "ban add $id ".self::LENGTHS[$data['length']][1].' '.Game::quoted($text ?: Say::words('banned', $request->user())).$called,
                'unban' => "ban remove $id",
                'invite' => "whitelist add $id$called",
                'uninvite' => "whitelist remove $id",
                'admin' => "admin add $id {$data['level']}$called",
                'unadmin' => "admin remove $id",
                'whisper' => $text === '' ? throw new Refused('value', 422) : "$extra $id ".Game::quoted($text),
                'teleport' => "$extra $id ".implode(' ', array_map(intval(...), $data['to'])),
                'give' => "$extra $id {$data['item']} ".(int) $data['count'],
            });
            $game->forget();
        }
        $this->log($server, $act, ['name' => $name ?: $id, 'id' => $id, 'what' => match ($act) {
            'admin' => (string) $data['level'],
            'give' => "{$data['count']} {$data['item']}",
            'teleport' => implode(', ', $data['to']),
            'ban' => $data['length'],
            default => $text,
        }]);

        return new JsonResponse(['ok' => true, 'answer' => $answer, 'doubt' => Game::doubt($answer)]);
    }

    /** The lists as they were before the last change made here. */
    public function undo(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::WRITE);
        // It brings back administrators too.
        $this->may($request, $server, 'admins');
        throw_unless((new Console($server))->state() === 'offline', new Refused('must_be_off'));
        $id = (string) $request->validate(['id' => ['required', 'string', 'max:40']])['id'];
        $this->alone($server, function () use ($place, $id): void {
            $text = Keep::text($place->files, Admins::COPIES, $id);
            throw_if(Xml::load($text) === null, new Refused('gone', 404));
            Keep::put($place->files, $place->people(), $text, Admins::COPIES);
        });
        $this->log($server, 'people_back');

        return new JsonResponse(['ok' => true]);
    }
}
