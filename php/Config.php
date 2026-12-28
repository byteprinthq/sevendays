<?php

declare(strict_types=1);

namespace SevenDays;

/**
 * serverconfig.xml: <property name="ServerName" value="..."/>. Only the value of a line is ever replaced, so comments, spaces, order and settings
 * nobody here knows stay letter for letter.
 */
final readonly class Config
{
    private const string TAG = '/<!--.*?-->|<property((?:\s+[\w:.-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'))*)\s*\/?>/s';

    /** @param array<string, string> $values */
    private function __construct(public string $text, public array $values) {}

    /** Null: not a file the game could read either. */
    public static function read(string $text): ?self
    {
        $page = Xml::load($text);
        if ($page === null) {
            return null;
        }
        $values = [];
        foreach ($page->documentElement->getElementsByTagName('property') as $one) {
            if ($one->hasAttribute('name') && $one->hasAttribute('value') && ! is_numeric($one->getAttribute('name'))) {
                $values[$one->getAttribute('name')] = $one->getAttribute('value');
            }
        }

        return new self($text, $values);
    }

    public function value(string $name): ?string
    {
        return $this->values[$name] ?? null;
    }

    /** @param array<string, string> $new */
    public function with(array $new): self
    {
        $left = $new;
        $text = (string) preg_replace_callback(self::TAG, function (array $part) use ($new, &$left): string {
            $name = isset($part[1]) ? self::attribute($part[1], 'name') : null;
            if ($name === null || ! isset($new[$name[0]]) || self::attribute($part[1], 'value') === null) {
                return $part[0];
            }
            unset($left[$name[0]]);
            [, $at, $long] = self::attribute($part[1], 'value');
            $at += strlen('<property');

            return substr($part[0], 0, $at).self::quote($new[$name[0]]).substr($part[0], $at + $long);
        }, $this->text);
        if ($left !== []) {
            $end = strrpos($text, '</');
            throw_if($end === false, new Refused('config_broken', 422));
            $line = str_contains($text, "\r\n") ? "\r\n" : "\n";
            $more = '';
            foreach ($left as $name => $value) {
                $more .= "\t<property name=".self::quote((string) $name).' value='.self::quote($value).'/>'.$line;
            }
            $text = rtrim(substr($text, 0, $end), " \t").$more.substr($text, $end);
        }
        $made = self::read($text);
        // Read once more: what was asked for is in it, and nothing else is another than before.
        $want = $new + $this->values;
        ksort($want);
        $got = $made->values ?? [];
        ksort($got);
        throw_unless($got === $want, new Refused('config_broken', 422));

        return $made;
    }

    /** @return array{string, int, int}|null the plain value, and where it stands with its quotes */
    private static function attribute(string $inside, string $name): ?array
    {
        if (preg_match('/\s'.$name.'\s*=\s*("[^"]*"|\'[^\']*\')/', $inside, $part, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        return [html_entity_decode(substr($part[1][0], 1, -1), ENT_QUOTES | ENT_XML1, 'UTF-8'), $part[1][1], strlen($part[1][0])];
    }

    private static function quote(string $value): string
    {
        return '"'.htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8').'"';
    }
}
