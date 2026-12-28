<?php

declare(strict_types=1);

namespace SevenDays;

use Pterodactyl\Services\Extensions\ExtensionSettings;
use Throwable;

/** Where an archive may be fetched from: https, and only hosts the owner of the panel named. Every step of a redirect is looked at the same way. */
final class Hosts
{
    /** GitHub sends a release on to one of its own stores. */
    public const array USUAL = ['github.com', 'codeload.github.com', 'objects.githubusercontent.com', 'release-assets.githubusercontent.com'];

    private const int MOST = 1_000_000_000;

    /** @return list<string> */
    public static function all(): array
    {
        return array_values(array_filter(array_map(fn (mixed $host): string => strtolower(trim((string) $host)), (array) (new ExtensionSettings('sevendays')->get('hosts') ?? self::USUAL))));
    }

    /** @param list<string> $hosts */
    public static function allowed(string $url, array $hosts): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && strtolower($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['pass']) && in_array($parts['port'] ?? 443, [443], true)
            && in_array(strtolower($parts['host'] ?? ''), $hosts, true) && preg_match('/[\x00-\x20\x7f\\\\]/', $url) !== 1;
    }

    /** @return array{url: string, file: string, size: int} */
    public static function look(string $url, int $room): array
    {
        $hosts = self::all();
        $name = '';
        for ($step = 0; $step < 6; $step++) {
            throw_unless(self::allowed($url, $hosts), new Refused('host', 422, ['name' => mb_substr((string) (parse_url($url, PHP_URL_HOST) ?: ''), 0, 100)]));
            $name = self::name((string) parse_url($url, PHP_URL_PATH)) ?? $name;
            try {
                $answer = Outside::to($url)->head($url);
            } catch (Throwable) {
                throw new Refused('fetch_failed', 422);
            }
            if ($answer->redirect()) {
                $to = $answer->header('Location');
                // Within the same host it may leave out the front.
                $url = str_starts_with($to, '/') && ! str_starts_with($to, '//') ? 'https://'.parse_url($url, PHP_URL_HOST).$to : $to;

                continue;
            }
            throw_unless($answer->successful(), new Refused('fetch_failed', 422));
            $size = (int) $answer->header('Content-Length');
            // The node fetches nothing that does not say how large it is. The archives GitHub packs from the source on request do not.
            throw_if($size <= 0, new Refused('fetch_unsized', 422));
            throw_if($size > min(self::MOST, $room), new Refused('fetch_large', 422));
            preg_match('/filename="?([^";]+)"?/i', $answer->header('Content-Disposition'), $part);

            return ['url' => $url, 'file' => bin2hex(random_bytes(2)).'-'.(self::name($part[1] ?? '') ?? ($name !== '' ? $name : throw new Refused('only_zip', 422))), 'size' => $size];
        }
        throw new Refused('fetch_failed', 422);
    }

    private static function name(string $path): ?string
    {
        $name = trim((string) preg_replace('/[^\w.-]+/', '-', rawurldecode(basename($path))), '-.');

        return preg_match('/\.zip$/i', $name) === 1 && ! str_contains($name, '..') ? substr($name, -120) : null;
    }
}
