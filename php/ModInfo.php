<?php

declare(strict_types=1);

namespace SevenDays;

use DOMElement;

/** ModInfo.xml in both shapes: <xml><Name value="..."/>...</xml>, and the older <xml><ModInfo>...</ModInfo></xml>. */
final class ModInfo
{
    /** @return array{name: string|null, version: string|null, author: string|null, about: string|null, for: string|null, old: bool}|null null: cannot be read */
    public static function read(string $text): ?array
    {
        $root = Xml::load($text, 200_000)?->documentElement;
        if ($root === null) {
            return null;
        }
        $inner = null;
        foreach ($root->childNodes as $one) {
            $one instanceof DOMElement && strcasecmp($one->nodeName, 'ModInfo') === 0 && $inner = $one;
        }
        $values = [];
        foreach (($inner ?? $root)->childNodes as $one) {
            if ($one instanceof DOMElement) {
                $values[strtolower($one->nodeName)] ??= trim(mb_substr($one->getAttribute('value'), 0, 300));
                $one->hasAttribute('compat') && $values['for'] ??= trim(mb_substr($one->getAttribute('compat'), 0, 40));
            }
        }
        $say = fn (string $key): ?string => ($values[$key] ?? '') === '' ? null : $values[$key];

        return ['name' => $say('displayname') ?? $say('name'), 'version' => $say('version'), 'author' => $say('author'), 'about' => $say('description'), 'for' => $say('for'), 'old' => $inner !== null];
    }

    /** Whether a mod names another main version than the server runs. Where one of the two is not known nothing is claimed. */
    public static function misfit(?string $for, ?string $version): bool
    {
        [$one, $other] = [self::main($for), self::main($version)];

        return $one !== null && $other !== null && $one !== $other;
    }

    /** "A21.2" and "Alpha 21" are a21, "V 1.4 (b8)" and "1.0" are 1. */
    private static function main(?string $version): ?string
    {
        return $version !== null && preg_match('/^\s*(A(?:lpha)?|V)?\s*(\d{1,3})/i', $version, $part) === 1 ? (stripos($part[1], 'a') === 0 ? 'a' : '').$part[2] : null;
    }
}
