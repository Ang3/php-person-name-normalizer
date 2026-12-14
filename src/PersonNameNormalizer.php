<?php

/*
 * This file is part of package ang3/php-person-name-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\PersonName;

use Ang3\Component\Normalizer\AbstractNormalizer;
use Ang3\Component\Normalizer\OnInvalid;
use Ang3\Component\Normalizer\Text\StringHelper;

/**
 * Splits a person name into title, first name(s), last name and suffix: "M. DUPONT Jean-Pierre", "jean pierre de la
 * fontaine", "Dupont, Marie", "Mohamed Ben Ali"...
 *
 * Every split of the words is scored with the frequencies of the first names and surnames (see NameDictionary), with
 * three signals on top: the words in upper case in a mixed case value ("DUPONT Jean") are surnames, the particles ("de",
 * "van", "ben"...) belong to the surname, and compound surnames without dash are rarer than several first names. The
 * confidence is the probability of the best split among all of them: a value whose words can all be first names ("Martin
 * Thomas") gets a low confidence, handled with $minConfidence and $onAmbiguous.
 *
 * The gender comes from the title ("Mme", "M."): a first name is no proof of it, and the gender is a personal data.
 * $inferGenderFromFirstName also deduces it from a first name given to one sex at 90 % or more, as a statistic.
 *
 * Errors: "invalid_person_name", with the reason: "not_a_person" (a company: "SARL Dupont"), "several_persons" ("Jean &
 * Marie Dupont"), "no_name" (a title only) or "ambiguous" (confidence below $minConfidence, with OnInvalid::Error as
 * $onAmbiguous).
 */
final class PersonNameNormalizer extends AbstractNormalizer
{
    /**
     * Titles and their normalized form.
     */
    public const TITLES = [
        'M' => 'M.', 'MONSIEUR' => 'M.', 'MR' => 'Mr', 'MM' => 'MM.', 'MESSIEURS' => 'MM.',
        'MME' => 'Mme', 'MADAME' => 'Mme', 'MMES' => 'Mmes', 'MESDAMES' => 'Mmes',
        'MLLE' => 'Mlle', 'MELLE' => 'Mlle', 'MADEMOISELLE' => 'Mlle',
        'MRS' => 'Mrs', 'MS' => 'Ms', 'MISS' => 'Miss', 'SIR' => 'Sir',
        'DR' => 'Dr', 'DOCTEUR' => 'Dr', 'DOCTOR' => 'Dr', 'PR' => 'Pr', 'PROF' => 'Pr', 'PROFESSEUR' => 'Pr',
        'ME' => 'Me', 'MAITRE' => 'Me',
    ];

    public const SUFFIXES = ['JR' => 'Jr', 'SR' => 'Sr', 'II' => 'II', 'III' => 'III', 'IV' => 'IV', 'FILS' => 'fils'];

    /**
     * Particles starting a surname; the lower case ones stay in lower case in a proper case name.
     */
    public const PARTICLES = [
        'DE' => true, 'DU' => true, 'DES' => true, "D'" => true, 'DEL' => true, 'DELLA' => true, 'DI' => true, 'DA' => true,
        'DAS' => true, 'DOS' => true, 'VAN' => true, 'VON' => true, 'DER' => true, 'DEN' => true, 'TER' => true, 'TEN' => true,
        'LE' => false, 'LA' => false, 'LES' => false, 'BEN' => false, 'BIN' => false, 'IBN' => false, 'OULD' => false,
        'EL' => false, 'AL' => false, 'ABU' => false, 'ABOU' => false, 'AIT' => false,
    ];

    /**
     * Words which reveal a company or an organization rather than a person.
     */
    public const COMPANY_MARKERS = [
        'SARL', 'SAS', 'SASU', 'EURL', 'SCI', 'SNC', 'SCP', 'SCM', 'SELARL', 'SELAS', 'GIE', 'GAEC', 'GMBH', 'LTD',
        'LLC', 'INC', 'CORP', 'PLC', 'SRL', 'SOCIETE', 'ASSOCIATION', 'CABINET', 'GROUPE', 'ENTREPRISE',
        'ETABLISSEMENTS', 'ETS', 'MAIRIE', 'COMMUNE', 'SYNDIC', 'SYNDICAT', 'COPROPRIETE', 'FONDATION', 'INSTITUT',
        'CLINIQUE', 'LABORATOIRE', 'PHARMACIE', 'HOLDING', 'COMPANY',
    ];

