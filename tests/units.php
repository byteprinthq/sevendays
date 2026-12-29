<?php

// What needs no server: the settings file, lists of people, answers of the game, nights, mods, addresses. tests/run.sh runs it inside the panel.
declare(strict_types=1);

use SevenDays\Admins;
use SevenDays\Bound;
use SevenDays\Config;
use SevenDays\Facts;
use SevenDays\Game;
use SevenDays\Hosts;
use SevenDays\ModInfo;
use SevenDays\Mods;
use SevenDays\Moon;
use SevenDays\Outside;
use SevenDays\Place;
use SevenDays\Plan;
use SevenDays\Refused;
use SevenDays\Say;
use SevenDays\Worlds;
use SevenDays\Xml;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'SevenDays\\') && is_file($file = __DIR__.'/../php/'.substr($class, 10).'.php')) {
        require $file;
    }
}, true, true);
require __DIR__.'/made.php';

$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ".var_export($want, true).', got '.var_export($got, true)."\n";
    }
};
$stop = function (callable $do): ?string {
    try {
        $do();
    } catch (Refused $problem) {
        return $problem->getMessage();
    }

    return null;
};

// XML that wants more than it may
$is('plain', true, Xml::load('<a b="1"/>') !== null);
foreach (['entity' => '<!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a>&x;</a>', 'laughs' => '<!DOCTYPE a [<!ENTITY x "ha"><!ENTITY y "&x;&x;">]><a>&y;</a>', 'small letters' => '<!doctype a><a/>', 'utf-16' => mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><a/>', 'UTF-16'),
    'other alphabet' => "<?xml version=\"1.0\" encoding=\"UTF-7\"?><a>+ADw-</a>", 'nul' => "<a>\0</a>", 'cut' => '<a><b></a>', 'empty' => '', 'broken signs' => "<a b=\"\xff\"/>"] as $name => $bad) {
    $is("xml $name", null, Xml::load($bad));
}
$is('xml too large', null, Xml::load('<a>'.str_repeat('x', 200).'</a>', 100));

// The settings file
$text = sheet();
$read = Config::read($text);
$is('a value', 'My & Server', $read->value('ServerName'));
$is('nothing', null, $read->value('Unheard'));
$is('unchanged', $text, $read->with([])->text);
$is('the same values', $text, $read->with(['ServerName' => 'My & Server'])->text);
$new = $read->with(['ServerName' => 'A "b" <c> & $1 \\1 ü 你', 'GameDifficulty' => '4']);
$is('hard words', ['A "b" <c> & $1 \\1 ü 你', '4', 'as it is'], [$new->value('ServerName'), $new->value('GameDifficulty'), $new->value('NewThing')]);
$is('comments stay', [true, true, substr_count($text, "\r\n")], [str_contains($new->text, 'value="in a comment"'), str_contains($new->text, '<!-- about GameDifficulty -->'), substr_count($new->text, "\r\n")]);
$is('one more line only', 1, substr_count($read->with(['BloodMoonWarning' => '8'])->text, "\n") - substr_count($text, "\n"));
$is('and there it is', '8', $read->with(['BloodMoonWarning' => '8'])->value('BloodMoonWarning'));
$other = Config::read("<ServerSettings>\n<property value='1' name='GameDifficulty' />\n</ServerSettings>");
$is('the other way round', '3', $other->with(['GameDifficulty' => '3'])->value('GameDifficulty'));
$is('not a settings file', [null, null], [Config::read('hello'), Config::read('<ServerSettings><property')]);
$is('kinds', ['secret', 'secret', 'choice', 'whole', 'switch', 'text', 'switch'], [Facts::kind('TelnetPassword', ''), Facts::kind('SomeToken', 'x'), Facts::kind('GameDifficulty', '1'), Facts::kind('LandClaimSize', '41'), Facts::kind('Unheard', 'true'), Facts::kind('Unheard', 'x'), Facts::kind('EACEnabled', '')]);

