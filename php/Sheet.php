<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Models\User;

/** The settings of a server: what serverconfig.xml says, and over it what the start command decides. */
final class Sheet
{
    public const string COPIES = ServerFiles::OURS.'/settings';

    /** "missing": no file, "broken": the game cannot read it either. */
    public readonly ?string $trouble;

    /** Changes when somebody changes the file. */
    public readonly string $mark;

    private readonly ?Config $now;

    public function __construct(private readonly Place $place)
    {
        $text = $place->files->text($place->config());
        $this->now = $text === null ? null : Config::read($text);
        $this->trouble = $text === null ? 'missing' : ($this->now === null ? 'broken' : null);
        $this->mark = md5((string) $text);
    }

    /** What counts for the game. */
    public function raw(string $id): ?string
    {
        return $this->place->bound->has($id) ? $this->place->bound->value($id) : $this->now?->value($id);
    }

    public function number(string $id): ?int
    {
        $raw = $this->raw($id);

        return $raw !== null && preg_match('/^-?\d{1,9}$/D', trim($raw)) === 1 ? (int) $raw : null;
    }

    public function on(string $id): bool
    {
        return in_array(strtolower(trim((string) $this->raw($id))), ['true', '1'], true);
    }

    /** @return list<array<string, mixed>> */
    public function rows(User $user): array
    {
        $rows = [];
        foreach (array_keys($this->now->values ?? []) as $id) {
            $id = (string) $id;
            $raw = (string) $this->raw($id);
            $kind = Facts::kind($id, $raw);
            [$min, $max] = Facts::NUMBERS[$id] ?? [null, null];
            $choices = isset(Facts::CHOICES[$id]) ? array_map(strval(...), range(0, Facts::CHOICES[$id])) : [];
            // A number the file holds and nobody here has heard of stays possible.
            $kind !== 'choice' || in_array($raw, $choices, true) || $choices[] = $raw;
            $usual = Facts::usual($id);
            $rows[] = ['id' => $id, 'group' => Facts::group($id), 'kind' => $kind, 'value' => $kind === 'secret' ? null : self::shown($kind, $raw), 'set' => $raw !== '', 'usual' => $usual === null ? null : self::shown($kind, $usual), 'same' => $usual === null || self::same($usual, $raw),
                'min' => $min, 'max' => $max, 'choices' => $choices, 'open' => ! in_array($id, Facts::SHUT, true) && $this->place->bound->open($id, $user), 'bound' => $this->place->bound->has($id), 'shut' => in_array($id, Facts::SHUT, true), 'world' => in_array($id, Facts::WORLD, true)];
        }

        return $rows;
    }

    private static function shown(string $kind, string $raw): string|int|bool
    {
        return match ($kind) {
            'switch' => in_array(strtolower($raw), ['true', '1'], true),
            'whole' => preg_match('/^-?\d{1,9}$/D', $raw) === 1 ? (int) $raw : $raw,
            default => $raw,
        };
    }

    public static function same(?string $one, ?string $other): bool
    {
        return $one === $other || ($one !== null && $other !== null && preg_match('/^(true|false)$/i', $one) === 1 && strcasecmp($one, $other) === 0);
    }

