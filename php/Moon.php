<?php

declare(strict_types=1);

namespace SevenDays;

/**
 * When the horde comes, worked out from the settings: every so many days, from 22:00 until the sun rises. With a setting that lets the day wander
 * nobody outside of the game knows the night, so then every night counts as one that may be it.
 */
final readonly class Moon
{
    private const int DUSK = 22;

    private const int DAY = 1440;

    private function __construct(public int $every, public int $range, public int $dawn, public ?int $length) {}

    /** Null: this version has no such setting in the file. */
    public static function of(Sheet $sheet): ?self
    {
        $every = $sheet->number('BloodMoonFrequency');
        $light = $sheet->number('DayLightLength') ?? 18;
        $length = $sheet->number('DayNightLength');

        return $every === null || $every < 0 ? null : self::make($every, max(0, $sheet->number('BloodMoonRange') ?? 0), $light, $length);
    }

    public static function make(int $every, int $range = 0, int $light = 18, ?int $length = 60): self
    {
        return new self($every, $range, max(0, min(self::DUSK - 1, self::DUSK - $light)), $length !== null && $length > 0 ? $length : null);
    }

    /** Minutes of the game since the first day began. */
    public static function minutes(int $day, int $hour, int $minute): int
    {
        return ($day - 1) * self::DAY + $hour * 60 + $minute;
    }

    /**
     * @return array{day: int, exact: bool, now: bool, days: int, minutes: int|null}|null the night at hand or the next one; minutes: of a real clock, until it begins. Null: never.
     */
    public function next(int $day, int $hour, int $minute): ?array
    {
        if ($this->every === 0) {
            return null;
        }
        $still = $day > 1 && ($day - 1) % $this->every === 0 && $hour < $this->dawn;
        $on = $still ? $day - 1 : (int) (ceil(max(1, $day) / $this->every) * $this->every);
        $now = $still || ($on === $day && $hour >= self::DUSK);
        $left = self::minutes($on, self::DUSK, 0) - self::minutes($day, $hour, $minute);

        return ['day' => $on, 'exact' => $this->range === 0, 'now' => $now && $this->range === 0, 'days' => max(0, $on - $day), 'minutes' => $now || $this->length === null ? null : intdiv(max(0, $left) * $this->length, self::DAY)];
    }

    /** Minutes of a real clock from then on until a restart does no harm; 0: it does none. An hour of the game before dusk already counts. */
    public function wait(int $at): int
    {
        if ($this->every === 0) {
            return 0;
        }
        [$day, $minute] = [intdiv($at, self::DAY) + 1, $at % self::DAY];
        $evening = $minute >= (self::DUSK - 1) * 60;
        $morning = $minute < $this->dawn * 60 + 15;
        $night = $this->range > 0 ? $evening || $morning : ($evening && $day % $this->every === 0) || ($morning && $day > 1 && ($day - 1) % $this->every === 0);
        if (! $night) {
            return 0;
        }
        $left = ($evening ? self::DAY - $minute : -$minute) + $this->dawn * 60 + 15;

        return max(1, (int) ceil($left * ($this->length ?? 60) / self::DAY));
    }

    /** Where the clock of the game will stand after so many minutes of a real one. */
    public function later(int $at, int $minutes): int
    {
        return $at + intdiv($minutes * self::DAY, $this->length ?? 60);
    }
}
