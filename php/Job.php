<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Something that changes the server, step by step: warn the players, save, stop, do it, start again.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $user_id
 * @property string $kind
 * @property string $status
 * @property string $step
 * @property string|null $note
 * @property int $tick
 * @property array<string, mixed> $data
 * @property \Carbon\CarbonInterface $created_at
 * @property \Carbon\CarbonInterface $updated_at
 */
final class Job extends Model
{
    protected $attributes = ['tick' => 0];

    protected $table = 'sevendays_jobs';

    protected $guarded = [];

    protected $casts = ['data' => 'array'];

    protected static function booted(): void
    {
        // What is over needs no more than the list on the page shows.
        self::saving(function (self $job): void {
            if ($job->status !== 'running') {
                $job->data = array_diff_key($job->data, ['do' => 0, 's' => 0]);
            }
        });
    }

    public function server(): ?Server
    {
        return Server::query()->find($this->server_id);
    }

    public function user(): ?User
    {
        return $this->user_id === null ? null : User::query()->find($this->user_id);
    }

    public static function running(Server $server): ?self
    {
        // A job that only waits to look at its written file once more stands in nobody's way.
        return self::query()->where('server_id', $server->id)->where('status', 'running')->where('data', 'not like', '%"check":%')->first();
    }

    /** What may still be called off: nothing is stopped or changed yet. */
    public function cancellable(): bool
    {
        return $this->status === 'running' && in_array($this->step, ['warn', 'save'], true) && ($this->data['off'] ?? true);
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        $minutes = $this->data['minutes'] ?? [];

        return ['id' => $this->id, 'kind' => $this->kind, 'status' => $this->status, 'step' => $this->step, 'note' => $this->note, 'cancellable' => $this->cancellable(),
            'at' => $this->created_at->toAtomString(), 'about' => (object) ($this->data['about'] ?? []), 'zero' => $this->status === 'running' && $this->step === 'warn' && $minutes !== [] ? ($this->data['from'] ?? time()) + max($minutes) * 60 : null];
    }
}
