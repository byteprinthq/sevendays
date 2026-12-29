<?php

declare(strict_types=1);

namespace SevenDays;

use ZipArchive;

/**
 * Reads what is in an archive before the node unpacks it. The node lets a name such as "../.." write beside the folder it unpacks into, anywhere
 * in the server: such an archive is refused, and so are links, cut ones and what is no archive at all.
 * Taken from the extension Worlds (php/Entries.php). Here only a zip is taken.
 */
final class Entries
{
    /** The table of a zip stands at its end; no world has a larger one. */
    private const int TAIL = 24_000_000;

    /** The last words of a zip, which say where its table begins, are much shorter than this. */
    private const int END = 1_000_000;

    private const int MOST = 200_000;

    /** Archives that carry the kind of a file, a link for example, as Unix does: 3 is Unix, 19 a Mac. The node reads both. */
    private const array UNIX = [3, 19];

    /** A request and a step of a job do not wait longer for the reading. */
    private const int SECONDS = 20;

    /** @var array<string, int> path => size, folders are not in it */
    private array $files = [];

    private int $size = 0;

    private function __construct(private readonly int $largest) {}

    public static function check(ServerFiles $files, string $path, int $largest): void
    {
        $length = $files->size($path) ?? throw new Refused('gone', 404);
        throw_unless(preg_match('/\.zip$/Di', $path) === 1 && str_starts_with((string) $files->head($path, 4), "PK\x03\x04"), new Refused('archive'));
        $entries = new self($largest);
        $entries->zip($length, fn (callable $take) => $files->pour($path, $take, self::SECONDS));
        throw_if($entries->files === [], new Refused('archive'));
    }

    private function add(string $name, int $size, bool $folder): void
    {
        if ($name === '' || strlen($name) > 1000 || preg_match('~[\\\\\x00-\x1f\x7f]|^/|^[A-Za-z]:|(^|/)\.\.(/|$)|[^/]{256}~', $name)) {
            throw new Refused('archive');
        }
        if ($size < 0 || ($this->size += $size) > $this->largest) {
            throw new Refused('archive');
        }
        if ($folder) {
            return;
        }
        $path = implode('/', array_filter(explode('/', $name), fn (string $part): bool => $part !== '' && $part !== '.'));
        if ($path === '' || isset($this->files[$path])) {
            throw new Refused('archive');
        }
        if (count($this->files) >= self::MOST) {
            throw new Refused('archive');
        }
        $this->files[$path] = $size;
    }

    private function zip(int $length, callable $pour): void
    {
        // The table is all we need first: it is put at its place in a file that is empty before it. Piece by piece, and never in the memory: the queue of a
        // panel with many extensions has little left.
        $here = tempnam(sys_get_temp_dir(), 'sevendays');
        $parts = [];
        try {
            $file = fopen($here, 'r+b');
            ftruncate($file, $length);
            $from = max(0, $length - self::TAIL);
            $got = 0;
            fseek($file, $from);
            $pour(function (string $more) use ($file, $from, $length, &$got): void {
                $before = $from - $got;
                $got += strlen($more);
                if ($got > $length) {
                    throw new Refused('archive');
                }
                if ($got > $from) {
                    fwrite($file, $before > 0 ? substr($more, $before) : $more);
                }
            });
            if ($got !== $length) {
                throw new Refused('archive');
            }
            fseek($file, max(0, $length - self::END));
            $table = self::table($file, $length, (string) stream_get_contents($file));
            $zip = new ZipArchive;
            if ($table === null || $zip->open($here, ZipArchive::RDONLY) !== true) {
                throw new Refused('archive');
            }
            if ($zip->numFiles > self::MOST) {
                throw new Refused('archive');
            }
            for ($n = 0; $n < $zip->numFiles; $n++) {
                $entry = $zip->statIndex($n, ZipArchive::FL_ENC_RAW);
                if ($entry === false) {
                    throw new Refused('archive');
                }
                if (($entry['encryption_method'] ?? 0) !== 0) {
                    throw new Refused('archive');
                }
                if ($zip->getExternalAttributesIndex($n, $system, $how) && in_array($system, self::UNIX, true) && ! in_array(($how >> 16) & 0170000, [0, 0100000, 0040000], true)) {
                    throw new Refused('archive');
                }
                // Only these two ways of packing can be counted here.
                if (! in_array($entry['comp_method'], [0, 8], true)) {
                    throw new Refused('archive');
                }
                $this->add($entry['name'], (int) $entry['size'], str_ends_with($entry['name'], '/'));
                $parts[] = [self::entry($file), $entry['comp_size'], $entry['size'], $entry['comp_method'] === 8];
            }
            $zip->close();
        } finally {
            if (is_resource($file ?? null)) {
                fclose($file);
            }
            @unlink($here);
        }
        $this->count($parts, $table, $pour);
    }

