<?php

/*
 * This file is part of package ang3/php-person-name-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

/*
 * Builds resources/data/names.php from open data, keeping aggregated frequencies only (see NOTICE):
 *
 * - INSEE, "Fichier des prénoms" (births in France since 1900), Licence Ouverte 2.0;
 * - INSEE, "Fichier des personnes décédées" (the given years), Licence Ouverte 2.0: surnames and first given names;
 * - U.S. Census Bureau, "Frequently Occurring Surnames from the 2010 Census", public domain.
 *
 * Usage: php resources/build/build-dictionary.php [years of death records, default: the last three complete years]
 *
 * The data is read as a stream: the death records are never stored.
 */

require dirname(__DIR__, 2).'/vendor/autoload.php';

use Ang3\Component\Normalizer\PersonName\NameDictionary;

const BIRTHS_URL = 'https://www.insee.fr/fr/statistiques/fichier/7633685/nat2022_csv.zip';
const DEATHS_DATASET_URL = 'https://www.data.gouv.fr/api/1/datasets/fichier-des-personnes-decedees/';
const CENSUS_URL = 'https://www2.census.gov/topics/genealogy/2010surnames/names.zip';

// Weights of the sources in the frequencies: the births give the first names of all generations, the deaths the older
// ones and the surnames of France, the census the surnames of English-speaking origin
const FIRST_NAME_SOURCES = ['births' => 0.7, 'deaths' => 0.3];
const SURNAME_SOURCES = ['deaths' => 0.85, 'census' => 0.15];

// Minimal counts kept, to drop the noise and bound the size of the dictionary
const MIN_FIRST_NAME_COUNT = ['births' => 30, 'deaths' => 3];
const MIN_SURNAME_COUNT = ['deaths' => 8, 'census' => 300];

// Largest frequency stored (22 bits)
const DICTIONARY_MAX = (1 << 22) - 1;

// Frequencies are stored per 100 million
const SCALE = 100_000_000;

// The surnames which are never first names are kept for the most frequent ones only: an unknown word is read as a
// surname anyway, the dictionary only adds confidence
const MAX_SURNAMES_ONLY = 20_000;

/**
 * The same key as at runtime, so that every entry can be found.
 */
function nameKey(string $name): string
{
    return NameDictionary::key(str_replace(' ', '-', trim($name)));
}

function download(string $url): string
{
    $file = tempnam(sys_get_temp_dir(), 'names');
    copy($url, $file) || throw new RuntimeException(sprintf('Cannot download "%s".', $url));

    return $file;
}

/**
 * @return Generator<int, string>
 */
function zipLines(string $zip, string $pattern): Generator
{
    $archive = new ZipArchive();
    true === $archive->open($zip) || throw new RuntimeException('Invalid archive.');

    for ($i = 0; $i < $archive->numFiles; ++$i) {
        if (1 === preg_match($pattern, (string) $archive->getNameIndex($i))) {
            $stream = $archive->getStream((string) $archive->getNameIndex($i));

            while (false !== ($line = fgets($stream))) {
                yield rtrim($line, "\r\n");
            }
        }
    }
}

$years = array_slice($argv, 1) ?: range((int) date('Y') - 3, (int) date('Y') - 1);
$first = ['births' => [], 'deaths' => []];
$female = [];
$last = ['deaths' => [], 'census' => []];

fwrite(STDERR, "Births...\n");
foreach (zipLines(download(BIRTHS_URL), '/\.csv$/') as $line) {
    [$sex, $name, , $count] = array_pad(explode(';', $line), 4, '');

    if (!ctype_digit($count) || str_starts_with($name, '_')) {
        continue;
    }

    $key = nameKey($name);
    $first['births'][$key] = ($first['births'][$key] ?? 0) + (int) $count;
    $female[$key] = ($female[$key] ?? 0) + ('2' === $sex ? (int) $count : 0);
}

$dataset = json_decode((string) file_get_contents(DEATHS_DATASET_URL), true, flags: JSON_THROW_ON_ERROR);

