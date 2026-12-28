<?php

declare(strict_types=1);

namespace SevenDays;

use Carbon\CarbonImmutable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerVariable;

/**
 * Worlds and saved games. A made world is a folder in GeneratedWorlds; a saved game is a folder with its name inside a folder with the name of its
 * world, in Saves. "save/World/Game" and "world/Name" name them here. Nothing is written over or deleted at once: what goes away becomes a copy.
 */
final readonly class Worlds
{
    public const string COPIES = ServerFiles::OURS.'/worlds';

    public const string ARRIVALS = ServerFiles::OURS.'/arrivals';

    public const string UNPACKED = ServerFiles::OURS.'/unpacked';

    /** The folder with the worlds the game brings along. */
    private const string SHIPPED = 'Data/Worlds';

    /** Folders of the makers for trying things, not worlds to play on. */
    private const array NOT_PLAYED = ['Empty', 'Playtesting', 'Playground'];

    /** How many are measured in one look. */
    private const int MEASURED = 12;

    public function __construct(private Place $place, private Sheet $sheet) {}

    public static function named(string $name): bool
    {
        return preg_match('~^[^/\\\\\x00-\x1f\x7f.:*?"<>|][^/\\\\\x00-\x1f\x7f:*?"<>|]{0,99}$~Du', $name) === 1;
    }

    /** The most an archive may unpack to: no more than the disk of the server takes. */
    public static function room(Server $server): int
    {
        return min(20_000_000_000, $server->disk > 0 ? $server->disk * 1_048_576 : 20_000_000_000);
    }

    /** @return list<string> kind, then the names */
    public static function parts(string $id): array
    {
        $part = explode('/', $id);
        $right = ($part[0] === 'save' && count($part) === 3) || ($part[0] === 'world' && count($part) === 2);
        throw_unless($right && array_all(array_slice($part, 1), self::named(...)), new Refused('gone', 404));

        return $part;
    }

    public function path(string $id): string
    {
        $part = self::parts($id);

        return ($part[0] === 'save' ? $this->place->saves() : $this->place->made()).'/'.implode('/', array_slice($part, 1));
    }

    /** The game that the next start continues, "save/World/Game". Null: the start makes a new one. */
    public function current(): ?string
    {
        $game = (string) $this->sheet->raw('GameName');
        $world = (string) $this->sheet->raw('GameWorld');
        if (! self::named($game)) {
            return null;
        }
        if (strcasecmp($world, 'RWG') !== 0) {
            return self::named($world) && $this->place->files->has($this->place->saves()."/$world/$game") ? "save/$world/$game" : null;
        }
        // A random world has a name the game made up from the seed. The one played last under this name is taken.
        $found = null;
        foreach ($this->folders($this->place->saves()) as $name => $entry) {
            $there = $this->place->files->in($this->place->saves()."/$name")[$game] ?? null;
            if (($there['folder'] ?? false) && ($found === null || $there['changed'] > $found[1])) {
                $found = ["save/$name/$game", $there['changed']];
            }
        }

        return $found[0] ?? null;
    }

    /** Whether the game has it open, or would open it. */
    public function used(string $id): bool
    {
        $current = $this->current();
        if ($current === null) {
            return $id === 'world/'.$this->sheet->raw('GameWorld');
        }

        return $id === $current || $id === 'world/'.explode('/', $current)[1];
    }

    /**
     * Whether the server runs with other settings than those that stand there now. Then used() speaks of the next start, and nobody can say from here
     * which game is open: every one may be.
     */
    public function held(): bool
    {
        $now = (new Console($this->place->server))->now();
        if ($now['state'] === 'offline') {
            return false;
        }
        if ($now['up'] <= 0) {
            return true;
        }
        $start = time() - $now['up'] + 5;
        $file = $this->place->config();
        $changed = $this->place->files->in(ServerFiles::above($file))[basename($file)]['changed'] ?? '';

        return ($changed !== '' && strtotime($changed) > $start) || (array_any(['GameName', 'GameWorld', 'UserDataFolder', 'SaveGameFolder', 'configfile'], $this->place->bound->has(...))
            && ServerVariable::query()->where('server_id', $this->place->server->id)->where('updated_at', '>', CarbonImmutable::createFromTimestamp($start))->exists());
    }

    /** @return array<string, array<string, mixed>> */
    private function folders(string $path): array
    {
        return array_filter($this->place->files->in($path), fn (array $entry): bool => $entry['folder'] && self::named($entry['name']));
    }

    /** @return list<array{id: string, world: string, game: string, used: bool, size: int|null, changed: string, people: int}> */
    public function games(): array
    {
        $files = $this->place->files;
        $home = $this->place->saves();
        $current = $this->current();
        $all = [];
        foreach ($this->folders($home) as $world => $entry) {
            foreach ($this->folders("$home/$world") as $game => $one) {
                $all[] = ['id' => "save/$world/$game", 'world' => (string) $world, 'game' => (string) $game, 'used' => "save/$world/$game" === $current, 'size' => null, 'changed' => $one['changed'], 'people' => 0];
            }
        }
        // The one in use, then the one played last.
        usort($all, fn (array $one, array $other): int => [$other['used'], $other['changed']] <=> [$one['used'], $one['changed']]);
        foreach (array_slice(array_keys($all), 0, self::MEASURED) as $n) {
            $path = "$home/{$all[$n]['world']}/{$all[$n]['game']}";
            $all[$n]['size'] = array_sum($files->tree($path));
            $all[$n]['people'] = count(array_filter($files->in("$path/Player"), fn (array $file): bool => str_ends_with($file['name'], '.ttp')));
            $main = $files->in($path)['main.ttw'] ?? null;
            $all[$n]['changed'] = $main['changed'] ?? $all[$n]['changed'];
        }

        return $all;
    }

    /** @return list<array{id: string, name: string, used: bool, size: int|null, played: bool}> */
    public function made(): array
    {
        $all = [];
        foreach ($this->folders($this->place->made()) as $name => $entry) {
            $all[] = ['id' => "world/$name", 'name' => (string) $name, 'used' => $this->used("world/$name"), 'size' => count($all) < self::MEASURED ? array_sum($this->place->files->tree($this->place->made()."/$name")) : null,
                'played' => $this->folders($this->place->saves()."/$name") !== []];
        }

        return $all;
    }

    /** @return list<string> */
    public function shipped(): array
    {
        return array_values(array_filter(array_map(strval(...), array_keys($this->folders(self::SHIPPED))), fn (string $name): bool => ! in_array($name, self::NOT_PLAYED, true)));
    }

    public function there(string $id): bool
    {
        $path = $this->path($id);

        return $this->place->files->in(ServerFiles::above($path))[basename($path)]['folder'] ?? false;
    }

    /** @return list<array<string, mixed>> */
    public function copies(): array
    {
        $all = [];
        foreach ($this->place->files->in(self::COPIES) as $stamp => $entry) {
            $note = $entry['folder'] && preg_match(Keep::STAMP, (string) $stamp) === 1 ? $this->note((string) $stamp) : null;
            if ($note !== null) {
                $all[] = ['id' => (string) $stamp, 'at' => $note['at'], 'of' => $note['of'], 'why' => $note['why'], 'by' => $note['by'], 'packed' => $note['packed'],
                    'size' => $this->place->files->size(self::COPIES."/$stamp/world.tar.gz") ?? array_sum($note['files'])];
            }
        }
        usort($all, fn (array $one, array $other): int => strcmp($other['id'], $one['id']));

        return $all;
    }

    /** @return array{of: string, why: string, by: ?string, at: string, packed: bool, files: array<string, int>}|null null: no copy, or one that is not finished */
    public function note(string $stamp): ?array
    {
        throw_unless(preg_match(Keep::STAMP, $stamp) === 1, new Refused('gone', 404));
        $note = json_decode($this->place->files->text(self::COPIES."/$stamp/note.json", 10_000_000) ?? '', true, 8);
        // The file lies where people can write: it is not believed.
        if (! is_array($note) || ! is_string($note['of'] ?? null) || ! is_array($note['files'] ?? null) || rescue(fn (): array => self::parts($note['of']), null, false) === null) {
            return null;
        }
        $files = array_filter($note['files'], fn (mixed $size, int|string $path): bool => is_int($size) && ! str_contains((string) $path, '..'), ARRAY_FILTER_USE_BOTH);

        return ['of' => $note['of'], 'why' => in_array($note['why'] ?? null, ['hand', 'plan', 'back', 'gone'], true) ? $note['why'] : 'hand', 'by' => is_string($note['by'] ?? null) ? mb_substr($note['by'], 0, 100) : null,
            'at' => Keep::when($stamp), 'packed' => ($note['packed'] ?? true) === true, 'files' => $files];
    }

    /** @param array<string, int> $files */
    public function sign(string $stamp, string $of, string $why, ?string $by, bool $packed, array $files): void
    {
        Keep::put($this->place->files, self::COPIES."/$stamp/note.json", json_encode(['of' => $of, 'why' => $why, 'by' => $by, 'packed' => $packed, 'files' => (object) $files], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES));
    }

    /** Copies planned restarts made, over the number the owner of the panel chose. Those made by hand and what was replaced or deleted stay. */
    public function tidy(int $most): void
    {
        $old = array_slice(array_values(array_filter($this->copies(), fn (array $copy): bool => $copy['why'] === 'plan')), max(1, $most));
        $old === [] || $this->place->files->remove(...array_map(fn (array $copy): string => self::COPIES."/{$copy['id']}", $old));
    }

    /** Deleted with a way back: the folder is only put aside. */
    public function drop(string $id, ?string $by): void
    {
        throw_unless($this->there($id), new Refused('gone', 404));
        throw_if($this->used($id), new Refused('used'));
        throw_if($this->held(), new Refused('open'));
        $stamp = Keep::stamp();
        // Signed first, so that also half of it can be found again.
        $this->sign($stamp, $id, 'gone', $by, false, $this->place->files->tree($this->path($id)));
        $this->place->files->move([['from' => $this->path($id), 'to' => self::COPIES."/$stamp/files"]]);
    }
}
