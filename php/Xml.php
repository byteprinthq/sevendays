<?php

declare(strict_types=1);

namespace SevenDays;

use DOMDocument;

/** Reads XML that people can write to. No types of its own, nothing from outside, nothing large: what asks for that is refused, not cleaned. */
final class Xml
{
    public static function load(string $text, int $most = 1_000_000): ?DOMDocument
    {
        if ($text === '' || strlen($text) > $most || str_contains($text, "\0") || ! mb_check_encoding($text, 'UTF-8') || preg_match('/<!(?:DOCTYPE|ENTITY)/i', $text) === 1) {
            return null;
        }
        // In another encoding the check above would have read something else than the parser does.
        if (preg_match('/^\xEF?\xBB?\xBF?\s*<\?xml[^>]*?encoding\s*=\s*["\']([^"\']*)["\']/i', $text, $part) === 1 && preg_match('/^(utf-?8|us-ascii|ascii)$/i', $part[1]) !== 1) {
            return null;
        }
        $before = libxml_use_internal_errors(true);
        try {
            $page = new DOMDocument;
            $page->preserveWhiteSpace = true;
            $page->substituteEntities = false;
            $page->resolveExternals = false;
            // A byte mark or an empty line in front is no reason to refuse.
            $good = $page->loadXML(ltrim($text, "\xEF\xBB\xBF \t\r\n"), LIBXML_NONET);

            return $good && $page->doctype === null && $page->documentElement !== null ? $page : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
    }
}