// Options of the start command
$is('option', ['a b', 'c', '{{X}}', '', null, null], array_map(fn (string $name): ?string => Bound::option('./7DaysToDieServer.x86_64 -ServerName="a b" -GameName=c -GameWorld={{X}} -quit -configfile=serverconfig.xml', $name), ['ServerName', 'gamename', 'GameWorld', 'quit', 'Game', 'Unheard']));
$is('folders', ['a/b', 'data', null, null, null, null, null, null], array_map(Place::inside(...), ['./a/b/', '/home/container/data', '/etc', '../x', 'a/../../x', 'C:\\x', '', '.sevendays/x']));

// What the console says
$lines = ["2026-12-28T10:00:00 12.3 INF Executing command 'lp'", '1. id=171, Ann, pos=(12.6, 61.0, -3.2), rot=(0.0, 1.0, 0.0), remote=True, health=88, deaths=2, zombies=31, players=0, score=5, level=12, pltfmid=Steam_76561190000000001, crossid=EOS_0002, ip=203.0.113.9, ping=31',
    '2. id=172, B, pos=(9, 9, 9), id=1, pos=(1.0, 2.0, 3.0), rot=(0, 0, 0), remote=True, health=x, steamid=76561190000000002, ip=203.0.113.10, ping=5', 'Total of 2 in the game'];
$people = Game::players($lines);
$is('two', 2, count($people));
$is('one of them', ['id' => 171, 'name' => 'Ann', 'account' => 'Steam_76561190000000001', 'cross' => 'EOS_0002', 'level' => 12, 'health' => 88, 'deaths' => 2, 'zombies' => 31, 'ping' => 31, 'at' => [13, 61, -3]], $people[0]);
$is('a name that lies', [172, 'B, pos=(9, 9, 9), id=1', 'Steam_76561190000000002', null, [1, 2, 3]], [$people[1]['id'], $people[1]['name'], $people[1]['account'], $people[1]['health'], $people[1]['at']]);
$is('nobody', [], Game::players(['Total of 0 in the game']));
$is('the end is not there', null, Game::players(array_slice($lines, 0, 2)));
$is('said in the chat', null, Game::players(["2026-12-28T10:00:00 1 INF Chat: 'x': Total of 5 in the game"]));
$is('no address is shown', [true, false], [($seen = implode("\n", Game::answer($lines))) !== '', str_contains($seen, '203.0.113')]);
$is('clock', ['day' => 12, 'hour' => 14, 'minute' => 35], Game::clock(['x', 'Day 12, 14:35']));
$is('no clock', [null, null, null], [Game::clock(['Day 0, 14:35']), Game::clock(['Day 3, 25:00']), Game::clock(["2026-12-28T10:00:00 1 INF Chat: Day 12, 14:35"])]);
$is('version', ['V 1.4 (b8)', 'A21.2 (b37)', null], [Game::release(['Game version: V 1.4 (b8) Compatibility Version: V 1.4']), Game::release(['Game version: A21.2 (b37) Compatibility Version: A21.2']), Game::release(['nothing'])]);
$is('frames', [39, null], [Game::frames(['2026-12-28T10:00:00 1 INF Time: 63.36m FPS: 39.69 Heap: 2.5MB']), Game::frames(['INF Time: 63.36m FPS: 39.69 Heap'])]);
$is('quotes', '"a \'b\' /; c"', Game::quoted("a \"b\" \\;\nc"));
$is('doubt', [true, false], [Game::doubt(['Playername or entity ID not found.']), Game::doubt(['Steam_1 added'])]);
$is('explained', [true, false, false], [Game::explained('give', ['*** Command: give ***']), Game::explained('give', ["*** ERROR: unknown command 'give'"]), Game::explained('give', ['help give'])]);

