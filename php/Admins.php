<?php

declare(strict_types=1);

namespace SevenDays;

use DOMDocument;
use DOMElement;

/**
 * serveradmin.xml: who may do what, who is invited, who is banned. Two shapes are known: <user platform="Steam" userid="..."> and the older
 * <admin steamID="...">. Everything else in the file stays as it is. The game writes it too, so it is only changed here while the server is off.
 */
final class Admins
{
    public const string COPIES = ServerFiles::OURS.'/people';

    /** An account as the console takes it, "Steam_7656...". */
    public const string ACCOUNT = '/^(?:Steam|EOS|XBL|PSN|EGS)_[0-9A-Za-z]{4,64}$/D';

    private const array SECTIONS = ['admin' => ['users', 'admins'], 'white' => ['whitelist'], 'ban' => ['blacklist']];

    public readonly ?string $trouble;

    private readonly ?DOMDocument $page;

    public function __construct(private readonly Place $place)
    {
        $text = $place->files->text($place->people());
        $this->page = $text === null ? null : Xml::load($text);
        $this->trouble = $text === null ? 'missing' : ($this->page === null ? 'broken' : null);
    }

    public static function parse(string $text): ?DOMDocument
    {
        return Xml::load($text);
    }

    /** @return list<array{id: string, name: string, level?: int, until?: string, reason?: string}> */
    public function all(string $kind): array
    {
        $all = [];
        foreach ($this->rows($kind) as $row) {
            $id = self::account($row);
            if ($id === null) {
                continue;
            }
            $all[] = ['id' => $id, 'name' => mb_substr($row->getAttribute('name'), 0, 100)] + match ($kind) {
                'admin' => ['level' => (int) $row->getAttribute('permission_level')],
                'ban' => ['until' => mb_substr($row->getAttribute('unbandate'), 0, 40), 'reason' => mb_substr($row->getAttribute('reason'), 0, 300)],
                default => [],
            };
        }

        return $all;
    }

    private static function account(DOMElement $row): ?string
    {
        $old = $row->getAttribute('steamID') ?: $row->getAttribute('steamid');
        $id = $old !== '' ? "Steam_$old" : $row->getAttribute('platform').'_'.$row->getAttribute('userid');

        return preg_match(self::ACCOUNT, $id) === 1 ? $id : null;
    }

    private function section(string $kind): ?DOMElement
    {
        foreach ($this->page?->documentElement->childNodes ?? [] as $one) {
            if ($one instanceof DOMElement && in_array($one->nodeName, self::SECTIONS[$kind], true)) {
                return $one;
            }
        }

        return null;
    }

    /** @return list<DOMElement> */
    private function rows(string $kind): array
    {
        $all = [];
        foreach ($this->section($kind)?->childNodes ?? [] as $one) {
            if ($one instanceof DOMElement && $one->nodeName !== 'group') {
                $all[] = $one;
            }
        }

        return $all;
    }

    /** @param array<string, string> $more */
    private function put(string $kind, string $id, string $name, array $more): void
    {
        throw_if($this->page === null, new Refused($this->trouble === 'broken' ? 'people_broken' : 'never_started'));
        $section = $this->section($kind);
        $old = $section?->nodeName === 'admins' || array_any($this->rows($kind), fn (DOMElement $row): bool => $row->hasAttribute('steamID')) || ($section === null && $this->section('admin')?->nodeName === 'admins');
        throw_if($old && ! str_starts_with($id, 'Steam_'), new Refused('steam_only', 422));
        if ($section === null) {
            $section = $this->page->createElement(self::SECTIONS[$kind][0]);
            $this->page->documentElement->append("\t", $section, "\n");
        }
        $row = array_find($this->rows($kind), fn (DOMElement $one): bool => self::account($one) === $id);
        if ($row === null) {
            $row = $this->page->createElement(match (true) {
                $kind === 'ban' => 'blacklisted',
                $old && $kind === 'admin' => 'admin',
                $old => 'whitelisted',
                default => 'user',
            });
            [$platform, $number] = explode('_', $id, 2);
            foreach ($old ? ['steamID' => $number] : ['platform' => $platform, 'userid' => $number] as $key => $value) {
                $row->setAttribute($key, $value);
            }
            $section->append("\t", $row, "\n\t");
        }
        $name === '' || $row->setAttribute('name', $name);
        foreach ($more as $key => $value) {
            $row->setAttribute($key, $value);
        }
    }

    public function admin(string $id, string $name, int $level): void
    {
        $this->put('admin', $id, $name, ['permission_level' => (string) $level]);
    }

    public function invite(string $id, string $name): void
    {
        $this->put('white', $id, $name, []);
    }

    public function ban(string $id, string $name, int $until, string $reason): void
    {
        $this->put('ban', $id, $name, ['unbandate' => gmdate('Y-m-d H:i:s', $until), 'reason' => $reason]);
    }

    public function drop(string $kind, string $id): void
    {
        throw_if($this->page === null, new Refused($this->trouble === 'broken' ? 'people_broken' : 'never_started'));
        $rows = array_filter($this->rows($kind), fn (DOMElement $one): bool => self::account($one) === $id);
        throw_if($rows === [], new Refused('gone', 404));
        foreach ($rows as $row) {
            $row->remove();
        }
    }

    public function text(): string
    {
        return (string) $this->page?->saveXML();
    }

    public function save(): void
    {
        Keep::put($this->place->files, $this->place->people(), $this->text(), self::COPIES);
    }

    /** The people who were on this world, from the game's own list beside a saved game. @return list<array{id: string, name: string, last: string}> */
    public static function known(string $text): array
    {
        $all = [];
        foreach (Xml::load($text, 4_000_000)?->getElementsByTagName('player') ?? [] as $row) {
            // The console takes the account of the shop as well as the one of the game; the shop's is the one people know.
            foreach ([['nativeplatform', 'nativeuserid'], ['platform', 'userid'], ['', 'id']] as [$platform, $number]) {
                $id = ($platform === '' ? 'Steam' : $row->getAttribute($platform)).'_'.$row->getAttribute($number);
                if (preg_match(self::ACCOUNT, $id) === 1) {
                    $all[$id] = ['id' => $id, 'name' => mb_substr($row->getAttribute('playername') ?: $row->getAttribute('name'), 0, 100), 'last' => mb_substr($row->getAttribute('lastlogin'), 0, 40)];
                    break;
                }
            }
        }
        usort($all, fn (array $one, array $other): int => strcmp($other['last'], $one['last']));

        return array_slice($all, 0, 1000);
    }
}
