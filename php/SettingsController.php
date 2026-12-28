<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class SettingsController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::READ);
        $sheet = new Sheet($place);

        return new JsonResponse(['state' => (new Console($server))->state(), 'rows' => $sheet->rows($request->user()), 'trouble' => $sheet->trouble, 'mark' => $sheet->mark, 'before' => Keep::all($place->files, Sheet::COPIES), 'file' => $place->config()]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);
        $sheet = new Sheet($place);
        $sent = $request->input('values');
        throw_unless(is_array($sent) && $sent !== [] && count($sent) <= 300, new Refused('value', 422));
        // The page was read before somebody else changed the file: what they did is looked at first.
        throw_unless($request->input('mark') === $sheet->mark, new Refused('changed'));
        $raws = [];
        foreach ($sent as $id => $value) {
            $raws[(string) $id] = $sheet->turn((string) $id, $value);
        }

        return $this->put($request, $server, $place, $sheet, $raws);
    }

    /** The settings as they were before one of the last changes. */
    public function back(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);
        $id = (string) $request->validate(['id' => ['required', 'string', 'max:40']])['id'];
        $sheet = new Sheet($place);
        if ($sheet->trouble !== null) {
            // Nothing to compare with: the whole file of then takes the place of the broken one.
            throw_if(Config::read(Keep::text($place->files, Sheet::COPIES, $id)) === null, new Refused('gone', 404));
            if ($request->boolean('look')) {
                return new JsonResponse(['changes' => (object) [], 'whole' => true]);
            }

            return $this->change($request, $server, 'settings', 'mend', [['type' => 'mend', 'id' => $id]]);
        }
        $raws = $sheet->back($id);
        if ($request->boolean('look')) {
            return new JsonResponse(['changes' => (object) $sheet->display($raws), 'whole' => false]);
        }
        throw_if($raws === [], new Refused('nothing'));

        return $this->put($request, $server, $place, $sheet, $raws);
    }

    /** @param array<string, string> $raws */
    private function put(Request $request, Server $server, Place $place, Sheet $sheet, array $raws): JsonResponse
    {
        // Everything is tried before anybody is warned or anything is stopped.
        $sheet->plan($raws, $request->user());
        $about = ['name' => implode(', ', array_slice(array_keys($raws), 0, 8)), 'count' => count($raws)];
        // The game reads the file when it starts and does not write it, so it can be changed at any time.
        if ($request->input('later') === true && (new Console($server))->state() !== 'offline') {
            $this->alone($server, function () use ($place, $sheet, $raws, $request): void {
                // Read again now that nobody else writes: somebody may have been faster since the first look.
                $place->files->fresh();
                $now = new Sheet($place);
                throw_unless($now->mark === $sheet->mark, new Refused('changed'));
                $now->write($raws, $request->user());
            });
            $this->log($server, 'settings_later', $about);

            return new JsonResponse(['job' => null]);
        }

        return $this->change($request, $server, 'settings', 'settings', [$sheet->task($raws)], $about);
    }
}