    /** Where the table of a zip begins. @param resource $file */
    private static function table($file, int $length, string $tail): ?int
    {
        $end = strrpos($tail, "PK\x05\x06");
        if ($end === false || strlen($tail) - $end < 22) {
            return null;
        }
        $begin = unpack('V', $tail, $end + 16)[1];
        // Above 4 GB the place stands in a second table.
        if ($begin === 0xFFFFFFFF) {
            $more = $end >= 20 && substr($tail, $end - 20, 4) === "PK\x06\x07" ? unpack('P', $tail, $end - 12)[1] - ($length - strlen($tail)) : -1;
            if ($more < 0 || $more + 56 > strlen($tail) || substr($tail, $more, 4) !== "PK\x06\x06") {
                return null;
            }
            $begin = unpack('P', $tail, $more + 48)[1];
        }
        if ($begin < $length - self::TAIL || $begin >= $length) {
            return null;
        }
        fseek($file, $begin);

        return $begin;
    }

    /** Where the next entry of the table lies. @param resource $file */
    private static function entry($file): int
    {
        $head = (string) fread($file, 46);
        if (strlen($head) !== 46 || ! str_starts_with($head, "PK\x01\x02")) {
            throw new Refused('archive');
        }
        $one = unpack('Vpacked/Vsize/vname/vextra/vnote', $head, 20);
        $at = unpack('V', $head, 42)[1];
        $rest = $one['name'] + $one['extra'] + $one['note'];
        $extra = $rest === 0 ? '' : substr((string) fread($file, $rest), $one['name'], $one['extra']);
        if ($at !== 0xFFFFFFFF) {
            return $at;
        }
        for ($n = 0; $n + 4 <= strlen($extra); $n += 4 + $part['long']) {
            $part = unpack('vkind/vlong', $extra, $n);
            $skip = $n + 4 + ($one['size'] === 0xFFFFFFFF ? 8 : 0) + ($one['packed'] === 0xFFFFFFFF ? 8 : 0);
            if ($part['kind'] === 1 && $skip + 8 <= min(strlen($extra), $n + 4 + $part['long'])) {
                return unpack('P', $extra, $skip)[1];
            }
        }
        throw new Refused('archive');
    }

    /**
     * The table only claims how large everything is. Here all of it is really unpacked once, without keeping it, and it ends at the first byte too many.
     *
     * @param  list<array{0: int, 1: int, 2: int, 3: bool}>  $parts  place, packed size, size, packed or as it is
     */
    private function count(array $parts, int $table, callable $pour): void
    {
        usort($parts, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $at = $next = $left = $out = 0;
        $rest = '';
        $inflate = null;
        $pour(function (string $more) use ($parts, $table, &$at, &$next, &$left, &$out, &$rest, &$inflate): void {
            $rest .= $more;
            while (isset($parts[$next])) {
                [$place, $packed, $size, $small] = $parts[$next];
                if ($left === 0) {
                    // Two entries that share the same bytes are a trick to become very large.
                    if ($place < $at) {
                        throw new Refused('archive');
                    }
                    $cut = min($place - $at, strlen($rest));
                    $rest = substr($rest, $cut);
                    $at += $cut;
                    if ($at < $place || strlen($rest) < 30) {
                        return;
                    }
                    if (! str_starts_with($rest, "PK\x03\x04")) {
                        throw new Refused('archive');
                    }
                    $names = unpack('v2', $rest, 26);
                    $head = 30 + $names[1] + $names[2];
                    if (strlen($rest) < $head) {
                        return;
                    }
                    if ($place + $head + $packed > $table || (! $small && $packed !== $size)) {
                        throw new Refused('archive');
                    }
                    $rest = substr($rest, $head);
                    $at += $head;
                    $left = $packed;
                    $out = 0;
                    $inflate = $small ? inflate_init(ZLIB_ENCODING_RAW) : null;
                }
                $cut = min($left, strlen($rest));
                if ($inflate !== null) {
                    // Small bites: a few bytes can become very many.
                    for ($n = 0; $n < $cut; $n += 4096) {
                        $plain = @inflate_add($inflate, substr($rest, $n, min(4096, $cut - $n)));
                        if ($plain === false || ($out += strlen($plain)) > $size) {
                            throw new Refused('archive');
                        }
                    }
                }
                $rest = substr($rest, $cut);
                $at += $cut;
                $left -= $cut;
                if ($left > 0) {
                    return;
                }
                if ($inflate !== null && ($out !== $size || inflate_get_status($inflate) !== ZLIB_STREAM_END)) {
                    throw new Refused('archive');
                }
                $next++;
            }
            $rest = '';
        });
        if ($next < count($parts)) {
            throw new Refused('archive');
        }
    }
}