    private const FEMALE_TITLES = ['Mme', 'Mmes', 'Mlle', 'Mrs', 'Ms', 'Miss'];
    private const MALE_TITLES = ['M.', 'MM.', 'Mr', 'Sir'];
    private const TITLE_JOINS = ['ET', 'OU', 'AND', 'OR'];

    // Below this frequency as a first name, a particle starting a value is grouped with the next word ("De Gaulle"); above
    // it, it may be a first name ("Ben Affleck", "Al Pacino") and both readings are scored
    private const PARTICLE_FIRST_NAME = 300;

    // Smoothing of the frequencies (per 100 million): an unknown word is more likely a surname, whose distribution has a
    // long tail, than a first name
    private const UNKNOWN_FIRST_NAME = 40;
    private const UNKNOWN_SURNAME = 400;

    // Signals and penalties, in log-probability
    private const CASE_SIGNAL = 3.0;
    private const PARTICLE_SIGNAL = 2.0;
    private const EXTRA_FIRST_NAME = 1.0;
    private const EXTRA_SURNAME = 2.5;
    private const SINGLE_NAME_SURNAME_PRIOR = 1.0;
    private const INITIAL = 1_000_000;

    public function __construct(
        private readonly NamePart $part = NamePart::All,
        private readonly NameOrder $order = NameOrder::Auto,
        private readonly NameCase $firstNameCase = NameCase::Proper,
        private readonly NameCase $lastNameCase = NameCase::Proper,
        private readonly float $minConfidence = 0.0,
        private readonly OnInvalid $onAmbiguous = OnInvalid::Pass,
        private readonly bool $detectCompanies = true,
        private readonly bool $inferGenderFromFirstName = false,
        private readonly OnInvalid $onInvalid = OnInvalid::Error,
    ) {
        self::check($minConfidence >= 0 && $minConfidence <= 1, 'minConfidence', 'The minimum confidence must be between 0 and 1.');
    }

    public function normalize(mixed $value): mixed
    {
        if (null === $value) {
            return null;
        }

        $string = $this->stringify($value);

        // A value badly encoded (e.g. Windows-1252) is read, not lost
        if (!StringHelper::isUtf8($string)) {
            $string = StringHelper::convertToUtf8($string, 'Windows-1252') ?? StringHelper::stripInvalidUtf8($string);
        }

        $string = $this->clean($string);

        if ('' === $string) {
            return null;
        }

        $name = $this->parse($string);

        if (\is_string($name)) {
            return $this->reject($value, $name);
        }

        if ($name->confidence < $this->minConfidence) {
            if (OnInvalid::Pass !== $this->onAmbiguous) {
                return $this->reject($value, 'ambiguous', $this->onAmbiguous, $name->confidence);
            }
        }

        return match ($this->part) {
            NamePart::All => $name->toArray(),
            NamePart::Object => $name,
            NamePart::FirstName => $name->firstName,
            NamePart::LastName => $name->lastName,
            NamePart::Title => $name->title,
            NamePart::Gender => $name->gender,
            NamePart::FullName => $name->fullName(),
        };
    }

    private function clean(string $value): string
    {
        $value = StringHelper::normalizePunctuation(StringHelper::normalizeSpaces($value));
        $value = (string) preg_replace('/[^\p{L}\p{M}\s\'\-.,&\/]+/u', ' ', $value);
        // "Jean.Dupont": a dot between two names separates them (an initial keeps its dot: "J.Dupont")
        $value = (string) preg_replace('/(?<=\p{L}\p{L})\.(?=\p{L})/u', ' ', $value);

        return trim((string) preg_replace('/\s+/u', ' ', $value), ' ,/&');
    }