// Nights
$moon = Moon::make(7);
$is('dawn', [4, 0, 21], [$moon->dawn, Moon::make(7, 0, 24)->dawn, Moon::make(7, 0, 0)->dawn]);
$is('in some days', ['day' => 7, 'exact' => true, 'now' => false, 'days' => 4], array_slice($moon->next(3, 8, 5), 0, 4));
$is('real minutes', intdiv((4 * 1440 + (22 * 60) - (8 * 60 + 5)) * 60, 1440), $moon->next(3, 8, 5)['minutes']);
$is('tonight', [7, false, 0], array_values(array_intersect_key($moon->next(7, 21, 59), ['day' => 0, 'now' => 0, 'days' => 0])));
$is('now', [7, true, 0], array_values(array_intersect_key($moon->next(7, 22, 0), ['day' => 0, 'now' => 0, 'days' => 0])));
$is('after midnight', [7, true], [$moon->next(8, 3, 59)['day'], $moon->next(8, 3, 59)['now']]);
$is('over', [14, false], [$moon->next(8, 4, 0)['day'], $moon->next(8, 4, 0)['now']]);
$is('the first morning is none', false, $moon->next(1, 2, 0)['now']);
$is('never', [null, 0], [Moon::make(0)->next(7, 22, 0), Moon::make(0)->wait(Moon::minutes(7, 23, 0))]);
$is('it wanders', [false, false], [Moon::make(7, 2)->next(7, 23, 0)['exact'], Moon::make(7, 2)->next(7, 23, 0)['now']]);
$is('no harm', [0, 0, 0], [$moon->wait(Moon::minutes(6, 23, 0)), $moon->wait(Moon::minutes(7, 20, 59)), $moon->wait(Moon::minutes(8, 4, 15))]);
$is('harm', [true, true], [$moon->wait(Moon::minutes(7, 21, 0)) > 0, $moon->wait(Moon::minutes(8, 1, 0)) > 0]);
foreach ([[7, 21, 0], [7, 23, 59], [8, 0, 0], [8, 4, 14]] as $at) {
    $is('after waiting '.implode(':', $at), 0, $moon->wait($moon->later(Moon::minutes(...$at), $moon->wait(Moon::minutes(...$at)))));
}
$is('wandering: every night', true, Moon::make(7, 2)->wait(Moon::minutes(3, 23, 0)) > 0);

// Planned times, also when the clocks change
$at = fn (string $time, string $zone): int => (new DateTimeImmutable($time, new DateTimeZone($zone)))->getTimestamp();
$is('today', $at('2026-12-28 05:00', 'Europe/Berlin'), Plan::next(['05:00', '17:00'], [1, 2, 3, 4, 5, 6, 7], 'Europe/Berlin', $at('2026-12-28 04:00', 'Europe/Berlin')));
$is('later today', $at('2026-12-28 17:00', 'Europe/Berlin'), Plan::next(['17:00', '05:00'], [1, 2, 3, 4, 5, 6, 7], 'Europe/Berlin', $at('2026-12-28 05:00', 'Europe/Berlin')));
$is('next Monday', $at('2027-01-04 05:00', 'Asia/Damascus'), Plan::next(['05:00'], [1], 'Asia/Damascus', $at('2026-12-28 05:00', 'Asia/Damascus')));
$is('summer time', $at('2027-03-28 05:00', 'Europe/Berlin'), Plan::next(['05:00'], [7], 'Europe/Berlin', $at('2027-03-27 12:00', 'Europe/Berlin')));
$is('no day', null, Plan::next(['05:00'], [], 'UTC', 0));
$is('own words', 'Off in 5!', Say::restart('Off in {minutes}!', 5, null));
$is('one line', 'a b', Say::clean("a\n\u{202e}b"));

