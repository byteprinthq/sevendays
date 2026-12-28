<?php

declare(strict_types=1);

namespace SevenDays;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * What happens on a server by itself: restarts at fixed times, and a word to the players on the day of the blood moon.
 *
 * @property int $server_id
 * @property int|null $user_id
 * @property array{on: bool, times: list<string>, days: list<int>, zone: string, minutes: list<int>, message: string, copy: bool, moon: bool}|null $restart
 * @property int|null $next_at
 * @property bool $moved whether next_at is later than planned because of a blood moon
 * @property bool $tell
 * @property int|null $teller_id who switched it on
 * @property int|null $told the last day of the game that was announced
 * @property string|null $note
 */
final class Plan extends Model
{
    protected $table = 'sevendays_plans';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $attributes = ['tell' => false, 'moved' => false];

    protected $casts = ['restart' => 'array', 'next_at' => 'integer', 'tell' => 'boolean', 'moved' => 'boolean', 'told' => 'integer'];

    public static function of(Server $server): self
    {
        return self::query()->find($server->id) ?? new self(['server_id' => $server->id]);
    }

    public function user(): ?User
    {
        return $this->user_id === null ? null : User::query()->find($this->user_id);
    }

    public function teller(): ?User
    {
        return $this->teller_id === null ? null : User::query()->find($this->teller_id);
    }

    /**
     * The next of these times after $after. Read in the zone of the person, so that it stays five in the morning when the clocks change.
     *
     * @param  list<string>  $times  "05:00"
     * @param  list<int>  $days  1 Monday to 7 Sunday
     */
    public static function next(array $times, array $days, string $zone, int $after): ?int
    {
        $home = new DateTimeZone($zone);
        $day = (new DateTimeImmutable("@$after"))->setTimezone($home)->setTime(0, 0);
        sort($times);
        for ($more = 0; $more <= 8; $more++) {
            $one = $day->modify("+$more day");
            if (! in_array((int) $one->format('N'), $days, true)) {
                continue;
            }
            foreach ($times as $time) {
                [$hour, $minute] = array_map(intval(...), explode(':', $time));
                $at = $one->setTime($hour, $minute)->getTimestamp();
                if ($at > $after) {
                    return $at;
                }
            }
        }

        return null;
    }

    /** The next time after this one, also when nothing happened. */
    public function ahead(?int $after = null): void
    {
        $want = $this->restart;
        if ($this->next_at !== null && ($after !== null || $this->next_at <= time())) {
            $this->next_at = ($want['on'] ?? false) ? self::next($want['times'], $want['days'], $want['zone'], max($after ?? 0, time())) : null;
            $this->moved = false;
            $this->save();
        }
    }
}
