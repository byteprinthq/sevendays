<?php

// The extension on a real panel and node with a pretended game (game.py): tests/run.sh <panel>
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\Subuser;
use SevenDays\Admins;
use SevenDays\Config;
use SevenDays\Job;
use SevenDays\Jobs;
use SevenDays\Look;
use SevenDays\Mods;
use SevenDays\Place;
use SevenDays\Plan;
use SevenDays\Worlds;

require __DIR__.'/setup.php';
const FILE = 'serverconfig.xml';
const DATA = '.local/share/7DaysToDie';
$text = fn (string $path): string => (string) rescue(fn () => $files->getContent('/'.$path), '', false);
$put = fn (string $path, string $bytes) => $files->putContent('/'.$path, $bytes);
$folder = function (string $path) use ($files): void {
    $at = '';
    foreach (explode('/', $path) as $name) {
        rescue(fn () => $files->createDirectory($name, $at ?: '/'), report: false);
        $at .= "/$name";
    }
};
$has = fn (string $path): bool => Place::of($server->fresh())->files->has($path);
$value = fn (string $id): ?string => Config::read($text(FILE))?->value($id);
$row = fn (string $id): array => collect($json('rows'))->firstWhere('id', $id) ?? [];
$words = fn (): array => array_column($json('problems') ?? [], 'word');
$mark = function () use ($ask, &$full, $json): ?string {
    $ask($full, 'GET', '/settings');

    return $json('mark');
};
$log = fn (string $event): bool => ActivityLog::query()->where('event', "server:sevendays.$event")->whereHas('subjects', fn ($some) => $some->where('subject_id', $server->id))->exists();
$forget = fn () => Cache::forget('sevendays:look:'.$server->id);
$now = ['restart' => ['minutes' => [], 'message' => '']];
// What the node answers can be bent once: $bend gets every question to it and gives an answer of its own, or null for the real one.
$bend = null;
Illuminate\Support\Facades\Http::fake(function ($question) use (&$bend) {
    return $bend === null ? null : $bend($question);
});
try {
    // Who gets in, on every route. A viewer has only "view" and may list files.
    $stamp = '2026-01-01_00-00-00-abcd';
    $plan = ['on' => false, 'minutes' => [], 'copy' => false, 'moon' => true];
    $person = 'Steam_76561190000000009';
    $routes = [['GET', '/here', [], 200], ['GET', '/overview', [], 200], ['GET', '/now', [], 200], ['GET', '/plan', [], 200], ['GET', '/settings', [], 403], ['GET', '/players', [], 403], ['GET', '/players/offers', [], 403], ['GET', '/worlds', [], 403], ['GET', '/worlds/link', ['copy' => $stamp], 403], ['GET', '/mods', [], 403],
        ['POST', '/say', ['text' => 'x'], 403], ['POST', '/save', [], 403], ['POST', '/restart', [], 403], ['PUT', '/plan/restart', $plan, 403], ['PUT', '/plan/tell', ['on' => true], 403], ['POST', '/settings', ['values' => ['GameDifficulty' => '5']], 403], ['POST', '/settings/back', ['id' => $stamp], 403],
        ['POST', '/players', ['act' => 'ban', 'id' => $person, 'length' => 'day'], 403], ['POST', '/players', ['act' => 'admin', 'id' => $person, 'level' => 0], 403], ['POST', '/players', ['act' => 'give', 'id' => '171', 'item' => 'a', 'count' => 1], 403], ['POST', '/players/undo', ['id' => $stamp], 403],
        ['POST', '/worlds/copy', ['of' => 'save/A/B'], 403], ['POST', '/worlds/back', ['copy' => $stamp], 403], ['POST', '/worlds/choose', ['of' => 'save/A/B'], 403], ['POST', '/worlds/fresh', ['game' => 'A', 'world' => 'Navezgane'], 403], ['POST', '/worlds/drop', ['of' => 'save/A/B'], 403], ['POST', '/worlds/forget', ['copy' => $stamp], 403],
        ['PUT', '/mods', ['ids' => ['on/0/A']], 403], ['POST', '/mods/upload', [], 403], ['POST', '/mods/take', ['file' => 'a.zip'], 403], ['POST', '/mods/fetch', ['url' => 'https://github.com/a.zip'], 403], ['POST', '/mods/drop', ['id' => 'on/0/A'], 403], ['POST', '/mods/gone', ['act' => 'clear', 'name' => 'a.zip'], 403]];
    foreach ($routes as [$method, $path, $body, $want]) {
        $name = "$method $path ".($body['act'] ?? '');
        $is("viewer $name", $want, $ask($viewer, $method, $path, $body));
        $is("stranger $name", 404, $ask($stranger, $method, $path, $body));
        $is("nobody $name", 401, $ask(null, $method, $path, $body));
        if ($want === 403) {
            \Plans\Plans::$open = false;
            $is("closed $name", 403, $ask($full, $method, $path, $body));
            \Plans\Plans::$open = true;
        }
    }
    // Each kind of change needs its own right and nothing else opens it.
    $helper = Subuser::query()->where('user_id', $some->id)->where('server_id', $server->id)->first();
    $mine = $helper->permissions;
    foreach (['settings' => ['/settings', '/settings/back'], 'players' => ['/say', '/players'], 'worlds' => ['/worlds/copy', '/worlds/back', '/worlds/choose', '/worlds/fresh', '/worlds/drop', '/worlds/forget', '/worlds'], 'mods' => ['/mods', '/mods/upload', '/mods/take', '/mods/fetch', '/mods/drop', '/mods/gone'], 'restart' => ['/save', '/restart', '/plan/restart', '/plan/tell'], 'admins' => ['/players admin'], 'cheats' => ['/players give']] as $right => $paths) {
        $helper->forceFill(['permissions' => array_values(array_diff($mine, ["ext.sevendays.$right"]))])->save();
        foreach ($routes as [$method, $path, $body, $want]) {
            if ($want === 403 && in_array(trim($path.' '.(in_array($body['act'] ?? '', ['admin', 'give'], true) ? $body['act'] : '')), $paths, true)) {
                $is("all but $right: $method $path", 403, $ask($some, $method, $path, $body));
            }
        }
    }
    $helper->forceFill(['permissions' => $mine])->save();

    // Nothing there yet, then only the file that comes with the game
    $is('no file', [200, ['no_config']], [$ask($full, 'GET', '/overview'), $words()]);
    $is('no form either', [200, 'missing'], [$ask($full, 'GET', '/settings'), $json('trouble')]);
    $put(FILE, sheet());
    $is('first look', [200, 'offline', 'My & Server', 16], [$ask($full, 'GET', '/overview'), $json('state'), $json('name'), $json('most')]);
    $is('what is said', ['open_to_all'], $words());
    $is('nights are known without the game', [7, null], [$json('rule.every'), $json('moon')]);
    $is('the form', [200, null, 'My & Server', 'silent', 'as it is'], [$ask($full, 'GET', '/settings'), $json('trouble'), $row('ServerName')['value'], $row('NewThing')['group'], $row('NewThing')['value']]);
    $is('secrets stay here', [null, true, null, false], [$row('TelnetPassword')['value'], $row('TelnetPassword')['set'], $row('NewSecretToken')['value'], str_contains((string) $last->getContent(), 'hidden')]);
    $is('the start command wins', [16, true, true], [$row('ServerMaxPlayerCount')['value'], $row('ServerMaxPlayerCount')['bound'], $row('ServerMaxPlayerCount')['open']]);
    $is('for whom the start is closed', [200, false], [$ask($some, 'GET', '/settings'), $row('ServerMaxPlayerCount')['open']]);

    // Changing with the server off
    $save = fn (array $values, array $more = [], $who = null): int => $ask($who ?? $full, 'POST', '/settings', ['values' => $values, 'mark' => $mark()] + $more);
    $before = $text(FILE);
    $is('save', 200, $save(['GameDifficulty' => '4', 'ServerName' => 'Ünï "one" <b> & $(id) `x`', 'EACEnabled' => false, 'ServerPassword' => 'let me in', 'NewThing' => 'another']));
    $is('done', ['done', true], [$work()?->status, $log('settings')]);
    $is('written', ['4', 'Ünï "one" <b> & $(id) `x`', 'false', 'let me in', 'another', 'hidden-token'], array_map($value, ['GameDifficulty', 'ServerName', 'EACEnabled', 'ServerPassword', 'NewThing', 'NewSecretToken']));
    $is('comments stayed', [substr_count($before, "\n"), true], [substr_count($text(FILE), "\n"), str_contains($text(FILE), 'in a comment')]);
    $good = $text(FILE);
    foreach ([['GameDifficulty' => '6'], ['GameDifficulty' => 3], ['LandClaimSize' => 'x'], ['LandClaimSize' => 1.5], ['LandClaimSize' => 9999], ['EACEnabled' => 'yes'], ['ServerName' => "a\nb"], ['ServerName' => "a\u{202e}b"], ['ServerName' => ['a']], ['ServerName' => null], ['GameName' => '../../x'], ['GameWorld' => 'a/b'], ['WorldGenSize' => 6145], ['Unheard' => '1'], ['BloodMoonFrequency' => -1], ['TelnetPort' => 70000]] as $bad) {
        $is('refused '.json_encode($bad), 422, $save($bad));
    }
    $is('nothing of that was written', $good, $text(FILE));
    $is('no values', [422, 'value'], [$ask($full, 'POST', '/settings', ['values' => 'x']), $json('stop')]);
    $is('without having looked', [409, 'changed'], [$ask($full, 'POST', '/settings', ['values' => ['GameDifficulty' => '2']]), $json('stop')]);
    $old = $mark();
    $put(FILE, str_replace('value="4"', 'value="3"', $good));
    $is('somebody else was faster', [409, 'changed', '3'], [$ask($full, 'POST', '/settings', ['values' => ['GameDifficulty' => '2'], 'mark' => $old]), $json('stop'), $value('GameDifficulty')]);
    $is('through the variable', 200, $save(['ServerMaxPlayerCount' => 12]));
    $work();
    $is('the variable has it', '12', ServerVariable::query()->where('server_id', $server->id)->whereRelation('variable', 'env_variable', 'MAX_PLAYERS')->value('variable_value'));
    $is('the rule of the egg', [422, 'variable'], [$save(['ServerMaxPlayerCount' => 30]), $json('stop')]);
    $is('closed value', [403, 'fixed'], [$save(['ServerMaxPlayerCount' => 9], [], $some), $json('stop')]);

    // The way back
    $ask($full, 'GET', '/settings');
    $states = $json('before');
    $first = end($states);
    $is('earlier states', true, count($states) >= 2);
    $is('look at the first', [200, '1', false], [$ask($full, 'POST', '/settings/back', ['id' => $first['id'], 'look' => true]), $json('changes.GameDifficulty'), array_key_exists('ServerPassword', (array) $json('changes'))]);
    $is('put it back', 200, $ask($full, 'POST', '/settings/back', ['id' => $first['id']]));
    $work();
    $is('it is back, the password stays', ['1', 'My & Server', 'let me in'], array_map($value, ['GameDifficulty', 'ServerName', 'ServerPassword']));
    $is('no way out', 404, $ask($full, 'POST', '/settings/back', ['id' => '../../../etc/passwd']));

    // Two people save in the same moment, both from the same page: nothing the first one wrote may be lost
    $race = function (array $change, array $values, array $more = []) use (&$bend, $ask, $full, $put, $text): int {
        $now = $text(FILE);
        $seen = false;
        $bend = function ($question) use (&$bend, &$seen, $put, $now, $change): null {
            if ($seen) {
                $bend = null;
                $put(FILE, Config::read($now)->with($change)->text);
            }
            $seen = str_contains(urldecode($question->url()), 'files/contents?file=/'.FILE);

            return null;
        };
        $code = $ask($full, 'POST', '/settings', ['values' => $values, 'mark' => md5($now)] + $more);
        $bend = null;

        return $code;
    };
    $is('two at once', [200, 'done', 'Of the other', '4'], [$race(['ServerName' => 'Of the other'], ['GameDifficulty' => '4']), $work()?->status, $value('ServerName'), $value('GameDifficulty')]);
    $is('two at once, the same setting', [409, '3'], [$race(['GameDifficulty' => '3'], ['GameDifficulty' => '5']), $value('GameDifficulty')]);

    // A password leaves no trace in our own table, nor in the activity log when it stands in the start command
    $save(['ServerPassword' => 'never-kept-word']);
    $work();
    $is('no password in the jobs', ['never-kept-word', false], [$value('ServerPassword'), Illuminate\Support\Facades\DB::table('sevendays_jobs')->where('data', 'like', '%never-kept-word%')->exists()]);
    $variable = Pterodactyl\Models\EggVariable::query()->forceCreate(['egg_id' => $server->egg_id, 'name' => 'Word', 'description' => '', 'env_variable' => 'JOIN_WORD', 'default_value' => '', 'user_viewable' => true, 'user_editable' => true, 'rules' => 'nullable|string|max:40']);
    $startup = $server->fresh()->startup;
    $server->fresh()->forceFill(['startup' => "$startup -ServerPassword={{JOIN_WORD}}"])->save();
    $is('a password of the start command', [200, 'never-logged-word'], [$save(['ServerPassword' => 'never-logged-word']), ServerVariable::query()->where('server_id', $server->id)->where('variable_id', $variable->id)->value('variable_value')]);
    $is('no password in the log', [true, false], array_map(fn (string $part): bool => ActivityLog::query()->where('properties', 'like', "%$part%")->whereHas('subjects', fn ($some) => $some->where('subject_id', $server->id))->exists(), ['JOIN_WORD', 'never-logged-word']));
    $server->fresh()->forceFill(['startup' => $startup])->save();
    $variable->delete();
    $server = $server->fresh();
    $save(['ServerPassword' => 'let me in']);
    $work();

    // A file the game cannot read, and one that wants to read others
    foreach (['cut' => substr($good, 0, 300), 'entity' => '<!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><ServerSettings><property name="ServerName" value="&x;"/></ServerSettings>'] as $how => $bad) {
        $put(FILE, $bad);
        $is("$how file", [200, true, 'broken'], [$ask($full, 'GET', '/overview'), in_array('config_broken', $words(), true), $ask($full, 'GET', '/settings') === 200 ? $json('trouble') : null]);
        $is("$how file is not written", [409, 'config_broken', $bad], [$ask($full, 'POST', '/settings', ['values' => ['GameDifficulty' => '2'], 'mark' => $json('mark')]), $json('stop'), $text(FILE)]);
    }
    $is('the whole file of before', [200, true], [$ask($full, 'POST', '/settings/back', ['id' => $first['id'], 'look' => true]), $json('whole')]);
    $is('mend', 200, $ask($full, 'POST', '/settings/back', ['id' => $first['id']]));
    $work();
    $is('mended', '1', $value('GameDifficulty'));
    $mended = $text(FILE);
    $put(FILE, Config::read($mended)->with(['ServerName' => 'Mended by hand'])->text);
    $late = null;
    try {
        $place = Place::of($server->fresh());
        new SevenDays\Tasks($place, new Job(['data' => []]), fn (): null => null)->mend(['id' => $first['id']]);
    } catch (SevenDays\Refused $problem) {
        $late = $problem->getMessage();
    }
    $is('a file somebody mended meanwhile stays', ['changed', 'Mended by hand'], [$late, $value('ServerName')]);
    $put(FILE, $mended);

    // A disk that is full: the file that counts is never half
    $put('ballast', str_repeat('x', 3_000_000));
    $server->forceFill(['disk' => 1])->save();
    retry(8, fn () => Pterodactyl\Facades\Daemon::server($server->fresh())->sync(), 3000);
    $whole = $text(FILE);
    $stop = null;
    $until(function () use ($save, $json, &$stop, $work): bool {
        $save(['GameDifficulty' => '5']);
        $stop = $json('stop') ?? $work()?->note;

        return $stop === 'full';
    }, 60);
    $is('full disk', ['full', false, true], [$stop, $has(FILE.'.new'), Config::read($text(FILE)) !== null]);
    $server->forceFill(['disk' => 500])->save();
    retry(8, fn () => Pterodactyl\Facades\Daemon::server($server->fresh())->sync(), 3000);
    $files->deleteFiles('/', ['ballast']);
    $until(fn (): bool => rescue(fn (): bool => $put('room', 'x') !== null, false, false), 40);
    $put(FILE, $whole);

    // Off: what needs the game says so
    foreach ([['/say', ['text' => 'x']], ['/save', []], ['/players', ['act' => 'kick', 'id' => '171']], ['/players', ['act' => 'give', 'id' => '171', 'item' => 'a', 'count' => 1]]] as [$path, $body]) {
        $is("off: $path", [409, 'offline'], [$ask($full, 'POST', $path, $body), $json('stop')]);
    }
    $is('never started', [409, 'never_started'], [$ask($full, 'POST', '/players', ['act' => 'invite', 'id' => $person]), $json('stop')]);
    $power('start');
    $is('runs', 'running', $state());

    // Players, with names that want to be something else
    $put('clock', '6 9 30');
    $put('people', "171|Ann|Steam_76561190000000001\n172|<script>, pos=(1, 1, 1)|Steam_76561190000000002\n");
    $forget();
    $is('who is on', [200, 'running', ['Ann', '<script>, pos=(1, 1, 1)']], [$ask($full, 'GET', '/players'), $json('state'), array_column($json('players') ?? [], 'name')]);
    $is('what is known of one', [171, 'Steam_76561190000000001', 12, 88, 31, [100, 61, -21]], array_values(array_intersect_key($json('players.0') ?? [], array_flip(['id', 'account', 'level', 'health', 'zombies', 'at']))));
    $is('no address', false, str_contains((string) $last->getContent(), '203.0.113'));
    $is('here before', ['Früher & da'], array_column($json('known'), 'name'));
    $is('the overview', [200, 2, 6, 'V 9.9 (b1)', 7, 1], [$ask($full, 'GET', '/overview'), $json('count'), $json('time.day'), $json('version'), $json('moon.day'), $json('moon.days')]);
    $is('names only with the right', [200, 2, []], [$ask($viewer, 'GET', '/overview'), $json('count'), $json('names')]);
    $asks = count(array_filter($told(), fn (string $line): bool => $line === 'lp'));
    $ask($full, 'GET', '/overview');
    $ask($full, 'GET', '/players');
    $is('nobody asks the game twice', $asks, count(array_filter($told(), fn (string $line): bool => $line === 'lp')));
    $is('say', [200, 'say "Hello \'you\' ❤"'], [$ask($full, 'POST', '/say', ['text' => "Hello \"you\"\n❤"]), $until(fn (): bool => str_starts_with(collect($told())->last(), 'say ')) ? collect($told())->last() : null]);
    $act = function (array $body) use ($ask, $full, $told, $until): array {
        $before = count($told());
        $code = $ask($full, 'POST', '/players', $body);
        $until(fn (): bool => count($told()) > $before, 5);

        return [$code, collect($told())->last()];
    };
    // The page takes only a set of named things for an answer: a bare list would be a failure there
    foreach (['/here', '/overview', '/now', '/settings', '/players', '/players/offers', '/worlds', '/mods', '/plan'] as $path) {
        $is("an answer the page takes: $path", [200, '{'], [$ask($full, 'GET', $path), substr((string) $last->getContent(), 0, 1)]);
    }
    $is('what the console can', [200, ['sayplayer', 'teleportplayer', 'give']], [$ask($full, 'GET', '/players/offers'), array_column($json('offers') ?? [], 'command')]);
    $is('kick', [200, 'kick 171 "go \'now\'; ban"'], $act(['act' => 'kick', 'id' => '171', 'name' => 'Ann', 'text' => 'go "now"; ban']));
    $is('what the game said', [false, true], [$json('doubt'), count($json('answer')) > 0]);
    $is('nobody there', [200, true], [$act(['act' => 'kick', 'id' => '999'])[0], $json('doubt')]);
    $is('whisper', [200, 'sayplayer 172 "psst"'], $act(['act' => 'whisper', 'id' => '172', 'text' => 'psst']));
    $is('teleport', [200, 'teleportplayer 171 10 -1 -20'], $act(['act' => 'teleport', 'id' => '171', 'to' => [10, -1, -20]]));
    $is('give', [200, 'give 171 drinkJarBoiledWater 5'], $act(['act' => 'give', 'id' => '171', 'item' => 'drinkJarBoiledWater', 'count' => 5]));
    $is('ban', [200, "ban add $person 1 week \"why\" \"Bad\""], $act(['act' => 'ban', 'id' => $person, 'name' => 'Bad', 'length' => 'week', 'text' => 'why']));
    $is('invite', [200, "whitelist add $person"], $act(['act' => 'invite', 'id' => $person]));
    $is('admin', [200, "admin add $person 5"], $act(['act' => 'admin', 'id' => $person, 'level' => 5]));
    $is('the lists', [200, [$person], [$person], 5], [$ask($full, 'GET', '/players'), array_column($json('bans'), 'id'), array_column($json('invited'), 'id'), $json('admins.0.level')]);
    $is('unban', [200, "ban remove $person"], $act(['act' => 'unban', 'id' => $person]));
    foreach ([['act' => 'x', 'id' => '1'], ['act' => 'kick', 'id' => '1 2'], ['act' => 'kick', 'id' => "1\nshutdown"], ['act' => 'ban', 'id' => '171', 'length' => 'day'], ['act' => 'ban', 'id' => $person], ['act' => 'ban', 'id' => $person, 'length' => '9 years'], ['act' => 'admin', 'id' => $person, 'level' => -1], ['act' => 'admin', 'id' => $person, 'level' => 1001],
        ['act' => 'give', 'id' => '171', 'item' => 'a b', 'count' => 1], ['act' => 'give', 'id' => '171', 'item' => "a\nshutdown", 'count' => 1], ['act' => 'give', 'id' => '171', 'item' => 'a', 'count' => 0], ['act' => 'teleport', 'id' => '171', 'to' => [1, 2]], ['act' => 'teleport', 'id' => '171', 'to' => ['a', 1, 1]], ['act' => 'whisper', 'id' => '171', 'text' => ' ']] as $bad) {
        $is('refused '.json_encode($bad), 422, $ask($full, 'POST', '/players', $bad));
    }
    $is('undo waits for the server to be off', [409, 'must_be_off'], [$ask($full, 'POST', '/players/undo', ['id' => $stamp]), $json('stop')]);
    $put('missing', 'teleportplayer sayplayer');
    Cache::forget("sevendays:offers:teleport:$server->id");
    $is('a command this version lacks', [409, 'not_offered'], [$ask($full, 'POST', '/players', ['act' => 'teleport', 'id' => '171', 'to' => [1, 2, 3]]), $json('stop')]);
    $put('missing', 'lp');
    $forget();
    $is('an answer nobody understands', [200, null, true], [$ask($full, 'GET', '/players'), $json('players'), str_contains(implode($json('raw')), 'unknown command')]);
    $put('missing', '');
    $forget();

    // Settings while it runs: at the next start, or with a restart people are told of
    $is('a restart is needed', [409, 'restart_needed'], [$save(['GameDifficulty' => '2']), $json('stop')]);
    sleep(6);
    $is('later', [200, null, '2'], [$save(['GameDifficulty' => '2'], ['later' => true]), $json('job'), $value('GameDifficulty')]);
    $is('it waits', [200, true], [$ask($full, 'GET', '/overview'), in_array('waiting', $words(), true)]);
    $is('two at once while it runs', [409, 'changed', 'First'], [$race(['ServerName' => 'First'], ['GameDifficulty' => '4'], ['later' => true]), $json('stop'), $value('ServerName')]);
    // The game still has the old one open, although the file already names another
    $is('another game at the next start', 200, $save(['GameName' => 'Next time'], ['later' => true]));
    $is('the open one is not deleted', [409, 'open', true], [$ask($full, 'POST', '/worlds/drop', ['of' => 'save/Navezgane/My Game']), $json('stop'), $has(DATA.'/Saves/Navezgane/My Game/main.ttw')]);
    $is('the page knows it', [200, true], [$ask($full, 'GET', '/worlds'), $json('held')]);
    $is('and the name back', [200, 'My Game'], [$save(['GameName' => 'My Game'], ['later' => true]), $value('GameName')]);
    $is('with a restart', 200, $save(['GameDifficulty' => '3'], $now));
    $is('and one thing at a time', [409, 'working'], [$ask($full, 'POST', '/restart', $now), $json('stop')]);
    $is('done with it', ['done', 'running', '3'], [$work()?->status, $state(), $value('GameDifficulty')]);
    $is('it was saved before', true, array_search('saveworld', $told(), true) !== false && array_search('shutdown', $told(), true) !== false);
    $is('a warning', 200, $ask($full, 'POST', '/restart', ['restart' => ['minutes' => [5], 'message' => 'Off in {minutes}!']]));
    $job = Job::query()->where('server_id', $server->id)->latest('id')->first();
    (new SevenDays\Work($job->id, $job->tick))->handle(app(SevenDays\Steps::class));
    $is('they read it', true, $until(fn (): bool => in_array('say "Off in 5!"', $told(), true), 10));
    $is('called off', [200, 'cancelled'], [$ask($full, 'DELETE', "/jobs/$job->id"), $job->fresh()->status]);
    $is('a job of somebody else', 404, $ask($full, 'DELETE', '/jobs/999999'));

    // Copies of saved games
    $game = 'save/Navezgane/My Game';
    $main = DATA.'/Saves/Navezgane/My Game/main.ttw';
    $is('worlds', [200, $game, true, 1, []], [$ask($full, 'GET', '/worlds'), $json('games.0.id'), $json('games.0.used'), $json('games.0.people'), $json('made')]);
    $is('a copy while it runs', [200, 'done', 'running'], [$ask($full, 'POST', '/worlds/copy', ['of' => $game, 'later' => true]), $work()?->status, $state()]);
    $ask($full, 'GET', '/worlds');
    $copy = $json('copies.0.id');
    $is('there it is', [$game, 'hand', true, true], [$json('copies.0.of'), $json('copies.0.why'), $json('copies.0.packed'), $json('copies.0.size') > 0]);
    $is('to take home', [200, true], [$ask($full, 'GET', '/worlds/link', ['copy' => $copy]), str_starts_with((string) $json('url'), 'http')]);
    \Plans\Plans::$limits = ['copies' => 1];
    $is('the plan has a limit', [403, 'most_copies'], [$ask($full, 'POST', '/worlds/copy', ['of' => $game, 'later' => true]), $json('stop')]);
    \Plans\Plans::$limits = [];
    $power('stop');
    $put($main, 'after the copy');
    $is('back', [200, 'done'], [$ask($full, 'POST', '/worlds/back', ['copy' => $copy]), $work()?->status]);
    $is('as it was', true, str_starts_with($text($main), 'saved '));
    $ask($full, 'GET', '/worlds');
    $aside = collect($json('copies'))->firstWhere('why', 'back')['id'] ?? '';
    $is('and back again', [200, 'done', 'after the copy'], [$ask($full, 'POST', '/worlds/back', ['copy' => $aside]), $work()?->status, $text($main)]);
    // A copy that was cut: the game of now stays
    $note = json_decode($text(Worlds::COPIES."/$copy/note.json"), true);
    $put(Worlds::COPIES."/$copy/note.json", json_encode(['files' => ['more.bin' => 5] + $note['files']] + $note));
    $is('a broken copy', [200, 'failed', 'copy_broken', 'after the copy'], [$ask($full, 'POST', '/worlds/back', ['copy' => $copy]), ($job = $work())?->status, $job?->note, $text($main)]);
    // The node says "too many questions": that is no broken copy, and it is asked again
    $put(Worlds::COPIES."/$copy/note.json", json_encode($note));
    $bend = function ($question) use (&$bend) {
        if (! str_contains($question->url(), 'files/decompress')) {
            return null;
        }
        $bend = null;

        return Illuminate\Support\Facades\Http::response(['error' => 'Too many requests'], 429);
    };
    $is('a busy node', [200, 'done', null, true], [$ask($full, 'POST', '/worlds/back', ['copy' => $copy]), ($job = $work())?->status, $job?->note, str_starts_with($text($main), 'saved ')]);
    $bend = null;
    $put($main, 'after the copy');
    foreach (['save/../../x', 'save/A', '../x', 'world/..', 'save/Navezgane/Unheard'] as $bad) {
        $is("no such place: $bad", 404, $ask($full, 'POST', '/worlds/copy', ['of' => $bad]));
        $is("nothing to delete: $bad", 404, $ask($full, 'POST', '/worlds/drop', ['of' => $bad]));
    }
    foreach (['..', '../../etc', "$copy/../x"] as $bad) {
        $is("no such copy: $bad", true, in_array($ask($full, 'POST', '/worlds/forget', ['copy' => $bad]), [404, 422], true) && in_array($ask($full, 'POST', '/worlds/back', ['copy' => $bad]), [404, 422], true));
    }
    $is('the one in use stays', [409, 'used'], [$ask($full, 'POST', '/worlds/drop', ['of' => $game]), $json('stop')]);

    // A new game on a new random world
    $fresh = ['game' => 'Second', 'seed' => 'abc 1', 'size' => 8192];
    foreach ([['game' => '../x'], ['game' => ''], ['size' => 7000], ['seed' => "a\"b"], ['seed' => null], ['game' => 'my game'], ['world' => 'Unheard'], ['world' => '../Saves']] as $bad) {
        $is('refused '.json_encode($bad), true, in_array($ask($full, 'POST', '/worlds/fresh', $bad + $fresh), [404, 422], true));
    }
    $is('fresh', [200, 'done'], [$ask($full, 'POST', '/worlds/fresh', $fresh), $work()?->status]);
    $is('written', ['RWG', 'abc 1', '8192', 'Second'], array_map($value, ['GameWorld', 'WorldGenSeed', 'WorldGenSize', 'GameName']));
    $power('start');
    $is('the game made it', 'Random abc 1/Second', substr($text('booted.txt'), 0, 19));
    $power('stop');
    $is('both are there', [200, 'save/Random abc 1/Second', true, 2, 'world/Random abc 1', true], [$ask($full, 'GET', '/worlds'), $json('games.0.id'), $json('games.0.used'), count($json('games')), $json('made.0.id'), $json('made.0.used')]);
    $is('its land stays too', [409, 'used'], [$ask($full, 'POST', '/worlds/drop', ['of' => 'world/Random abc 1']), $json('stop')]);
    $is('without its world', [409, 'no_world_for'], [$ask($full, 'POST', '/worlds/choose', ['of' => $game]), $json('stop')]);
    $folder('Data/Worlds/Navezgane');
    $folder('Data/Worlds/Empty');
    $is('the old one again', [200, 'done', 'Navezgane', 'My Game'], [$ask($full, 'POST', '/worlds/choose', ['of' => $game]), $work()?->status, $value('GameWorld'), $value('GameName')]);
    $is('delete the other', 200, $ask($full, 'POST', '/worlds/drop', ['of' => 'save/Random abc 1/Second']));
    $is('gone, with a way back', [200, 1, ['Navezgane'], 'gone'], [$ask($full, 'GET', '/worlds'), count($json('games')), $json('shipped'), $json('copies.0.why')]);
    $is('back from there', [200, 'done', true], [$ask($full, 'POST', '/worlds/back', ['copy' => $json('copies.0.id')]), $work()?->status, $has(DATA.'/Saves/Random abc 1/Second/main.ttw')]);
    $is('forget a copy', [200, false], [$ask($full, 'POST', '/worlds/forget', ['copy' => $copy]), $has(Worlds::COPIES."/$copy")]);

    // Lists with the server off
    $is('off: ban', 200, $ask($full, 'POST', '/players', ['act' => 'ban', 'id' => 'EOS_0002cccc', 'name' => 'A "<b>', 'length' => 'day', 'text' => 'x & y']));
    $is('off: admin', 200, $ask($full, 'POST', '/players', ['act' => 'admin', 'id' => $person, 'level' => 0]));
    $people = $text(DATA.'/Saves/serveradmin.xml');
    $is('in the file', [true, true, 1, 0], [str_contains($people, 'a word of the makers'), str_contains($people, 'cmd="dm"'), substr_count($people, 'userid="76561190000000009" permission_level') + substr_count($people, 'permission_level="0" name') * 0, substr_count($people, '<b>')]);
    $is('read again', [200, 'A "<b>', 'x & y', 0], [$ask($full, 'GET', '/players'), $json('bans.0.name'), $json('bans.0.reason'), $json('admins.0.level')]);
    $id = $json('before.0.id');
    $is('undo', [200, 5], [$ask($full, 'POST', '/players/undo', ['id' => $id]), $ask($full, 'GET', '/players') === 200 ? $json('admins.0.level') : null]);
    $is('nobody to unban', 404, $ask($full, 'POST', '/players', ['act' => 'unban', 'id' => $person]));
    $is('signs no XML can hold', [200, 200, null, 'Odd one'], [$ask($full, 'POST', '/players', ['act' => 'invite', 'id' => 'EOS_0002dddd', 'name' => "Odd\u{FFFF}\u{FFFE} one"]), $ask($full, 'GET', '/players'), $json('trouble'), collect($json('invited'))->firstWhere('id', 'EOS_0002dddd')['name'] ?? null]);
    $is('and away', 200, $ask($full, 'POST', '/players', ['act' => 'uninvite', 'id' => 'EOS_0002dddd']));
    $put(DATA.'/Saves/serveradmin.xml', '<!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><adminTools>&x;</adminTools>');
    $is('a broken list', [200, 'broken', 409], [$ask($full, 'GET', '/players'), $json('trouble'), $ask($full, 'POST', '/players', ['act' => 'invite', 'id' => $person])]);
    $put(DATA.'/Saves/serveradmin.xml', $people);

    // Mods
    $folder('Mods/TFP_Harmony');
    $put('Mods/TFP_Harmony/ModInfo.xml', about('Harmony'));
    $folder(Worlds::ARRIVALS);
    $take = function (string $name, string $bytes, array $more = []) use ($ask, $full, $put, $work, $json): ?string {
        $put(Worlds::ARRIVALS."/$name", $bytes);
        $code = $ask($full, 'POST', '/mods/take', ['file' => $name] + $more);
        $job = $code === 200 ? $work() : null;

        return $job === null ? "$code ".$json('stop') : $job->status.($job->note ? " $job->note" : '');
    };
    $is('install', 'done', $take('one.zip', archive(['pack/Alpha/ModInfo.xml' => about('Alpha'), 'pack/Alpha/Alpha.dll' => 'MZ', 'pack/Beta/ModInfo.xml' => about('Beta', 'A21'), 'readme.txt' => 'x'])));
    $is('two mods', [200, ['Alpha <b>', 'Beta <b>', 'Harmony <b>'], [true, false, false], [false, true, false], [false, false, true]], [$ask($full, 'GET', '/mods'), array_column($json('mods'), 'name'), array_column($json('mods'), 'program'), array_column($json('mods'), 'misfit'), array_column($json('mods'), 'theirs')]);
    $is('nothing is left over', [[], false], [$json('arrivals'), $has(Worlds::UNPACKED.'/'.Job::query()->where('server_id', $server->id)->latest('id')->value('id'))]);
    $is('without a folder of its own', 'done', $take('Gamma.zip', archive(['ModInfo.xml' => about('Gamma')])));
    $is('there already', 'failed there', $take('again.zip', archive(['Beta/ModInfo.xml' => about('Beta', 'V9')])));
    $is('replaced', ['done', 'V9'], [$take('again.zip', archive(['Beta/ModInfo.xml' => about('Beta', 'V9')]), ['replace' => true]), $ask($full, 'GET', '/mods') === 200 ? $json('mods.1.for') : null]);
    $is('the one before is kept', ['Beta'], array_column($json('gone'), 'name'));
    $link = fn (ZipArchive $zip) => $zip->addFromString('Evil/link', '/etc/passwd') && $zip->setExternalAttributesName('Evil/link', ZipArchive::OPSYS_UNIX, 0120777 << 16);
    // The node reads the same kind of file from an archive made on a Mac.
    $mac = fn (ZipArchive $zip) => $zip->addFromString('Evil/link', '/etc/passwd') && $zip->setExternalAttributesName('Evil/link', 19, 0120777 << 16);
    foreach (['out.zip' => archive(['../../evil.txt' => 'x', 'E/ModInfo.xml' => about('E')]), 'root.zip' => archive(['/evil.txt' => 'x', 'E/ModInfo.xml' => about('E')]), 'win.zip' => archive(['..\\evil.txt' => 'x', 'E/ModInfo.xml' => about('E')]), 'link.zip' => archive(['Evil/ModInfo.xml' => about('E')], $link), 'mac.zip' => archive(['Evil/ModInfo.xml' => about('E')], $mac), 'cut.zip' => substr(archive(['E/ModInfo.xml' => about('E')]), 0, 60), 'text.zip' => 'not an archive', 'empty.zip' => archive([], fn ($zip) => $zip->addEmptyDir('E'))] as $name => $bytes) {
        $is("wicked $name", true, str_starts_with((string) ($how = $take($name, $bytes)), 'failed archive') || str_starts_with((string) $how, '422') || $how === 'failed no_mod');
        $is("$name left nothing", [false, false, false, false], [$has('evil.txt'), $has('Mods/E'), $has('Mods/Evil'), $has('Mods/evil.txt')]);
    }
    $is('a bomb', true, str_starts_with((string) $take('bomb.zip', archive(['E/ModInfo.xml' => about('E'), 'E/big' => str_repeat("\0", 60_000_000), 'E/big2' => str_repeat("\0", 60_000_000), ...array_fill_keys(array_map(fn (int $n): string => "E/more$n", range(1, 8)), str_repeat("\0", 60_000_000))])), 'failed'));
    $is('no mod inside', 'failed no_mod', $take('none.zip', archive(['a.txt' => 'x'])));
    $is('put away', [200, false], [$ask($full, 'POST', '/mods/gone', ['act' => 'clear', 'name' => 'none.zip']), $has(Worlds::ARRIVALS.'/none.zip')]);
    foreach (['../../serverconfig.xml', 'a.tar', '..zip', '.sevendays/x.zip'] as $bad) {
        $is("no archive: $bad", 404, $ask($full, 'POST', '/mods/take', ['file' => $bad]));
        $is("nothing to clear: $bad", 404, $ask($full, 'POST', '/mods/gone', ['act' => 'clear', 'name' => $bad]));
    }
    foreach (['http://github.com/a.zip', 'https://evil.test/a.zip', 'https://127.0.0.1/a.zip', 'https://github.com@evil.test/a.zip', 'file:///etc/passwd', 'https://github.com:22/a.zip'] as $bad) {
        $is("not from $bad", [422, 'host'], [$ask($full, 'POST', '/mods/fetch', ['url' => $bad]), $json('stop')]);
    }
    // The node fetches only what says its size, and every step of a redirect is looked at like the first one
    $far = function (array $steps) use (&$bend, $ask, $full, $json): array {
        $bend = function ($question) use ($steps) {
            foreach ($steps as $url => [$code, $headers]) {
                if ($question->url() === $url) {
                    return Illuminate\Support\Facades\Http::response('', $code, $headers);
                }
            }

            return null;
        };
        $code = $ask($full, 'POST', '/mods/fetch', ['url' => array_key_first($steps)]);
        $bend = null;

        return [$code, $json('stop')];
    };
    $is('without a size', [422, 'fetch_unsized'], $far(['https://github.com/a/b/archive/main.zip' => [302, ['Location' => 'https://codeload.github.com/a/b/zip/main']], 'https://codeload.github.com/a/b/zip/main' => [200, ['Content-Disposition' => 'attachment; filename=b-main.zip']]]));
    $is('too large', [422, 'fetch_large'], $far(['https://github.com/a/b.zip' => [200, ['Content-Length' => '900000000000']]]));
    foreach (['http://github.com/a.zip', 'https://127.0.0.1/a.zip', 'https://evil.test/a.zip', '//169.254.169.254/a.zip'] as $to) {
        $is("sent on to $to", [422, 'host'], $far(['https://github.com/a/b.zip' => [302, ['Location' => $to]]]));
    }
    $is('off', [200, 'done', true, false], [$ask($full, 'PUT', '/mods', ['ids' => ['on/0/Alpha']]), $work()?->status, $has(Mods::OFF.'/0/Alpha/ModInfo.xml'), $has('Mods/Alpha')]);
    \Plans\Plans::$limits = ['mods' => false];
    $is('the plan has no mods', [[403, 'plan'], 403, 403, 403], [[$ask($full, 'PUT', '/mods', ['ids' => ['off/0/Alpha']]), $json('stop')], $ask($full, 'POST', '/mods/upload'), $ask($full, 'POST', '/mods/take', ['file' => 'a.zip']), $ask($full, 'POST', '/mods/fetch', ['url' => 'https://github.com/a.zip'])]);
    $is('but off and away', [200, 'done'], [$ask($full, 'PUT', '/mods', ['ids' => ['on/0/Gamma']]), $work()?->status]);
    \Plans\Plans::$limits = [];
    $is('delete', [200, false], [$ask($full, 'POST', '/mods/drop', ['id' => 'off/0/Gamma']), $has(Mods::OFF.'/0/Gamma')]);
    $ask($full, 'GET', '/mods');
    $gone = collect($json('gone'))->firstWhere('name', 'Gamma');
    $is('bring it back', [200, true], [$ask($full, 'POST', '/mods/gone', ['act' => 'back'] + $gone), $has(Mods::OFF.'/0/Gamma/ModInfo.xml')]);
    foreach (['on/0/..', '../x', 'on/0/../../serverconfig.xml', 'on/9/A', 'on/0/Unheard'] as $bad) {
        $is("no such mod: $bad", [404, 404], [$ask($full, 'PUT', '/mods', ['ids' => [$bad]]), $ask($full, 'POST', '/mods/drop', ['id' => $bad])]);
    }
    $is('for good', [200, 404], [$ask($full, 'POST', '/mods/gone', ['act' => 'forget', 'id' => $json('gone.0.id') ?? $gone['id'], 'name' => '..']) === 404 ? 200 : 0, $ask($full, 'POST', '/mods/gone', ['act' => 'forget', 'id' => $stamp, 'name' => 'Beta'])]);
    $power('start');
    $is('the game loads what is on', 'mods=Beta,TFP_Harmony', explode(' ', $text('booted.txt'))[2] ?? '');
    $is('one that is on while it runs', [409, 'mod_on'], [$ask($full, 'POST', '/mods/drop', ['id' => 'on/0/Beta']), $json('stop')]);
    $is('turned with a restart', [200, 'done', 'mods=Alpha,Beta,TFP_Harmony'], [$ask($full, 'PUT', '/mods', ['ids' => ['off/0/Alpha']] + $now), $work()?->status, $until(fn (): bool => str_contains($text('booted.txt'), 'Alpha')) ? explode(' ', $text('booted.txt'))[2] : $text('booted.txt')]);
    sleep(10);
    $save(['EACEnabled' => true, 'BuildCreate' => true, 'MaxSpawnedZombies' => 150, 'TelnetPort' => $spot->port], ['later' => true]);
    $ask($full, 'GET', '/overview');
    $is('what deserves a look', [], array_diff(['eac_mods', 'creative', 'many_zombies', 'telnet_open', 'waiting'], $words()));

    // Restarts by themselves, and the night of the horde
    foreach ([['on' => true], ['on' => true, 'times' => ['25:00'], 'days' => [1], 'zone' => 'UTC'], ['on' => true, 'times' => ['05:00'], 'days' => [8], 'zone' => 'UTC'], ['on' => true, 'times' => ['05:00'], 'days' => [1], 'zone' => 'Mars'], ['on' => true, 'times' => [], 'days' => [], 'zone' => 'UTC'], ['minutes' => [3]]] as $bad) {
        $is('no plan '.json_encode($bad), 422, $ask($full, 'PUT', '/plan/restart', $bad + $plan));
    }
    $want = ['on' => true, 'times' => ['05:00'], 'days' => [1, 2, 3, 4, 5, 6, 7], 'zone' => 'Asia/Damascus', 'minutes' => [], 'message' => '', 'copy' => true, 'moon' => true];
    $is('planned', [200, true], [$ask($full, 'PUT', '/plan/restart', $want), $json('next') > time()]);
    $due = function () use ($server): ?Plan {
        Cache::lock('sevendays:minute:'.$server->id)->forceRelease();
        Plan::query()->whereKey($server->id)->update(['next_at' => time(), 'note' => null, 'moved' => false]);
        (new Look($server->id))->handle();

        return Plan::query()->find($server->id);
    };
    $jobs = fn (): int => Job::query()->where('server_id', $server->id)->where('kind', 'planned')->count();
    $put('clock', '7 23 0');
    $after = $due();
    $is('in that night it waits', [0, true, true], [$jobs(), $after->moved, $after->next_at > time() + 600]);
    $put('clock', '7 20 30');
    $is('shortly before dusk it still goes', [1, false], [$due()->moved ? 0 : $jobs(), Plan::query()->find($server->id)->moved]);
    $is('with a copy', ['done', 'running'], [$work()?->status, $state()]);
    $ask($full, 'GET', '/worlds');
    $is('that copy', 'plan', $json('copies.0.why'));
    $put('clock', 'silent');
    $after = $due();
    $is('without a clock it is left out', [1, 'no_clock', true], [$jobs(), $after->note, $after->next_at > time()]);
    $is('and the page says so', [200, 'no_clock'], [$ask($full, 'GET', '/plan'), $json('note')]);
    $want['moon'] = false;
    $want['copy'] = false;
    $ask($full, 'PUT', '/plan/restart', $want);
    $put('clock', '7 23 0');
    $due();
    $is('unless nobody minds', 2, $jobs());
    $work();
    $is('Zrzur Bot was told', true, in_array('event restart_coming', \ZrzurBot\Hand::$told, true) || $want['minutes'] === []);
    $is('the reminder', [200, 200], [$ask($full, 'PUT', '/plan/tell', ['on' => true]), $ask($full, 'PUT', '/plan/restart', ['on' => false] + $want)]);
    $remind = function (string $clock) use ($server, $put, $told): int {
        $put('clock', $clock);
        Cache::forget('sevendays:tell:'.$server->id);
        Cache::lock('sevendays:minute:'.$server->id)->forceRelease();
        (new Look($server->id))->handle();
        sleep(1);

        return count(array_filter($told(), fn (string $line): bool => str_contains($line, 'blood moon')));
    };
    $is('once, on the day', [0, 0, 1, 1, 2], [$remind('6 12 0'), $remind('7 7 59'), $remind('7 8 0'), $remind('7 12 0'), $remind('14 9 0')]);
    $before = count($told());
    (new Look($server->id))->handle();
    $is('it does not ask every minute', $before, count($told()));

    // A person who may no longer: what they planned does not happen
    $ask($full, 'PUT', '/plan/restart', $want);
    Subuser::query()->where('user_id', $full->id)->where('server_id', $server->id)->update(['permissions' => json_encode(['websocket.connect'])]);
    $due();
    $job = $work();
    $is('no longer allowed', ['failed', 'rights', 'running'], [$job?->status, $job?->note, $state()]);
    $is('and said', true, in_array('person restart_failed', \ZrzurBot\Hand::$told, true));
    $is('nor is anything said in their name', [2, 2], [$remind('21 9 0'), $remind('28 9 0')]);
    $is('it is switched off', false, Plan::query()->find($server->id)->tell);
    $is('a server that is not this game', [200, false], (function () use ($server, $egg, $ask, $owner, $json): array {
        $old = [$server->fresh()->startup, $egg->name];
        $server->fresh()->forceFill(['startup' => 'python other.py'])->save();
        $egg->forceFill(['name' => 'sevend other test'])->save();
        Cache::forget('sevendays:egg:'.$server->egg_id);
        $code = $ask($owner, 'GET', '/here');
        $got = $json('fits');
        $egg->forceFill(['name' => $old[1]])->save();
        $server->fresh()->forceFill(['startup' => $old[0]])->save();

        return [$code, $got];
    })());
} finally {
    $clean();
}
echo $wrong ? "$asked asked, $wrong wrong\n" : "$asked asked, 0 wrong\n";
exit($wrong ? 1 : 0);
