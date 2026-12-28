<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** Whether a server runs 7 Days to Die, and where on it things lie. Paths are seen from the root of the server, without a slash in front. */
final class Place
{
    /** Where the Linux program keeps worlds and saved games when nothing else is said. */
    private const string HOME = '.local/share/7DaysToDie';

    private ?Config $config = null;

    private bool $looked = false;

    private function __construct(public readonly Server $server, public readonly ServerFiles $files, public readonly Bound $bound) {}

    public static function fits(Server $server): bool
    {
        $chosen = array_filter(array_map(fn (mixed $name): string => mb_strtolower(trim((string) $name)), (array) (new ExtensionSettings('sevendays')->get('eggs') ?? [])));
        if ($chosen !== []) {
            return in_array(mb_strtolower($server->egg->name), $chosen, true);
        }

        return preg_match('/7DaysToDie|serverconfig\.xml/i', $server->startup) === 1 || preg_match('/\b7\s*days?\s*to\s*die\b|\b7dtd\b/i', $server->egg->name) === 1
            // The number of the program at Steam. The menu asks this for every server, so an egg is only looked at now and then.
            || Cache::remember('sevendays:egg:'.$server->egg_id, 600, fn (): bool => $server->egg->variables()->where('default_value', '294420')->exists());
    }

    public static function of(Server $server, ?ServerFiles $files = null): self
    {
        throw_unless(self::fits($server), new Refused('game', 404));

        return new self($server, $files ?? new ServerFiles($server), Bound::of($server));
    }

    public function config(): string
    {
        return self::inside($this->bound->value('configfile') ?? '') ?? 'serverconfig.xml';
    }

    private function said(string $name): ?string
    {
        if (! $this->looked) {
            $this->looked = true;
            $this->config = Config::read($this->files->text($this->config()) ?? '');
        }

        return ($this->bound->has($name) ? $this->bound->value($name) : $this->config?->value($name)) ?: null;
    }

    /** A folder as the game names it, seen from the root of the server. Null: nothing named, or outside of the server. */
    public static function inside(string $path): ?string
    {
        $path = trim(str_replace('\\', '/', $path));
        $path = (string) preg_replace('~^(?:/home/container/|/mnt/server/|(?:\./)+)~', '', $path);
        $path = rtrim($path, '/');

        return $path === '' || $path[0] === '/' || preg_match('~[\x00-\x1f]|^[A-Za-z]:|(^|/)\.\.?(/|$)|//~', $path) === 1 || str_starts_with($path, ServerFiles::OURS) ? null : $path;
    }

    /** The folder with GeneratedWorlds, Saves and a second Mods. */
    public function data(): string
    {
        $said = $this->said('UserDataFolder');

        return $said === null ? self::HOME : self::inside($said) ?? throw new Refused('outside');
    }

    public function saves(): string
    {
        $said = $this->said('SaveGameFolder');

        return $said === null ? $this->data().'/Saves' : self::inside($said) ?? throw new Refused('outside');
    }

    public function made(): string
    {
        return $this->data().'/GeneratedWorlds';
    }

    public function people(): string
    {
        $name = $this->said('AdminFileName') ?? 'serveradmin.xml';

        return $this->saves().'/'.(preg_match('/^[\w .-]{1,80}\.xml$/D', $name) === 1 && ! str_contains($name, '..') ? $name : 'serveradmin.xml');
    }

    /** Both folders the game loads mods from. @return list<string> */
    public function mods(): array
    {
        return ['Mods', $this->data().'/Mods'];
    }
}