    /**
     * @return PersonName|string the name, or the reason why the value is not a person name
     */
    private function parse(string $value): PersonName|string
    {
        $words = [];

        foreach (explode(' ', str_replace([',', '&', '/'], [' , ', ' & ', ' / '], $value)) as $word) {
            if (\in_array($word, [',', '&', '/'], true)) {
                $words[] = $word;

                continue;
            }

            // Stray punctuation around a word ("- Dupont", "'Jean"); an initial keeps its dot ("J.")
            $trimmed = trim($word, "'-.");

            if (1 !== preg_match('/\p{L}/u', $trimmed)) {
                continue;
            }

            $words[] = 1 === preg_match('/^\p{L}$/u', $trimmed) && str_contains($word, '.') ? $trimmed.'.' : $trimmed;
        }

        $keys = array_map(static fn (string $word): string => NameDictionary::key($word), $words);

        if ($this->detectCompanies && [] !== array_intersect($keys, self::COMPANY_MARKERS)) {
            return 'not_a_person';
        }

        // Titles only ("M.", "M. et Mme")
        if ([] === array_diff($keys, array_keys(self::TITLES), self::TITLE_JOINS, [''])) {
            return 'no_name';
        }

        if (self::hasSeveralPersons($words, $keys)) {
            return 'several_persons';
        }

        [$title, $words, $keys] = $this->extractTitle($words, $keys);

        // "DUPONT, Jean": the comma separates the surname from the first names
        $comma = array_search(',', $words, true);
        $forced = null;

        if (false !== $comma) {
            $before = \array_slice($words, 0, $comma);
            $after = array_values(array_filter(\array_slice($words, $comma + 1), static fn (string $word): bool => ',' !== $word));
            // "Dupont, M. Jean": the title after the comma; "Dupont Jr, Jean": the suffix before it
            [$afterTitle, $after] = $this->extractTitle($after, array_map(static fn (string $word): string => NameDictionary::key($word), $after));
            [$suffix, $before] = $this->extractSuffix($before, array_map(static fn (string $word): string => NameDictionary::key($word), $before));
            $title ??= $afterTitle;

            if ([] !== $before && [] !== $after) {
                $forced = [$after, $before];
            }

            $words = [...$before, ...$after];
            $keys = array_map(static fn (string $word): string => NameDictionary::key($word), $words);
        }

        if (null === $forced) {
            [$suffix, $words, $keys] = $this->extractSuffix($words, $keys);
        }

        if ([] === $words) {
            return 'no_name';
        }

        // A couple ("M. et Mme") has no single gender
        $couple = null !== $title && str_contains($title, ' et ');
        $gender = null === $title || $couple ? null : (\in_array($title, self::FEMALE_TITLES, true) ? 'female' : (\in_array($title, self::MALE_TITLES, true) ? 'male' : null));

        if (null !== $forced) {
            return $this->build($title, $forced[0], $forced[1], $suffix ?? null, $gender, 'last_first', 1.0, !$couple);
        }

        $mixedCase = 1 === preg_match('/\p{Ll}/u', implode(' ', $words)) && 1 === preg_match('/\p{Lu}{2}/u', implode(' ', $words));
        $units = $this->units($words, $mixedCase);

        if (1 === \count($units)) {
            $unit = $units[0];
            $asFirst = $unit['particle'] ? -\INF : $unit['first'];
            $asLast = $unit['last'] + self::SINGLE_NAME_SURNAME_PRIOR;
            $confidence = 1 / (1 + exp(-abs($asLast - $asFirst)));

            return $asLast >= $asFirst
                ? $this->build($title, [], $unit['words'], $suffix, $gender, null, $confidence, !$couple)
                : $this->build($title, $unit['words'], [], $suffix, $gender, null, $confidence, !$couple);
        }

        $splits = [];

        for ($k = 1, $n = \count($units); $k < $n; ++$k) {
            if (NameOrder::LastFirst !== $this->order) {
                $splits[] = ['first_last', \array_slice($units, 0, $k), \array_slice($units, $k)];
            }

            if (NameOrder::FirstLast !== $this->order) {
                $splits[] = ['last_first', \array_slice($units, $k), \array_slice($units, 0, $k)];
            }
        }

        $best = null;
        $scores = [];

        foreach ($splits as $index => [$order, $firstUnits, $lastUnits]) {
            $score = self::score($firstUnits, $lastUnits);
            $scores[$index] = $score;

            if (null === $best || $score > $scores[$best]) {
                $best = $index;
            }
        }

        \assert(null !== $best);
        $max = $scores[$best];
        $total = array_sum(array_map(static fn (float $score): float => exp($score - $max), $scores));
        [$order, $firstUnits, $lastUnits] = $splits[$best];

        return $this->build(
            $title,
            array_merge(...array_column($firstUnits, 'words')),
            array_merge(...array_column($lastUnits, 'words')),
            $suffix,
            $gender,
            $order,
            1 / $total,
            !$couple,
        );
    }

