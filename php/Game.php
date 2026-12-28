<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/**
 * Speaks to the running game through the console of the panel; the usual egg hands every line to the game's telnet. Its answers were read in guides
 * and logs of others, not on a real server, so they are read tolerantly, and what was not understood is shown as the game said it.
 */
final readonly class Game
{
    /** A line of the game's own log; whatever people write in the chat stands behind one of these and is never taken for an answer. */
    private const string LOG = '/^\s*\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\b/';

    private const int REMEMBER = 45;

    /** Commands not every version or server has. The game is asked before they are used. */
    public const array EXTRA = ['whisper' => ['sayplayer', 'pm'], 'teleport' => ['teleportplayer'], 'give' => ['give']];

    public function __construct(private Server $server, private Console $console) {}

    /**
     * Who is on and what time it is there. Asked at most every 45 seconds, whoever looks: each question is a line in the console.
     *
     * @return array{players: list<array<string, mixed>>|null, time: array{day: int, hour: int, minute: int}|null, version: string|null, frames: int|null, raw: list<string>, at: int}
     */
    public function look(bool $fresh = false): array
    {
        $key = 'sevendays:look:'.$this->server->id;
        $known = $fresh ? null : Cache::get($key);
        if (is_array($known)) {
            return $known;
        }
        $raw = [];
        $players = $this->console->ask('lp', function (array $lines) use (&$raw): ?array {
            $raw = $lines;

            return self::players($lines);
        });
        $raw = $players === null ? self::answer($raw) : [];
        // Whoever does not answer the first question is not asked three.
        $time = $players === null ? null : $this->time();
        $version = $players === null ? null : $this->version();
        $look = ['players' => $players, 'time' => $time, 'version' => $version, 'frames' => self::frames($this->console->shown()), 'raw' => $raw, 'at' => time()];
        Cache::put($key, $look, self::REMEMBER);

        return $look;
    }

    /** @return array{day: int, hour: int, minute: int}|null */
    public function time(): ?array
    {
        return $this->console->ask('gettime', self::clock(...));
    }

    private function version(): ?string
    {
        $key = 'sevendays:version:'.$this->server->id;

        return Cache::get($key) ?? tap($this->console->ask('version', self::release(...), 4), fn (?string $found) => $found === null || Cache::put($key, $found, 900));
    }

    public function forget(): void
    {
        Cache::forget('sevendays:look:'.$this->server->id);
    }

    /**
     * "1. id=171, Name, pos=(1.0, 2.0, 3.0), rot=(...), remote=True, health=100, ..., pltfmid=Steam_7656, crossid=EOS_00, ip=..., ping=13" and at the
     * end "Total of 1 in the game". A name may hold anything, also a comma and "pos=": what counts is what stands behind the last one.
     *
     * @param  list<string>  $lines
     * @return list<array{id: int, name: string, account: string|null, cross: string|null, level: int|null, health: int|null, deaths: int|null, zombies: int|null, ping: int|null, at: array{int, int, int}|null}>|null null: the end of the answer is not there yet
     */
    public static function players(array $lines): ?array
    {
        $all = [];
        foreach ($lines as $line) {
            if (preg_match(self::LOG, $line) === 1) {
                continue;
            }
            if (preg_match('/^\s*Total of (\d+) in the game/i', $line) === 1) {
                return array_values($all);
            }
            if (preg_match('/^\s*\d+\.\s*id=(\d{1,10}),\s?(.*),\s*pos=\(\s*(-?[\d.]+)\s*,\s*(-?[\d.]+)\s*,\s*(-?[\d.]+)\s*\)(.*)$/u', $line, $part) !== 1) {
                continue;
            }
            preg_match_all('/(\w+)=([^,()]*)/', $part[6], $rest, PREG_SET_ORDER);
            $more = [];
            foreach ($rest as [, $key, $value]) {
                $more[strtolower($key)] ??= trim($value);
            }
            $number = fn (string $key): ?int => isset($more[$key]) && preg_match('/^-?\d{1,9}$/D', $more[$key]) === 1 ? (int) $more[$key] : null;
            $account = $more['pltfmid'] ?? (isset($more['steamid']) ? 'Steam_'.$more['steamid'] : '');
            $all[] = ['id' => (int) $part[1], 'name' => mb_substr(trim($part[2]), 0, 100), 'account' => preg_match(Admins::ACCOUNT, $account) === 1 ? $account : null, 'cross' => preg_match(Admins::ACCOUNT, $more['crossid'] ?? '') === 1 ? $more['crossid'] : null,
                'level' => $number('level'), 'health' => $number('health'), 'deaths' => $number('deaths'), 'zombies' => $number('zombies'), 'ping' => $number('ping'), 'at' => array_map(fn (string $one): int => (int) round((float) $one), [$part[3], $part[4], $part[5]])];
        }

        return null;
    }

    /** "Day 12, 14:35" @param list<string> $lines @return array{day: int, hour: int, minute: int}|null */
    public static function clock(array $lines): ?array
    {
        foreach ($lines as $line) {
            if (preg_match(self::LOG, $line) !== 1 && preg_match('/^\s*Day\s+(\d{1,7}),?\s+(\d{1,2}):(\d\d)\b/i', $line, $part) === 1 && (int) $part[1] > 0 && (int) $part[2] < 24 && (int) $part[3] < 60) {
                return ['day' => (int) $part[1], 'hour' => (int) $part[2], 'minute' => (int) $part[3]];
            }
        }

        return null;
    }

    /** "Game version: V 1.4 (b8) Compatibility Version: V 1.4" @param list<string> $lines */
    public static function release(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/^\s*(?:Game )?version:\s*((?:V|Alpha|A)?\s*\d[\w. ]*(?:\([\w.]+\))?)/i', $line, $part) === 1) {
                return mb_substr(trim((string) preg_replace('/\s+Compatibility.*$/i', '', $part[1])), 0, 40);
            }
        }

        return null;
    }

    /** From the line the game writes by itself: "... INF Time: 63.36m FPS: 39.69 Heap: ..." @param list<string> $lines */
    public static function frames(array $lines): ?int
    {
        foreach (array_reverse($lines) as $line) {
            if (preg_match(self::LOG, $line) === 1 && preg_match('/\bINF Time: [\d.,]+m FPS: (\d{1,4})(?:[.,]\d+)? /', $line, $part) === 1) {
                return (int) $part[1];
            }
        }

        return null;
    }

    /**
     * What a person may read of an answer: without the game's log and without the addresses of players.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    public static function answer(array $lines): array
    {
        $own = array_filter($lines, fn (string $line): bool => trim($line) !== '' && preg_match(self::LOG, $line) !== 1);

        return array_slice(array_values(array_map(fn (string $line): string => mb_substr((string) preg_replace(['/\bip=[^,\s]+/i', '/\b\d{1,3}(?:\.\d{1,3}){3}\b/'], ['ip=...', '...'], $line), 0, 400), $own)), 0, 20);
    }

    /** Whether the game seems to say no. @param list<string> $answer */
    public static function doubt(array $answer): bool
    {
        return array_any($answer, fn (string $line): bool => preg_match('/not (?:a valid|found|online)|no (?:such|player)|invalid|unknown|wrong number|usage:|cannot|could not|error/i', $line) === 1);
    }

    /** Words of people inside a command: never a quote that ends it early, never a second line. */
    public static function quoted(string $text): string
    {
        return '"'.str_replace(['"', '\\'], ["'", '/'], Say::clean($text)).'"';
    }

    public function say(string $text): void
    {
        $this->console->say('say '.self::quoted($text));
    }

    public function save(): void
    {
        $this->console->say('saveworld');
    }

    public function leave(): void
    {
        $this->console->say('shutdown');
    }

    /** @return list<string> */
    public function tell(string $command): array
    {
        return self::answer($this->console->tell($command));
    }

    /** The name of a command of this server, or null when the game does not know any of them. */
    public function offers(string $what): ?string
    {
        $key = "sevendays:offers:$what:".$this->server->id;
        $found = Cache::get($key);
        if ($found === null) {
            $found = '';
            foreach (self::EXTRA[$what] as $name) {
                if (self::explained($name, $this->tell("help $name"))) {
                    $found = $name;
                    break;
                }
            }
            Cache::put($key, $found, $found === '' ? 120 : 3600);
        }

        return $found === '' ? null : $found;
    }

    /** Whether the answer to "help <name>" explains it. @param list<string> $answer */
    public static function explained(string $name, array $answer): bool
    {
        return ! array_any($answer, fn (string $line): bool => preg_match('/unknown|not found|no (?:such )?(?:command|help)/i', $line) === 1)
            && array_any($answer, fn (string $line): bool => preg_match('/\b'.preg_quote($name, '/').'\b/i', $line) === 1 && trim($line) !== "help $name");
    }
}
