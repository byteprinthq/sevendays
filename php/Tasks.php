<?php

declare(strict_types=1);

namespace SevenDays;

use Closure;
use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * What a job does, mostly while the server is off. Each task may be cut off at any place and is called again with what it noted in "s".
 * It gives back the seconds to wait before it is called again, or null when it is finished.
 */
final readonly class Tasks
{
    private const int LONGEST = 3600;

    private ServerFiles $files;

    /** @param Closure(array<string, mixed>): mixed $note keeps the state */
    public function __construct(private Place $place, private Job $job, private Closure $note)
    {
        $this->files = $place->files;
    }

    private function worlds(): Worlds
    {
        return new Worlds($this->place, new Sheet($this->place));
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return $this->job->data['s'] ?? [];
    }

    /** @param array{sealed: string} $do */
    public function settings(array $do): ?int
    {
        [$values, $was] = json_decode(Crypt::decryptString($do['sealed']), true, 8, JSON_THROW_ON_ERROR);
        $sheet = new Sheet($this->place);
        foreach ($was as $id => $before) {
            $now = $sheet->raw((string) $id);
            // Somebody else changed the same setting while the players were warned: theirs is not written over unseen.
            throw_unless($now === $before || $now === ($values[$id] ?? null), new Refused('changed'));
        }
        $sheet->write($values, $this->job->user());

        return null;
    }

    /** A whole settings file of before, for one that is broken. @param array{id: string} $do */
    public function mend(array $do): ?int
    {
        new Sheet($this->place)->mend($do['id']);

        return null;
    }

    /** Packs a world or a saved game into one archive in our folder. @param array{of?: string, why: string} $do */
    public function copy(array $do): ?int
    {
        $s = $this->state();
        $worlds = $this->worlds();
        $of = $s['of'] ?? $do['of'] ?? $worlds->current();
        if ($of === null || ! $worlds->there($of)) {
            // Before a planned restart there may simply be no game yet.
            throw_if($do['why'] === 'hand', new Refused('gone'));

            return null;
        }
        $path = $worlds->path($of);
        $list = fn (): array => array_values(array_filter(array_map(strval(...), array_keys($this->files->in($path))), fn (string $name): bool => str_ends_with($name, '.tar.gz')));
        if (! isset($s['packing'])) {
            $s = ['of' => $of, 'before' => $list(), 'mark' => $this->mark($path), 'packing' => time()] + $s;
            ($this->note)($s);
            $names = array_values(array_filter(array_map(strval(...), array_keys($this->files->in($path))), fn (string $name): bool => ! str_ends_with($name, '.tar.gz')));
            throw_if($names === [], new Refused('gone'));
            try {
                $this->files->pack($path, $names);
            } catch (DaemonConnectionException $problem) {
                // Nothing is being packed: asked again, not waited for an hour with the server off.
                ($this->note)(array_diff_key($s, ['packing' => 0]));
                throw $problem;
            }
        }
        $made = array_values(array_diff($list(), $s['before']));
        if ($made === [] || ($size = (int) $this->files->size("$path/$made[0]")) === 0 || $size !== ($s['seen'] ?? null)) {
            throw_if(time() - $s['packing'] > self::LONGEST, new Refused('copy_failed'));
            ($this->note)(['seen' => $size ?? 0] + $s);

            return 3;
        }
        if ($s['mark'] !== $this->mark($path)) {
            // The game saved in between: such a copy may hold two different moments.
            $this->files->remove("$path/$made[0]");
            throw_if(($s['again'] ?? 0) >= 4, new Refused('restless'));
            ($this->note)(['of' => $of, 'again' => ($s['again'] ?? 0) + 1]);

            return 5;
        }
        $stamp = Keep::stamp();
        $this->files->folder(Worlds::COPIES."/$stamp");
        $this->files->move([['from' => "$path/$made[0]", 'to' => Worlds::COPIES."/$stamp/world.tar.gz"]]);
        $worlds->sign($stamp, $of, $do['why'], $this->job->user()?->username, true, $this->files->tree($path));
        $worlds->tidy((int) (new ExtensionSettings('sevendays')->get('copies') ?? 10));

        return null;
    }

    /** Changes when the game saves. */
    private function mark(string $path): string
    {
        $this->files->fresh();
        $all = [];
        $walk = function (string $folder, int $deep) use (&$walk, &$all): void {
            foreach ($this->files->in($folder) as $name => $entry) {
                if ($entry['folder']) {
                    $deep > 0 && $walk("$folder/$name", $deep - 1);
                } elseif (! str_ends_with((string) $name, '.tar.gz')) {
                    $all[] = "$folder/$name:{$entry['size']}:{$entry['changed']}";
                }
            }
        };
        $walk($path, 4);
        sort($all);

        return md5(implode("\n", $all));
    }

    /** What is in a place now becomes a copy that can come back the same way. @param array<string, mixed> $s @return array<string, mixed> */
    private function aside(string $of, array $s): array
    {
        if ($s['moved'] ?? false) {
            return $s;
        }
        $worlds = $this->worlds();
        $path = $worlds->path($of);
        if (! isset($s['aside'])) {
            $tree = $this->files->tree($path);
            $stamp = Keep::stamp();
            $s = ['of' => $of, 'aside' => $tree === [] ? '' : $stamp] + $s;
            if ($tree !== []) {
                // Signed first: also half of it can be found again.
                $worlds->sign($stamp, $of, 'back', $this->job->user()?->username, false, $tree);
                $this->files->folder(Worlds::COPIES."/$stamp/files");
            }
            ($this->note)($s);
        }
        $s['aside'] === '' || $this->shift($path, Worlds::COPIES."/{$s['aside']}/files");
        $s['moved'] = true;
        ($this->note)($s);

        return $s;
    }

    private function shift(string $from, string $to): void
    {
        $moves = [];
        foreach (array_keys($this->files->in($from)) as $name) {
            if (! $this->files->has("$to/$name")) {
                $moves[] = ['from' => "$from/$name", 'to' => "$to/$name"];
            }
        }
        $moves === [] || $this->files->move($moves);
    }

    /** A way back went wrong. @param array<string, mixed> $s */
    public function undo(array $s): void
    {
        $path = $this->worlds()->path($s['of']);
        // Where it came from it still is, or it goes back there.
        if (isset($s['source']) && ($s['moved'] ?? false)) {
            $this->files->folder($s['source']);
            $this->shift($path, $s['source']);
        }
        // Only once everything of before is safe aside, what lies here is the half that was being brought.
        if (($s['moved'] ?? false) && isset($s['bringing'])) {
            $half = array_map(strval(...), array_keys($this->files->in($path)));
            $half === [] || $this->files->remove(...array_map(fn (string $name): string => "$path/$name", $half));
        }
        if ($s['aside'] !== '') {
            $this->files->folder($path);
            $this->shift(Worlds::COPIES."/{$s['aside']}/files", $path);
            $this->files->remove(Worlds::COPIES."/{$s['aside']}");
        }
    }

    /** Brings a copy back. @param array{copy: string} $do */
    public function back(array $do): ?int
    {
        $worlds = $this->worlds();
        $note = $worlds->note($do['copy']) ?? throw new Refused('gone');
        $s = $this->state();
        // Meant for a place the game does not have open; that may have changed.
        throw_if(! ($this->job->data['off'] ?? true) && ($worlds->used($note['of']) || $worlds->held()) && ! isset($s['aside']), new Refused('used'));
        $path = $worlds->path($note['of']);
        $home = Worlds::COPIES."/{$do['copy']}";
        if (! isset($s['aside'])) {
            throw_unless($this->files->has($note['packed'] ? "$home/world.tar.gz" : "$home/files"), new Refused('gone'));
        }
        $s = $this->aside($note['of'], $s);
        $this->files->folder($path);
        if (! $note['packed']) {
            $s = ['source' => "$home/files"] + $s;
            ($this->note)($s);
            $this->shift("$home/files", $path);
        } elseif (! isset($s['bringing']) || ($s['again'] ?? false)) {
            $s = ['bringing' => time(), 'again' => false] + $s;
            ($this->note)($s);
            try {
                $done = $this->files->unpack("$home/world.tar.gz", $path);
            } catch (DaemonConnectionException $problem) {
                throw_if(ServerFiles::refused($problem), new Refused('copy_broken'));
                // The node was away or had too much to do: asked again, and the copy is not called broken.
                ($this->note)(['again' => true] + $s);
                throw $problem;
            }
            ($this->note)($s = ['told' => $done] + $s);
        }
        $this->files->fresh();
        $there = $this->files->tree($path);
        if (! array_all($note['files'], fn (int $size, string|int $name): bool => ($there[$name] ?? null) === $size)) {
            throw_if(($s['told'] ?? true) || time() - $s['bringing'] > self::LONGEST, new Refused('copy_broken'));

            return 4;
        }
        // The files are the world now: an empty copy is not kept.
        $note['packed'] || $this->files->remove($home);

        return null;
    }

    /** Switches mods on and off by moving their folders. @param array{ids: list<string>} $do */
    public function mods(array $do): ?int
    {
        $mods = new Mods($this->place);
        $moves = [];
        foreach ($do['ids'] as $id) {
            [$state, $home, $name] = Mods::parts($id);
            $to = $mods->path(($state === 'on' ? 'off' : 'on')."/$home/$name");
            // Done by the run before this one, which was cut off.
            if (! $this->files->has($mods->path($id)) && $this->files->has($to)) {
                continue;
            }
            throw_unless($this->files->has($mods->path($id)), new Refused('gone'));
            throw_if($this->files->has($to), new Refused('there', 409, ['name' => $name]));
            $this->files->folder(ServerFiles::above($to));
            $moves[] = ['from' => $mods->path($id), 'to' => $to];
        }
        $moves === [] || $this->files->move($moves);

        return null;
    }

    /** The node fetches an archive from an address that was checked. @param array{url: string, file: string, size: int} $do */
    public function fetch(array $do): ?int
    {
        $s = $this->state();
        $path = Worlds::ARRIVALS."/{$do['file']}";
        if (! isset($s['pull'])) {
            $this->files->folder(Worlds::ARRIVALS);
            throw_if($this->files->has($path), new Refused('there', 409, ['name' => $do['file']]));
            try {
                $id = (string) Daemon::server($this->place->server)->files()->pull($do['url'], '/'.Worlds::ARRIVALS, ['filename' => $do['file']])->json('identifier');
            } catch (DaemonConnectionException $problem) {
                throw ServerFiles::refused($problem) ? new Refused('fetch_failed') : $problem;
            }
            ($this->note)(['pull' => $id, 'from' => time()]);

            return 2;
        }
        $running = DaemonConnection::forNode($this->place->server->node)->request('GET', "/api/servers/{$this->place->server->uuid}/files/pull")->json('downloads');
        if (array_any(is_array($running) ? $running : [], fn (mixed $one): bool => is_array($one) && ($one['Identifier'] ?? '') === $s['pull']) && time() - $s['from'] < 1200) {
            return 3;
        }
        $this->files->fresh();
        $size = $this->files->size($path);
        // A whole file has the size its host named.
        if ($size === null || $size === 0 || ($do['size'] > 0 && $size !== $do['size'])) {
            $size === null || $this->files->remove($path);
            throw new Refused('fetch_failed');
        }

        return null;
    }

    /** Unpacks an archive with one or more mods. @param array{file: string, replace: bool} $do */
    public function install(array $do): ?int
    {
        throw_unless(Mods::archive($do['file']), new Refused('gone'));
        $mods = new Mods($this->place);
        $s = $this->state();
        $archive = Worlds::ARRIVALS."/{$do['file']}";
        $to = Worlds::UNPACKED."/{$this->job->id}";
        if (! isset($s['bringing'])) {
            throw_unless($this->files->has($archive), new Refused('gone'));
            Entries::check($this->files, $archive, Worlds::room($this->place->server));
            $this->files->folder($to);
            ($this->note)($s = ['bringing' => time()]);
            try {
                ($this->note)($s = ['told' => $this->files->unpack($archive, $to)] + $s);
            } catch (DaemonConnectionException $problem) {
                if (ServerFiles::refused($problem)) {
                    throw new Refused('archive');
                }
                // The node was away: asked again, not waited for.
                ($this->note)([]);
                throw $problem;
            }
        }
        if (! isset($s['found'])) {
            $this->files->fresh();
            $tree = md5(json_encode($this->files->tree($to, [], 8)) ?: '');
            // Without a word from the node it is finished when nothing grows any more.
            if (! ($s['told'] ?? false) && $tree !== ($s['seen'] ?? null)) {
                throw_if(time() - $s['bringing'] > self::LONGEST, new Refused('archive'));
                ($this->note)(['seen' => $tree] + $s);

                return 8;
            }
            $found = [];
            foreach ($mods->find($to) as $folder) {
                // Packed without a folder of its own: the archive gives the name.
                $name = $folder === $to ? trim((string) preg_replace(['/\.zip$/i', '/[^\w -]+/'], ['', '-'], $do['file']), '- ') : basename($folder);
                throw_unless(Mods::named($name) && ! isset($found[$name]), new Refused('archive'));
                throw_if(! $do['replace'] && $this->places($mods, $name) !== [], new Refused('there', 409, ['name' => $name]));
                $found[$name] = $folder;
            }
            throw_if($found === [], new Refused('no_mod'));
            // One that lies right in the unpacked folder cannot hold others.
            $s = ['found' => $found, 'gone' => Keep::stamp()] + $s;
            $this->job->data = ['about' => ['name' => implode(', ', array_slice(array_keys($found), 0, 5)), 'count' => count($found)] + ($this->job->data['about'] ?? [])] + $this->job->data;
            ($this->note)($s);
        }
        foreach ($s['found'] as $name => $folder) {
            $name = (string) $name;
            if (! $this->files->has($folder)) {
                continue;
            }
            // The one of before is put aside with a way back.
            foreach ($this->places($mods, $name) as $old) {
                $this->files->folder(Mods::GONE."/{$s['gone']}");
                $this->files->move([['from' => $mods->path($old), 'to' => Mods::GONE."/{$s['gone']}/$name"]]);
            }
            $this->files->folder('Mods');
            $this->files->move([['from' => $folder, 'to' => "Mods/$name"]]);
            throw_unless($this->files->has("Mods/$name/ModInfo.xml"), new Refused('archive'));
        }
        $this->files->has($archive) && $this->files->remove($archive);
        $this->clear();

        return null;
    }

    /** @return list<string> */
    private function places(Mods $mods, string $name): array
    {
        return array_values(array_filter(["on/0/$name", "on/1/$name", "off/0/$name", "off/1/$name"], fn (string $id): bool => $this->files->has($mods->path($id))));
    }

    /** What was unpacked and is needed no more. */
    public function clear(): void
    {
        $folder = Worlds::UNPACKED."/{$this->job->id}";
        $this->files->fresh();
        $this->files->has($folder) && $this->files->remove($folder);
    }
}