    /**
     * @param list<array{words: list<string>, first: float, last: float, particle: bool}> $firstUnits
     * @param list<array{words: list<string>, first: float, last: float, particle: bool}> $lastUnits
     */
    private static function score(array $firstUnits, array $lastUnits): float
    {
        $score = 0.0;

        foreach ($firstUnits as $unit) {
            $score += $unit['particle'] ? -100.0 : $unit['first'];
        }

        foreach ($lastUnits as $unit) {
            $score += $unit['last'];
        }

        return $score - (\count($firstUnits) - 1) * self::EXTRA_FIRST_NAME - (\count($lastUnits) - 1) * self::EXTRA_SURNAME;
    }

    /**
     * Groups the particles with the following word, and scores each unit as a first name and as a surname.
     *
     * @param list<string> $words
     *
     * @return list<array{words: list<string>, first: float, last: float, particle: bool}>
     */
    private function units(array $words, bool $mixedCase): array
    {
        $units = [];
        $group = [];

        foreach ($words as $index => $word) {
            $key = NameDictionary::key($word);

            // A particle followed by a word starts a surname ("de la Fontaine", "Ben Ali", "van der Berg"), unless it starts
            // the value and is also a common first name ("Ben Affleck")
            if (isset(self::PARTICLES[$key]) && $index < \count($words) - 1 && !(0 === $index && NameDictionary::lookup($key)[0] >= self::PARTICLE_FIRST_NAME)) {
                $group[] = $word;

                continue;
            }

            $first = self::logFrequency($word, true);
            $last = self::logFrequency($word, false);

            // A short abbreviation without vowel ("JP") is not a surname in capitals
            if ($mixedCase && 1 === preg_match('/^[^\p{Ll}]*\p{Lu}[^\p{Ll}]*\p{Lu}[^\p{Ll}]*$/u', $word) && !(mb_strlen($word) <= 3 && 1 !== preg_match('/[AEIOUY]/', $key))) {
                // "DUPONT Jean": the word in upper case is a surname
                $first -= self::CASE_SIGNAL;
                $last += self::CASE_SIGNAL;
            }

            if ([] !== $group) {
                $units[] = ['words' => [...$group, $word], 'first' => $first, 'last' => $last + self::PARTICLE_SIGNAL, 'particle' => true];
                $group = [];

                continue;
            }

            $units[] = ['words' => [$word], 'first' => $first, 'last' => $last, 'particle' => false];
        }

        return $units;
    }

    /**
     * Log-probability of a word as a first name or as a surname; a compound word ("Jean-Luc") unknown as a whole is
     * scored by its parts.
     */
    private static function logFrequency(string $word, bool $firstName): float
    {
        $key = NameDictionary::key($word);

        if ($firstName && 1 === preg_match('/^\p{L}\.?$/u', $word)) {
            // An initial ("J.") is a first name
            return log(self::INITIAL / NameDictionary::SCALE);
        }

        [$first, $last] = NameDictionary::lookup($key);
        $frequency = $firstName ? $first : $last;

        if (0 === $frequency && str_contains($key, '-')) {
            $parts = array_filter(explode('-', $key), static fn (string $part): bool => '' !== $part);

            if (\count($parts) > 1) {
                return array_sum(array_map(static fn (string $part): float => self::logFrequency($part, $firstName), $parts)) / \count($parts);
            }
        }

        return log(($frequency + ($firstName ? self::UNKNOWN_FIRST_NAME : self::UNKNOWN_SURNAME)) / NameDictionary::SCALE);
    }

