<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

final class ModsController extends Controller
{
    use Guards, Hands;

    private const array FILES = [...self::WRITE, 'file.delete', 'file.archive'];

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::READ);
        $mods = new Mods($place);
        $sheet = new Sheet($place);
        // Only what is known already: a list of mods is no reason to write into the console.
        $version = Cache::get('sevendays:version:'.$server->id);

        return new JsonResponse(['state' => (new Console($server))->state(), 'open' => $this->allowed($server), 'guarded' => $sheet->raw('EACEnabled') === null ? null : $sheet->on('EACEnabled'), 'version' => $version, 'mods' => $mods->all($version), 'gone' => $mods->gone(), 'arrivals' => $mods->arrivals(),
            'folder' => Worlds::ARRIVALS, 'hosts' => Hosts::all()]);
    }

    private function allowed(Server $server): bool
    {
        return Allowed::limit($server, 'mods', true) !== false;
    }

    public function turn(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::WRITE);
        $ids = $request->validate(['ids' => ['required', 'array', 'list', 'min:1', 'max:200'], 'ids.*' => ['string', 'distinct', 'max:170']])['ids'];
        $mods = new Mods($place);
        foreach ($ids as $id) {
            throw_unless($place->files->has($mods->path($id)), new Refused('gone', 404));
            // Without more mods allowed, only fewer of them.
            throw_if(! $this->allowed($server) && str_starts_with($id, 'off/'), new Refused('plan', 403));
        }

        return $this->change($request, $server, 'mods', 'mods', [['type' => 'mods', 'ids' => $ids]], ['name' => implode(', ', array_map(fn (string $id): string => Mods::parts($id)[2], array_slice($ids, 0, 5))), 'count' => count($ids)]);
    }

    public function upload(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'mods', ...self::FILES);
        throw_unless($this->allowed($server), new Refused('plan', 403));

        return new JsonResponse($this->uploading($request, $server));
    }

    /** Puts an archive that has arrived in place. */
    public function take(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::FILES);
        throw_unless($this->allowed($server), new Refused('plan', 403));
        $data = $request->validate(['file' => ['required', 'string', 'max:220'], 'replace' => ['nullable', 'boolean']]);
        throw_unless(Mods::archive($data['file']) && $place->files->has(Worlds::ARRIVALS."/{$data['file']}"), new Refused('gone', 404));

        return $this->install($request, $server, [['type' => 'install', 'file' => $data['file'], 'replace' => (bool) ($data['replace'] ?? false)]], $data['file']);
    }

    /** From an address, at one of the hosts the owner of the panel allows. */
    public function fetch(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'mods', ...self::FILES);
        throw_unless($this->allowed($server), new Refused('plan', 403));
        $data = $request->validate(['url' => ['required', 'string', 'max:2000'], 'replace' => ['nullable', 'boolean']]);
        $file = Hosts::look($data['url'], Worlds::room($server));

        return $this->install($request, $server, [['type' => 'fetch', ...$file], ['type' => 'install', 'file' => $file['file'], 'replace' => (bool) ($data['replace'] ?? false)]], $file['file']);
    }

    /** @param list<array<string, mixed>> $do */
    private function install(Request $request, Server $server, array $do, string $name): JsonResponse
    {
        // Files the game has open are only exchanged while it is off. A new one beside them waits for the next start.
        if (end($do)['replace']) {
            return $this->change($request, $server, 'mods', 'install', $do, ['name' => $name], self::FILES);
        }
        $job = Jobs::begin($server, $request->user(), 'install', ['off' => false, 'quiet' => true, 'do' => $do, 'rights' => ['ext.sevendays.mods', ...self::FILES], 'about' => ['name' => $name]]);

        return new JsonResponse(['job' => $job->shown()]);
    }

    /** Deleted with a way back. */
    public function drop(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::FILES);
        $id = (string) $request->validate(['id' => ['required', 'string', 'max:170']])['id'];
        [$state, , $name] = Mods::parts($id);
        $running = (new Console($server))->state() !== 'offline';
        throw_if($state === 'on' && $running, new Refused('mod_on'));
        $this->alone($server, function () use ($place, $id, $name): void {
            $path = new Mods($place)->path($id);
            throw_unless($place->files->has($path), new Refused('gone', 404));
            $stamp = Keep::stamp();
            $place->files->folder(Mods::GONE."/$stamp");
            $place->files->move([['from' => $path, 'to' => Mods::GONE."/$stamp/$name"]]);
        });
        $this->log($server, 'mod_dropped', ['name' => $name]);

        return new JsonResponse(['ok' => true]);
    }

    /** One that was deleted comes back switched off, or goes for good; so does an archive that is not wanted. */
    public function gone(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'mods', ...self::FILES);
        $data = $request->validate(['act' => ['required', 'in:back,forget,clear'], 'id' => ['required_unless:act,clear', 'string', 'regex:'.Keep::STAMP], 'name' => ['required', 'string', 'max:220']]);
        throw_unless($data['act'] === 'clear' ? Mods::archive($data['name']) : Mods::named($data['name']), new Refused('gone', 404));
        throw_if($data['act'] === 'back' && ! $this->allowed($server), new Refused('plan', 403));
        $path = $data['act'] === 'clear' ? Worlds::ARRIVALS."/{$data['name']}" : Mods::GONE."/{$data['id']}/{$data['name']}";
        $this->alone($server, function () use ($place, $data, $path): void {
            $files = $place->files;
            throw_unless($files->has($path), new Refused('gone', 404));
            if ($data['act'] === 'back') {
                throw_if($files->has(Mods::OFF."/0/{$data['name']}"), new Refused('there', 409, ['name' => $data['name']]));
                $files->folder(Mods::OFF.'/0');
                $files->move([['from' => $path, 'to' => Mods::OFF."/0/{$data['name']}"]]);
            } else {
                $files->remove($path);
            }
            // An empty folder of a time nobody needs any more.
            $above = ServerFiles::above($path);
            $data['act'] !== 'clear' && $files->in($above) === [] && $files->remove($above);
        });
        $this->log($server, $data['act'] === 'back' ? 'mod_back' : 'mod_forgot', ['name' => $data['name']]);

        return new JsonResponse(['ok' => true]);
    }
}