foreach ($years as $year) {
    fwrite(STDERR, sprintf("Deaths %d...\n", $year));
    $resource = array_values(array_filter($dataset['resources'], static fn (array $resource): bool => sprintf('deces-%d.txt', $year) === $resource['title']))[0]
        ?? throw new RuntimeException(sprintf('No death records for %d.', $year));
    $stream = fopen($resource['url'], 'r') ?: throw new RuntimeException('Cannot read the death records.');

    while (false !== ($line = fgets($stream))) {
        $name = mb_convert_encoding(substr($line, 0, 80), 'UTF-8', 'UTF-8');

        if (!str_contains($name, '*')) {
            continue;
        }

        [$surname, $givenNames] = explode('*', $name, 2);
        $surname = nameKey($surname);
        $given = nameKey(explode(' ', trim(explode('/', $givenNames)[0]))[0]);

        if ('' !== $surname) {
            $last['deaths'][$surname] = ($last['deaths'][$surname] ?? 0) + 1;
        }

        if ('' !== $given) {
            $first['deaths'][$given] = ($first['deaths'][$given] ?? 0) + 1;
            $female[$given] = ($female[$given] ?? 0) + ('2' === $line[80] ? 1 : 0);
        }
    }

    fclose($stream);
}

fwrite(STDERR, "Census...\n");
foreach (zipLines(download(CENSUS_URL), '/\.csv$/') as $line) {
    [$name, , $count] = array_pad(explode(',', $line), 3, '');

    if (ctype_digit($count) && 'ALL OTHER NAMES' !== $name) {
        $last['census'][nameKey($name)] = (int) $count;
    }
}

/**
 * @param array<string, array<string, int>> $sources
 * @param array<string, float>              $weights
 * @param array<string, int>                $minimum
 *
 * @return array<string, float> frequencies per SCALE
 */
function frequencies(array $sources, array $weights, array $minimum): array
{
    $frequencies = [];

    foreach ($sources as $source => $counts) {
        $total = array_sum($counts);

        foreach ($counts as $name => $count) {
            if ($count >= $minimum[$source]) {
                $frequencies[$name] = ($frequencies[$name] ?? 0) + $weights[$source] * $count / $total * SCALE;
            }
        }
    }

    return $frequencies;
}

$firstFrequencies = frequencies($first, FIRST_NAME_SOURCES, MIN_FIRST_NAME_COUNT);
$lastFrequencies = frequencies($last, SURNAME_SOURCES, MIN_SURNAME_COUNT);
$surnamesOnly = array_diff_key($lastFrequencies, $firstFrequencies);
arsort($surnamesOnly);
$kept = $firstFrequencies + array_slice($surnamesOnly, 0, MAX_SURNAMES_ONLY, true);
$entries = [];

foreach (array_keys($kept) as $name) {
    if (mb_strlen((string) $name) < 2) {
        continue;
    }

    $firstCount = ($first['births'][$name] ?? 0) + ($first['deaths'][$name] ?? 0);
    $firstFrequency = min(DICTIONARY_MAX, (int) max(isset($firstFrequencies[$name]) ? 1 : 0, round($firstFrequencies[$name] ?? 0)));
    $lastFrequency = min(DICTIONARY_MAX, (int) max(isset($lastFrequencies[$name]) ? 1 : 0, round($lastFrequencies[$name] ?? 0)));
    $women = $firstCount > 0 ? (int) round(100 * ($female[$name] ?? 0) / $firstCount) : -1;

    // One integer per name: first name frequency (22 bits), surname frequency (22 bits), share of women + 1 (7 bits)
    $entries[(string) $name] = ($firstFrequency << 29) | ($lastFrequency << 7) | ($women + 1);
}

ksort($entries, SORT_STRING);

$output = dirname(__DIR__).'/data/names.php';
file_put_contents($output, sprintf(
    "<?php\n\n// Generated by resources/build/build-dictionary.php on %s from open data (see NOTICE): do not edit.\n// Name => first name frequency << 29 | surname frequency << 7 | share of women among the first names + 1 (frequencies\n// per 100 million, share in %%, 0 without first name)\n\nreturn [\n%s];\n",
    date('Y-m-d'),
    implode('', array_map(static fn (string $name, int $entry): string => sprintf("    %s => %d,\n", var_export($name, true), $entry), array_keys($entries), $entries)),
));

fwrite(STDERR, sprintf("%d entries written to %s (%d KB).\n", count($entries), $output, filesize($output) / 1024));