    /**
     * Whether names stand on both sides of a separator ("Jean & Marie Dupont", "M. Dupont / Mme Martin"); the separators
     * between titles only ("M. et Mme") are not counted.
     *
     * @param list<string> $words
     * @param list<string> $keys
     */
    private static function hasSeveralPersons(array $words, array $keys): bool
    {
        foreach ($words as $index => $word) {
            if (!\in_array($word, ['&', '/'], true) && !\in_array($keys[$index], self::TITLE_JOINS, true)) {
                continue;
            }

            $isName = static fn (int $i): bool => !isset(self::TITLES[$keys[$i]]) && !\in_array($words[$i], [',', '&', '/'], true) && !\in_array($keys[$i], self::TITLE_JOINS, true);
            $before = array_filter(array_keys(\array_slice($words, 0, $index, true)), $isName);
            $after = array_filter(array_keys(\array_slice($words, $index + 1, null, true)), $isName);

            if ([] !== $before && [] !== $after) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $words
     * @param list<string> $keys
     *
     * @return array{string|null, list<string>, list<string>}
     */
    private function extractTitle(array $words, array $keys): array
    {
        $titles = [];
        $count = 0;

        while ($count < \count($words) - 1) {
            $key = $keys[$count];

            if (isset(self::TITLES[$key])) {
                $titles[] = self::TITLES[$key];
                ++$count;

                continue;
            }

            // "M. et Mme"
            if ([] !== $titles && (\in_array($keys[$count], self::TITLE_JOINS, true) || \in_array($words[$count], ['&', '/'], true)) && isset(self::TITLES[$keys[$count + 1]])) {
                $titles[] = 'et';
                ++$count;

                continue;
            }

            break;
        }

        return [[] === $titles ? null : implode(' ', $titles), \array_slice($words, $count), \array_slice($keys, $count)];
    }

    /**
     * @param list<string> $words
     * @param list<string> $keys
     *
     * @return array{string|null, list<string>, list<string>}
     */
    private function extractSuffix(array $words, array $keys): array
    {
        $last = \count($words) - 1;

        if ($last > 0 && isset(self::SUFFIXES[$keys[$last]])) {
            return [self::SUFFIXES[$keys[$last]], \array_slice($words, 0, $last), \array_slice($keys, 0, $last)];
        }

        return [null, $words, $keys];
    }

    /**
     * @param list<string> $firstWords
     * @param list<string> $lastWords
     */
    private function build(?string $title, array $firstWords, array $lastWords, ?string $suffix, ?string $gender, ?string $order, float $confidence, bool $inferGender = true): PersonName
    {
        $firstName = [] === $firstWords ? null : self::applyCase(implode(' ', $firstWords), $this->firstNameCase, false);
        $lastName = [] === $lastWords ? null : self::applyCase(implode(' ', $lastWords), $this->lastNameCase, true);

        if (null === $gender && $inferGender && $this->inferGenderFromFirstName && [] !== $firstWords) {
            [, , $women] = NameDictionary::lookup(NameDictionary::key($firstWords[0]));
            $gender = match (true) {
                null === $women => null,
                $women >= 90 => 'female',
                $women <= 10 => 'male',
                default => null,
            };
        }

        return new PersonName($title, $firstName, $lastName, $suffix, $gender, $order, round($confidence, 4));
    }

    private static function applyCase(string $name, NameCase $case, bool $surname): string
    {
        return match ($case) {
            NameCase::Keep => $name,
            NameCase::Upper => StringHelper::upper($name),
            NameCase::Proper => self::properCase($name, $surname),
        };
    }

    /**
     * "jean-pierre DE LA FONTAINE" gives "Jean-Pierre de La Fontaine"; "o'brien" gives "O'Brien"; "d'artagnan" gives
     * "d'Artagnan"; "MCDONALD" gives "McDonald".
     */
    private static function properCase(string $name, bool $surname): string
    {
        $words = explode(' ', StringHelper::lower($name));

        foreach ($words as $index => $word) {
            $key = NameDictionary::key($word);

            if ($surname && true === (self::PARTICLES[$key] ?? false) && $index < \count($words) - 1) {
                continue;
            }

            $word = (string) preg_replace_callback('/(^|[\-\'])(\p{Ll})/u', static fn (array $matches): string => $matches[1].StringHelper::upper($matches[2]), $word);

            if ($surname && str_starts_with($word, "D'")) {
                $word = 'd'.substr($word, 1);
            }

            if (1 === preg_match('/^Mc\p{Ll}/u', $word)) {
                $word = 'Mc'.StringHelper::capitalize(substr($word, 2));
            }

            $words[$index] = $word;
        }

        return implode(' ', $words);
    }

    private function reject(mixed $value, string $reason, ?OnInvalid $policy = null, ?float $confidence = null): mixed
    {
        return match ($policy ?? $this->onInvalid) {
            OnInvalid::Null => null,
            OnInvalid::Pass => $value,
            OnInvalid::Error => throw $this->invalid($value, 'invalid_person_name', sprintf('The value is not a person name (%s).', $reason), ['expected' => 'a person name', 'reason' => $reason, 'confidence' => $confidence]),
        };
    }
}
