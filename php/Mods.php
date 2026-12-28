<?php

declare(strict_types=1);

namespace SevenDays;

/**
 * Mods are folders with a ModInfo.xml. The game loads all it finds in its two folders when it starts, so one that is switched off lies in our own
 * folder, and one that was deleted lies there too, until somebody deletes it for good. "on/0/Name" is one that is on, in the first of the two.
 */
final readonly class Mods
{
    public const string OFF = ServerFiles::OURS.'/mods-off';

    public const string GONE = ServerFiles::OURS.'/mods-gone';

    /** These come with the game itself and come back with every update. */
    private const string THEIRS = '/^(?:0_)?TFP_/';

    public function __construct(private Place $place) {}

    /** @return array{string, int, string} on or off, which folder, its name */
    public static function parts(string $id): array
    {
        throw_unless(preg_match('~^(on|off)/([01])/([^/]{1,150})$~Du', $id, $part) === 1 && self::named($part[3]), new Refused('gone', 404));

        return [$part[1], (int) $part[2], $part[3]];
    }

    public static function named(string $name): bool
    {
        return preg_match('~^[^/\\\\\x00-\x1f\x7f.][^/\\\\\x00-\x1f\x7f]{0,149}$~Du', $name) === 1;
    }

    public function path(string $id): string
    {
        [$state, $home, $name] = self::parts($id);

        return ($state === 'on' ? $this->place->mods()[$home] : self::OFF."/$home")."/$name";
    }

    /** @return list<array<string, mixed>> */
    public function all(?string $version): array
    {
        $all = [];
        foreach ([0, 1] as $home) {
            foreach (['on' => $this->place->mods()[$home], 'off' => self::OFF."/$home"] as $state => $folder) {
                foreach ($this->place->files->in($folder) as $name => $entry) {
                    if ($entry['folder'] && self::named((string) $name)) {
                        $all[] = ['id' => "$state/$home/$name", 'folder' => (string) $name, 'on' => $state === 'on'] + $this->about("$folder/$name", (string) $name, $version);
                    }
                    throw_if(count($all) > 500, new Refused('too_many'));
                }
            }
        }
        usort($all, fn (array $one, array $other): int => [$one['theirs'], mb_strtolower((string) $one['name'])] <=> [$other['theirs'], mb_strtolower((string) $other['name'])]);

        return $all;
    }

    /** @return array<string, mixed> */
    private function about(string $path, string $name, ?string $version): array
    {
        $in = $this->place->files->in($path);
        $info = isset($in['ModInfo.xml']) ? ModInfo::read($this->place->files->text("$path/ModInfo.xml", 200_000) ?? '') : null;

        return ['name' => $info['name'] ?? $name, 'version' => $info['version'] ?? null, 'author' => $info['author'] ?? null, 'about' => $info['about'] ?? null, 'for' => $info['for'] ?? null, 'old' => $info['old'] ?? false, 'info' => $info !== null,
            'misfit' => ModInfo::misfit($info['for'] ?? null, $version), 'program' => array_any(array_keys($in), fn (string|int $file): bool => preg_match('/\.dll$/i', (string) $file) === 1), 'theirs' => preg_match(self::THEIRS, $name) === 1];
    }

    /** @return list<array{id: string, name: string, at: string}> */
    public function gone(): array
    {
        $all = [];
        foreach ($this->place->files->in(self::GONE) as $stamp => $entry) {
            if ($entry['folder'] && preg_match(Keep::STAMP, (string) $stamp) === 1) {
                foreach ($this->place->files->in(self::GONE."/$stamp") as $name => $one) {
                    $one['folder'] && self::named((string) $name) && $all[] = ['id' => (string) $stamp, 'name' => (string) $name, 'at' => Keep::when((string) $stamp)];
                }
            }
        }
        usort($all, fn (array $one, array $other): int => strcmp($other['id'], $one['id']));

        return $all;
    }

    /** Where in an unpacked archive the mods lie. A mod is not looked into any further. @return list<string> */
    public function find(string $folder, int $deep = 4): array
    {
        $in = $this->place->files->in($folder);
        if (isset($in['ModInfo.xml']) && ! $in['ModInfo.xml']['folder']) {
            return [$folder];
        }
        $all = [];
        foreach ($deep > 0 ? $in : [] as $name => $entry) {
            $entry['folder'] && $all = [...$all, ...$this->find("$folder/$name", $deep - 1)];
            throw_if(count($all) > 200, new Refused('too_many'));
        }

        return $all;
    }

    /** Archives that were uploaded, fetched or put there by SFTP. @return list<array{name: string, size: int, changed: string}> */
    public function arrivals(): array
    {
        $all = array_filter($this->place->files->in(Worlds::ARRIVALS), fn (array $entry): bool => ! $entry['folder'] && self::archive($entry['name']));

        return array_values(array_map(fn (array $entry): array => array_diff_key($entry, ['folder' => 0]), $all));
    }

    public static function archive(string $name): bool
    {
        return preg_match('/^[^\/\\\\\x00-\x1f]{1,200}\.zip$/Diu', $name) === 1 && ! str_contains($name, '..') && $name[0] !== '.';
    }
}
