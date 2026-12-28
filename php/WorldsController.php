<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class WorldsController extends Controller
{
    use Guards, Hands;

    private const array FILES = [...self::WRITE, 'file.delete', 'file.archive'];

    public const array SIZES = [6144, 8192, 10240];

    private static function worlds(Place $place): Worlds
    {
        return new Worlds($place, new Sheet($place));
    }

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $sheet = new Sheet($place);
        $worlds = new Worlds($place, $sheet);

        return new JsonResponse(['state' => (new Console($server))->state(), 'held' => $worlds->held(), 'games' => $worlds->games(), 'made' => $worlds->made(), 'shipped' => $worlds->shipped(), 'copies' => $worlds->copies(), 'most' => (int) Allowed::limit($server, 'copies', 0),
            'now' => ['world' => $sheet->raw('GameWorld'), 'game' => $sheet->raw('GameName'), 'seed' => $sheet->raw('WorldGenSeed'), 'size' => $sheet->number('WorldGenSize')], 'sizes' => self::SIZES]);
    }

    public function copy(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $of = (string) $request->validate(['of' => ['required', 'string', 'max:220']])['of'];
        $worlds = self::worlds($place);
        throw_unless($worlds->there($of), new Refused('gone', 404));
        $most = (int) Allowed::limit($server, 'copies', 0);
        throw_if($most > 0 && count(array_filter($worlds->copies(), fn (array $copy): bool => $copy['why'] === 'hand')) >= $most, new Refused('most_copies', 403, ['most' => $most]));
        $do = [['type' => 'copy', 'of' => $of, 'why' => 'hand']];
        $about = ['name' => self::title($of)];
        $used = $worlds->used($of) || $worlds->held();
        // The surest copy is one of a game that stands still.
        if ($used && $request->input('later') !== true) {
            return $this->change($request, $server, 'worlds', 'copy', $do, $about, self::FILES);
        }
        $job = Jobs::begin($server, $request->user(), 'copy', ['off' => false, 'quiet' => ! $used, 'do' => $do, 'rights' => ['ext.sevendays.worlds', ...self::FILES], 'about' => $about]);

        return new JsonResponse(['job' => $job->shown()]);
    }

    private static function title(string $id): string
    {
        return implode(' / ', array_slice(Worlds::parts($id), 1));
    }

    public function back(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $copy = (string) $request->validate(['copy' => ['required', 'string', 'max:40']])['copy'];
        $worlds = self::worlds($place);
        $note = $worlds->note($copy) ?? throw new Refused('gone', 404);
        $do = [['type' => 'back', 'copy' => $copy]];
        $about = ['name' => self::title($note['of'])];
        if ($worlds->used($note['of']) || $worlds->held()) {
            return $this->change($request, $server, 'worlds', 'back', $do, $about, self::FILES);
        }
        $job = Jobs::begin($server, $request->user(), 'back', ['off' => false, 'quiet' => true, 'do' => $do, 'rights' => ['ext.sevendays.worlds', ...self::FILES], 'about' => $about]);

        return new JsonResponse(['job' => $job->shown()]);
    }

    /** Continue another saved game. */
    public function choose(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $of = (string) $request->validate(['of' => ['required', 'string', 'max:220']])['of'];
        [$kind, $world, $game] = Worlds::parts($of) + [2 => ''];
        $sheet = new Sheet($place);
        $worlds = new Worlds($place, $sheet);
        throw_unless($kind === 'save' && $worlds->there($of), new Refused('gone', 404));
        throw_if($of === $worlds->current(), new Refused('used'));
        // Without its world the game would refuse to start, or make another one.
        throw_unless($worlds->there("world/$world") || in_array($world, $worlds->shipped(), true), new Refused('no_world_for', 409, ['name' => $world]));

        return $this->begin($request, $server, $sheet, 'choose', ['GameWorld' => $world, 'GameName' => $game], $of);
    }

    /** A game from the first day: on a world that is there, or on a new random one. */
    public function fresh(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::WRITE);
        $data = $request->validate(['game' => ['required', 'string', 'max:40', 'regex:/^[\p{L}\p{N}](?:[\p{L}\p{N} _-]*[\p{L}\p{N}])?$/Du'], 'world' => ['nullable', 'string', 'max:100'], 'seed' => ['required_without:world', 'string', 'max:60', 'regex:/^[\p{L}\p{N}](?:[\p{L}\p{N} _-]*[\p{L}\p{N}])?$/Du'], 'size' => ['required_without:world', 'integer', 'in:'.implode(',', self::SIZES)]]);
        $sheet = new Sheet($place);
        $worlds = new Worlds($place, $sheet);
        $world = $data['world'] ?? null;
        throw_if($world !== null && ! in_array($world, $worlds->shipped(), true) && ! (Worlds::named($world) && $worlds->there("world/$world")), new Refused('gone', 404));
        // An old game of this name would be continued, not begun.
        throw_if(array_any($worlds->games(), fn (array $one): bool => strcasecmp($one['game'], $data['game']) === 0), new Refused('name_used', 422, ['name' => $data['game']]));
        $values = $world !== null ? ['GameWorld' => $world, 'GameName' => $data['game']] : ['GameWorld' => 'RWG', 'WorldGenSeed' => $data['seed'], 'WorldGenSize' => (string) $data['size'], 'GameName' => $data['game']];

        return $this->begin($request, $server, $sheet, 'fresh', $values, $data['game']);
    }

    /** @param array<string, string> $values */
    private function begin(Request $request, Server $server, Sheet $sheet, string $kind, array $values, string $name): JsonResponse
    {
        $sheet->plan($values, $request->user());

        return $this->change($request, $server, 'worlds', $kind, [$sheet->task($values)], ['name' => str_starts_with($name, 'save/') ? self::title($name) : $name]);
    }

    public function drop(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $of = (string) $request->validate(['of' => ['required', 'string', 'max:220']])['of'];
        $this->alone($server, fn () => self::worlds($place)->drop($of, $request->user()->username));
        $this->log($server, 'world_dropped', ['name' => self::title($of)]);

        return new JsonResponse(['ok' => true]);
    }

    public function link(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::READ);
        $copy = (string) $request->validate(['copy' => ['required', 'string', 'max:40']])['copy'];
        throw_unless((self::worlds($place)->note($copy)['packed'] ?? false) && $place->files->has(Worlds::COPIES."/$copy/world.tar.gz"), new Refused('gone', 404));

        return new JsonResponse(['url' => $this->download($request, $server, Worlds::COPIES."/$copy/world.tar.gz")]);
    }

    public function forget(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'worlds', ...self::FILES);
        $copy = (string) $request->validate(['copy' => ['required', 'string', 'regex:'.Keep::STAMP]])['copy'];
        $this->alone($server, function () use ($place, $copy): void {
            throw_unless($place->files->has(Worlds::COPIES."/$copy"), new Refused('gone', 404));
            $place->files->remove(Worlds::COPIES."/$copy");
        });
        $this->log($server, 'copy_dropped', ['name' => $copy]);

        return new JsonResponse(['ok' => true]);
    }
}
