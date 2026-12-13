<?php

/*
 * This file is part of package ang3/php-person-name-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\PersonName;

use Ang3\Component\Normalizer\Text\StringHelper;

/**
 * Frequencies of the first names and surnames, built from open data (see NOTICE and resources/build).
 *
 * The dictionary is loaded once per process (about 4 MB, shared by opcache when enabled).
 */
final class NameDictionary
{
    /**
     * Frequencies are given per 100 million.
     */
    public const SCALE = 100_000_000;

    /**
     * @var array<string, int>|null
     */
    private static ?array $entries = null;

    /**
     * Comparison key: upper case, without accents, letters, apostrophes and dashes only.
     */
    public static function key(string $name): string
    {
        return StringHelper::upper((string) preg_replace('/[^\p{L}\'\-]+/u', '', StringHelper::removeAccents($name)));
    }

    /**
     * @return array{int, int, int|null} first name frequency, surname frequency, share of women among the first names
     *                                   (percent, null when the name is not a first name)
     */
    public static function lookup(string $key): array
    {
        $entry = (self::$entries ??= self::load())[$key] ?? 0;
        $women = ($entry & 0x7F) - 1;

        return [$entry >> 29, ($entry >> 7) & 0x3FFFFF, $women < 0 ? null : $women];
    }

    /**
     * @return array<string, int>
     */
    private static function load(): array
    {
        /** @var array<string, int> $entries */
        $entries = require \dirname(__DIR__).'/resources/data/names.php';

        return $entries;
    }
}
