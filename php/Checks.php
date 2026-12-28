<?php

declare(strict_types=1);

namespace SevenDays;

/** How the server is, said in sentences: a word for each, "checks.<word>" in every language. */
final class Checks
{
    /**
     * @param  array<string, mixed>|null  $look
     * @return list<array{word: string, level: string, about: array<string, string|int>, to: ?string}>
     */
    public static function find(Place $place, Sheet $sheet, bool $waiting, ?array $look): array
    {
        $all = [];
        $say = function (string $word, string $level, array $about = [], ?string $to = null) use (&$all): void {
            $all[] = ['word' => $word, 'level' => $level, 'about' => $about, 'to' => $to];
        };
        if ($sheet->trouble !== null) {
            $say($sheet->trouble === 'broken' ? 'config_broken' : 'no_config', 'bad', [], $sheet->trouble === 'broken' ? 'settings' : null);

            return $all;
        }
        $waiting && $say('waiting', 'note', [], 'settings');
        $ports = $place->server->allocations->pluck('port')->map(fn (mixed $port): int => (int) $port)->all();
        if ($sheet->on('TelnetEnabled')) {
            // Whoever gets in there owns the game; it is not encrypted.
            in_array($sheet->number('TelnetPort'), $ports, true) && $say('telnet_open', 'bad', ['port' => (int) $sheet->number('TelnetPort')], 'settings');
        } elseif ($sheet->raw('TelnetEnabled') !== null) {
            $say('telnet_off', 'note', [], 'settings');
        }
        $sheet->on('WebDashboardEnabled') && in_array($sheet->number('WebDashboardPort'), $ports, true) && $say('dashboard_open', 'note', ['port' => (int) $sheet->number('WebDashboardPort')], 'settings');
        (string) $sheet->raw('ServerPassword') === '' && $sheet->raw('ServerVisibility') === '2' && $say('open_to_all', 'note', [], 'settings');
        $sheet->on('BuildCreate') && $say('creative', 'bad', [], 'settings');
        ($sheet->number('MaxSpawnedZombies') ?? 0) > 100 && $say('many_zombies', 'note', ['count' => (int) $sheet->number('MaxSpawnedZombies')], 'settings');
        try {
            $mods = array_filter(new Mods($place)->all($look['version'] ?? null), fn (array $mod): bool => $mod['on'] && ! $mod['theirs']);
            $programs = array_filter($mods, fn (array $mod): bool => $mod['program']);
            if ($sheet->on('EACEnabled')) {
                $programs === [] || $say('eac_mods', 'bad', ['name' => (string) reset($programs)['name']], 'settings');
            } elseif ($sheet->raw('EACEnabled') !== null && $programs === []) {
                $say('eac_off', 'note', [], 'settings');
            }
            $misfit = array_filter($mods, fn (array $mod): bool => $mod['misfit']);
            $misfit === [] || $say('mod_misfit', 'note', ['name' => (string) reset($misfit)['name']], 'mods');
            $place->files->has($place->people()) && new Admins($place)->trouble === 'broken' && $say('people_broken', 'bad', [], 'players');
        } catch (Refused $problem) {
            $say($problem->getMessage() === 'outside' ? 'outside' : 'unreadable', 'bad');
        }

        return $all;
    }
}