// Mods
$is('a mod', ['A <b>', '1.2', 'Somebody', 'V9', false], array_values(array_intersect_key(ModInfo::read(about('A')), ['name' => 0, 'version' => 0, 'author' => 0, 'for' => 0, 'old' => 0])));
$is('the older shape', [true, 'Old'], [($old = ModInfo::read('<xml><ModInfo><Name value="Old"/></ModInfo></xml>'))['old'], $old['name']]);
$is('no mod', [null, null], [ModInfo::read('x'), ModInfo::read('<!DOCTYPE x [<!ENTITY a "b">]><xml/>')]);
$is('fits', [true, true, false, false, false], [ModInfo::misfit('A21', 'V 1.4 (b8)'), ModInfo::misfit('V2', 'V 1.4'), ModInfo::misfit('1.0', 'V 1.4 (b8)'), ModInfo::misfit(null, 'V 1.4'), ModInfo::misfit('any', 'V 1.4')]);
foreach (['on/0/..', 'on/0/', 'on/2/A', 'x/0/A', 'on/0/a/b', "on/0/a\nb", 'on/0/.hidden', 'on/0/a\\b'] as $bad) {
    $is('no mod: '.json_encode($bad), 'gone', $stop(fn () => Mods::parts($bad)));
}
foreach (['save/A', 'save/../x', 'save/A/B/C', 'world/A/B', 'world/', 'world/.x', 'x', 'world/a:b'] as $bad) {
    $is("no world: $bad", 'gone', $stop(fn () => Worlds::parts($bad)));
}
$is('archives', [true, false, false, false], [Mods::archive('a b.ZIP'), Mods::archive('a.tar'), Mods::archive('../a.zip'), Mods::archive('.zip')]);

// Accounts
foreach (['Steam_76561190000000001' => 1, 'EOS_0002abcd' => 1, 'steam_1234' => 0, 'Steam_1" x' => 0, "Steam_12345\n" => 0, '76561190000000001' => 0] as $id => $want) {
    $is('account '.json_encode($id), $want, preg_match(Admins::ACCOUNT, (string) $id));
}
$is('here before', [['id' => 'Steam_76561190000000001', 'name' => 'A & B', 'last' => '2026-12-20 10:00']], Admins::known('<x><player platform="EOS" userid="0002" nativeplatform="Steam" nativeuserid="76561190000000001" playername="A &amp; B" lastlogin="2026-12-20 10:00"/><player platform="?" userid="x"/></x>'));
$is('nothing to read', [], Admins::known('<x'));

// Where something may be fetched from
$hosts = ['github.com'];
foreach (['https://github.com/a.zip' => true, 'https://GitHub.com:443/a.zip' => true, 'http://github.com/a.zip' => false, 'https://github.com.evil.test/a.zip' => false, 'https://evil.test/github.com' => false, 'https://github.com@evil.test/a.zip' => false, 'https://x:y@github.com/a.zip' => false,
    'https://github.com:8443/a.zip' => false, "https://github.com/a\n.zip" => false, 'https://github.com\\@evil.test/' => false, 'file:///etc/passwd' => false, 'https://127.0.0.1/a.zip' => false, '//github.com/a.zip' => false] as $url => $want) {
    $is('address '.json_encode($url), $want, Hosts::allowed($url, $hosts));
}
foreach (['https://127.0.0.1/', 'https://10.0.0.1/', 'https://169.254.169.254/', 'https://[::1]/', 'https://localhost/', 'http://github.com/'] as $url) {
    $refused = false;
    try {
        Outside::to($url);
    } catch (Throwable) {
        $refused = true;
    }
    $is("inside address $url", true, $refused);
}

foreach (['::' => 0, '::1' => 0, '::127.0.0.1' => 0, '::ffff:10.0.0.1' => 0, '64:ff9b::7f00:1' => 0, '64:ff9b:1::7f00:1' => 0, '2002:7f00:1::' => 0, 'fe80::1' => 0, 'fc00::1' => 0, 'ff02::1' => 0, '0.0.0.0' => 0, '100.64.0.1' => 0, '192.0.0.1' => 0, '224.0.0.1' => 0, '255.255.255.255' => 0, '140.82.121.4' => 1, '2606:50c0:8000::153' => 1] as $address => $want) {
    $is("public $address", $want, (int) Outside::isPublic($address));
}

// The queue of a panel may take 128 MB, and with many extensions it holds 80 before it begins.
exec(PHP_BINARY.' -d memory_limit=128M '.__DIR__.'/memory.php '.escapeshellarg(dirname((string) (new ReflectionClass(\SevenDays\Entries::class))->getFileName())).' 2>&1', $memory, $ended);
$is('a large zip in a queue that is nearly full: '.implode(' ', $memory), 0, $ended);

echo $wrong ? "$asked asked, $wrong wrong\n" : "$asked asked, 0 wrong\n";
exit($wrong ? 1 : 0);
