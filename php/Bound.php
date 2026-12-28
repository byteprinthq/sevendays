<?php

declare(strict_types=1);

namespace SevenDays;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\User;

/**
 * Where a setting really lives. The usual egg gives some values to the program on its command line; then a change in the file alone does nothing.
 * This finds the variable of the egg behind a setting and changes that.
 */
final readonly class Bound
{
    /**
     * @param  array<string, string>  $values  name of a variable => value
     * @param  array<string, EggVariable>  $variables
     */
    private function __construct(private Server $server, private string $startup, private array $values, private array $variables) {}

    public static function of(Server $server): self
    {
        $values = ['SERVER_PORT' => (string) $server->allocation?->port, 'SERVER_IP' => (string) $server->allocation?->ip];
        $variables = [];
        foreach ($server->resolvedVariables() as $variable) {
            $values[$variable->env_variable] = (string) ($variable->server_value ?? $variable->default_value);
            $variables[$variable->env_variable] = $variable;
        }

        return new self($server, (string) $server->startup, $values, $variables);
    }

    /** What stands behind an option of the program, with the {{NAMES}} still in it. Null: the option is not given. */
    public static function option(string $startup, string $name): ?string
    {
        return preg_match('/(?:^|\s)-'.preg_quote($name, '/').'(?:=(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']*)))?(?=\s|$)/i', $startup, $part, PREG_UNMATCHED_AS_NULL) === 1
            ? $part[1] ?? $part[2] ?? $part[3] ?? '' : null;
    }

    /** The program takes every setting of the file as an option of the same name, and that one is stronger than the file. */
    private function template(string $setting): ?string
    {
        return self::option($this->startup, $setting);
    }

    public function has(string $setting): bool
    {
        return $this->template($setting) !== null;
    }

    public function value(string $setting): ?string
    {
        $template = $this->template($setting);

        return $template === null ? null : (string) preg_replace_callback('/\{\{\s*(\w+)\s*\}\}|\$\{?(\w+)\}?/', fn (array $part): string => $this->values[$part[1] ?: $part[2]] ?? '', $template);
    }

    /** The one variable that decides this value; null when the egg writes a fixed value or puts several together. */
    private function variable(string $setting): ?EggVariable
    {
        return preg_match('/^(?:\{\{\s*(?=\w+\s*\}\}$)|\$\{(?=\w+\}$)|\$(?=\w+$))(\w+)\s*\}{0,2}$/D', $this->template($setting) ?? '', $part) === 1 ? $this->variables[$part[1]] ?? null : null;
    }

    /** May this person change it? A value the owner of the panel keeps for themselves stays theirs. */
    public function open(string $setting, ?User $user): bool
    {
        if (! $this->has($setting)) {
            return true;
        }
        $variable = $this->variable($setting);

        return $variable !== null && $user !== null && $user->can('startup.update', $this->server) && ($user->root_admin || $variable->user_editable);
    }

    /** What the egg accepts for this value, tried before anything is changed. */
    public function fit(string $setting, string $plain, ?User $user): string
    {
        throw_unless($this->open($setting, $user), new Refused('fixed', 403, ['name' => $setting]));
        $variable = $this->variable($setting);
        $ways = match (true) {
            strcasecmp($plain, 'true') === 0 => ['true', '1', 'True'],
            strcasecmp($plain, 'false') === 0 => ['false', '0', 'False'],
            default => [$plain],
        };
        foreach ($ways as $way) {
            if (! Validator::make(['value' => $way], ['value' => $variable->rules])->fails()) {
                return $way;
            }
        }
        throw new Refused('variable', 422, ['name' => $variable->name]);
    }

    public function put(string $setting, string $value): void
    {
        $variable = $this->variable($setting);
        if (! Facts::secret($setting)) {
            app(UpdatesServerVariable::class)->update($this->server, $variable->id, $value);

            return;
        }
        // The panel writes the old and the new value into the activity log, which more people may read than may see a password.
        ServerVariable::query()->updateOrCreate(['server_id' => $this->server->id, 'variable_id' => $variable->id], ['variable_value' => $value]);
        Activity::event('server:startup.edit')->subject($this->server, $variable)->property(['variable' => $variable->env_variable, 'old' => '***', 'new' => '***'])->log();
    }
}