    /** From the form to the file, or a refusal. */
    public function turn(string $id, mixed $value): string
    {
        throw_if($this->now === null, new Refused($this->trouble === 'broken' ? 'config_broken' : 'never_started'));
        $now = $this->raw($id);
        throw_if($now === null || $this->now->value($id) === null, new Refused('unknown', 422, ['name' => mb_substr($id, 0, 60)]));
        throw_if(in_array($id, Facts::SHUT, true), new Refused('shut', 422, ['name' => $id]));
        $wrong = new Refused('value_of', 422, ['name' => $id]);
        switch (Facts::kind($id, $now)) {
            case 'switch':
                throw_unless(is_bool($value), $wrong);

                return $value ? 'true' : 'false';
            case 'choice':
                throw_unless(is_string($value) && ($value === $now || (preg_match('/^\d$/D', $value) === 1 && (int) $value <= Facts::CHOICES[$id])), $wrong);

                return $value;
            case 'whole':
                throw_unless(is_int($value), $wrong);
                [$min, $max] = Facts::NUMBERS[$id];
                throw_if($value < $min || $value > $max, new Refused('range', 422, ['name' => $id, 'min' => $min, 'max' => $max]));
                throw_if($id === 'WorldGenSize' && $value % 1024 !== 0, $wrong);

                return (string) $value;
            default:
                // What XML cannot hold, and signs nobody sees.
                throw_unless(is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= 1000 && preg_match('/[\p{Cc}\x{202a}-\x{202e}\x{2066}-\x{2069}\x{fffe}\x{ffff}]/u', $value) === 0, $wrong);
                in_array($id, ['GameName', 'GameWorld'], true) && throw_unless(Worlds::named($value), $wrong);

                return $value;
        }
    }

    /**
     * What has to be written; everything is checked, nothing is changed yet.
     *
     * @param  array<string, string>  $raws
     * @return array{text: string, variables: array<string, string>}
     */
    public function plan(array $raws, ?User $user): array
    {
        throw_if($this->now === null, new Refused($this->trouble === 'broken' ? 'config_broken' : 'never_started'));
        $variables = [];
        foreach ($raws as $id => $raw) {
            if ($this->place->bound->has((string) $id)) {
                // The start command goes through a shell.
                throw_if(preg_match('/[\s"\'`$\\\\;&|<>()#*?!~{}]/', $raw) === 1, new Refused('signs', 422, ['name' => $id]));
                $variables[$id] = $this->place->bound->fit((string) $id, $raw, $user);
            }
        }

        return ['text' => $this->now->with($raws)->text, 'variables' => $variables];
    }

    /** The same as work for a job, with what stood there when it was asked for. @param array<string, string> $raws @return array<string, mixed> */
    public function task(array $raws): array
    {
        $was = [];
        foreach (array_keys($raws) as $id) {
            $was[$id] = $this->raw((string) $id);
        }

        // There may be passwords among them, and jobs lie in the database of the panel.
        return ['type' => 'settings', 'sealed' => Crypt::encryptString(json_encode([$raws, $was], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE))];
    }

    /** @param array<string, string> $raws */
    public function write(array $raws, ?User $user): void
    {
        $plan = $this->plan($raws, $user);
        $plan['text'] === $this->now->text || Keep::put($this->place->files, $this->place->config(), $plan['text'], self::COPIES);
        foreach ($plan['variables'] as $id => $value) {
            $this->place->bound->put((string) $id, $value);
        }
    }

    /**
     * What would change if an earlier state came back. Passwords and what the panel decides stay as they are.
     *
     * @return array<string, string>
     */
    public function back(string $id): array
    {
        $old = Config::read(Keep::text($this->place->files, self::COPIES, $id)) ?? throw new Refused('gone', 404);
        $changes = [];
        foreach ($old->values as $name => $raw) {
            $name = (string) $name;
            if (! Facts::secret($name) && ! in_array($name, Facts::SHUT, true) && ! $this->place->bound->has($name) && ! self::same($raw, $this->raw($name))) {
                $changes[$name] = $raw;
            }
        }

        return $changes;
    }

    /** The whole file of before, for one that cannot be read any more. */
    public function mend(string $id): void
    {
        $text = Keep::text($this->place->files, self::COPIES, $id);
        throw_if(Config::read($text) === null, new Refused('gone', 404));
        if ($this->now !== null) {
            // Somebody mended it meanwhile, or this ran before and was cut off after writing.
            throw_unless($this->now->text === $text, new Refused('changed'));

            return;
        }
        Keep::put($this->place->files, $this->place->config(), $text, self::COPIES);
    }

    /** @param array<string, string> $raws @return array<string, mixed> */
    public function display(array $raws): array
    {
        $all = [];
        foreach ($raws as $id => $raw) {
            $all[$id] = self::shown(Facts::kind((string) $id, $raw), $raw);
        }

        return $all;
    }
}
