<?php

/*
 * This file is part of package ang3/php-person-name-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\PersonName\Tests;

use Ang3\Component\Normalizer\Exception\InvalidParameterException;
use Ang3\Component\Normalizer\Exception\NormalizationException;
use Ang3\Component\Normalizer\OnInvalid;
use Ang3\Component\Normalizer\PersonName\NameCase;
use Ang3\Component\Normalizer\PersonName\NameDictionary;
use Ang3\Component\Normalizer\PersonName\NameOrder;
use Ang3\Component\Normalizer\PersonName\NamePart;
use Ang3\Component\Normalizer\PersonName\PersonName;
use Ang3\Component\Normalizer\PersonName\PersonNameNormalizer;
use PHPUnit\Framework\TestCase;

final class PersonNameNormalizerTest extends TestCase
{
    public function testTheWholeName(): void
    {
        self::assertSame([
            'title' => 'Mme',
            'first_name' => 'Marie-Claire',
            'last_name' => 'de La Fontaine',
            'suffix' => null,
            'gender' => 'female',
            'order' => 'first_last',
            'confidence' => 1.0,
        ], (new PersonNameNormalizer())->normalize("  Mme  marie-claire\u{00A0}DE LA FONTAINE "));
    }

    public function testTitlesAndSuffixes(): void
    {
        $normalizer = new PersonNameNormalizer();

        self::assertSame(['M. et Mme', null, 'Dupont'], self::parts($normalizer->normalize('M. et Mme DUPONT')));
        self::assertSame(['Dr', 'Karim', 'Benzema'], self::parts($normalizer->normalize('Dr. Karim Benzema')));
        self::assertSame('Jr', ($normalizer->normalize('John Smith Jr.') ?? [])['suffix'] ?? null);
        self::assertSame('male', ($normalizer->normalize('M. Dominique Martin') ?? [])['gender'] ?? null, 'The title gives the gender');
        $name = (new PersonNameNormalizer(inferGenderFromFirstName: true))->normalize('Dominique Martin');
        self::assertIsArray($name);
        self::assertNull($name['gender'], 'A first name given to both sexes gives none');
    }

    public function testParts(): void
    {
        self::assertSame('Jean', (new PersonNameNormalizer(part: NamePart::FirstName))->normalize('DUPONT Jean'));
        self::assertSame('Dupont', (new PersonNameNormalizer(part: NamePart::LastName))->normalize('DUPONT Jean'));
        self::assertSame('M.', (new PersonNameNormalizer(part: NamePart::Title))->normalize('M. DUPONT Jean'));
        self::assertNull((new PersonNameNormalizer(part: NamePart::Gender))->normalize('DUPONT Jean'), 'Not deduced from the first name by default');
        self::assertSame('male', (new PersonNameNormalizer(part: NamePart::Gender, inferGenderFromFirstName: true))->normalize('DUPONT Jean'));
        self::assertSame('female', (new PersonNameNormalizer(part: NamePart::Gender, inferGenderFromFirstName: true))->normalize('Marie Dupont'));
        self::assertSame('Jean Dupont', (new PersonNameNormalizer(part: NamePart::FullName))->normalize('M. DUPONT Jean'));
        self::assertInstanceOf(PersonName::class, (new PersonNameNormalizer(part: NamePart::Object))->normalize('Jean Dupont'));
    }

    public function testCases(): void
    {
        $upper = new PersonNameNormalizer(lastNameCase: NameCase::Upper);
        self::assertSame(['Jean-Pierre', 'DE LA FONTAINE'], \array_slice(self::parts($upper->normalize('jean-pierre de la fontaine')), 1));

        $keep = new PersonNameNormalizer(firstNameCase: NameCase::Keep, lastNameCase: NameCase::Keep);
        self::assertSame(['jean', 'DUPONT'], \array_slice(self::parts($keep->normalize('DUPONT jean')), 1));

        $proper = new PersonNameNormalizer();
        self::assertSame(["O'Brien", 'McDonald'], [
            (string) $proper->normalize("o'brien patrick")['last_name'],
            (string) $proper->normalize('RONALD MCDONALD')['last_name'],
        ]);
    }

    public function testOrder(): void
    {
        // Vietnamese order: the family name first, with a middle name
        self::assertSame(['Van Anh', 'Nguyen'], \array_slice(self::parts((new PersonNameNormalizer(order: NameOrder::LastFirst))->normalize('NGUYEN VAN ANH')), 1));
        self::assertSame(['Jean', 'Dupont'], \array_slice(self::parts((new PersonNameNormalizer(order: NameOrder::FirstLast))->normalize('jean dupont')), 1));
    }

    public function testAmbiguousNames(): void
    {
        // Both words are common first names and surnames
        $name = (new PersonNameNormalizer())->normalize('Laurent Bernard');
        self::assertIsArray($name);
        self::assertLessThan(0.8, $name['confidence']);

        self::assertNull((new PersonNameNormalizer(minConfidence: 0.8, onAmbiguous: OnInvalid::Null))->normalize('Laurent Bernard'));
        self::assertIsArray((new PersonNameNormalizer(minConfidence: 0.8, onAmbiguous: OnInvalid::Null))->normalize('Jean Dupont'));

        try {
            (new PersonNameNormalizer(minConfidence: 0.8, onAmbiguous: OnInvalid::Error))->normalize('Laurent Bernard');
            self::fail('An exception was expected.');
        } catch (NormalizationException $exception) {
            self::assertSame('ambiguous', $exception->reason());
            self::assertIsFloat($exception->details()['confidence']);
        }
    }

    public function testSingleNames(): void
    {
        $normalizer = new PersonNameNormalizer();

        self::assertSame([null, null, 'Dupont'], self::parts($normalizer->normalize('DUPONT')));
        self::assertSame([null, 'Yasmine', null], self::parts($normalizer->normalize('yasmine')));
        self::assertNull($normalizer->normalize("\u{200B} "));
        self::assertNull($normalizer->normalize(null));
    }

    public function testInvalidValues(): void
    {
        foreach (['SARL Dupont' => 'not_a_person', 'Cabinet Martin et associés' => 'not_a_person', 'M.' => 'no_name'] as $value => $reason) {
            try {
                (new PersonNameNormalizer())->normalize($value);
                self::fail(sprintf('"%s" was expected to be invalid.', $value));
            } catch (NormalizationException $exception) {
                self::assertSame('invalid_person_name', $exception->errorCode());
                self::assertSame($reason, $exception->reason());
            }
        }

        self::assertNull((new PersonNameNormalizer(onInvalid: OnInvalid::Null))->normalize('SARL Dupont'));
        self::assertIsArray((new PersonNameNormalizer(detectCompanies: false))->normalize('SARL Dupont'));
    }

    public function testFindingsOfTheReview(): void
    {
        $normalizer = new PersonNameNormalizer();
        $parts = static fn (string $value): array => \array_slice(self::parts($normalizer->normalize($value)), 1);

        self::assertSame(['Hélène', 'Martin'], $parts("H\xE9l\xE8ne Martin"), 'Windows-1252');
        self::assertSame(['Ben', 'Affleck'], $parts('Ben Affleck'));
        self::assertSame(['Al', 'Pacino'], $parts('Al Pacino'));
        self::assertSame(['Mohamed', 'Ben Ali'], $parts('BEN ALI Mohamed'));
        // A person, not a company: both words are first names, the order stays a guess
        self::assertEqualsCanonicalizing(['Earl', 'Thomas'], $parts('Earl Thomas'));
        self::assertSame(['Jean', 'Dupont'], $parts('Jean - Dupont'));
        self::assertSame(['Jean', 'Dupont'], $parts("'Jean Dupont'"));
        self::assertSame(['Jean', 'Dupont'], $parts('Jean.Dupont'));
        self::assertSame(['J.', 'Dupont'], $parts('DUPONT J.'));
        self::assertSame(['Jp', 'Dupont'], $parts('JP Dupont'));
        self::assertSame("d'Ornano", $parts("jean d'ornano")[1]);

        $name = $normalizer->normalize('Dupont, M. Jean');
        self::assertIsArray($name);
        self::assertSame(['M.', 'Jean', 'Dupont', 'male'], [$name['title'], $name['first_name'], $name['last_name'], $name['gender']]);

        $name = $normalizer->normalize('Dupont Jr, Jean');
        self::assertIsArray($name);
        self::assertSame(['Jean', 'Dupont', 'Jr'], [$name['first_name'], $name['last_name'], $name['suffix']]);

        $name = $normalizer->normalize('M. et Mme Jean Dupont');
        self::assertIsArray($name);
        self::assertNull($name['gender'], 'A couple has no single gender');

        foreach (['Dupont & Martin, Jean', 'M. Dupont / Mme Martin', 'Jean et Marie Dupont'] as $value) {
            try {
                $normalizer->normalize($value);
                self::fail(sprintf('"%s" was expected to be rejected.', $value));
            } catch (NormalizationException $exception) {
                self::assertSame('several_persons', $exception->reason(), $value);
            }
        }
    }

    public function testInvalidParameters(): void
    {
        $this->expectException(InvalidParameterException::class);

        new PersonNameNormalizer(minConfidence: 1.5);
    }

    public function testDictionary(): void
    {
        [$first, $last, $women] = NameDictionary::lookup(NameDictionary::key('Marie'));
        self::assertGreaterThan($last, $first);
        self::assertGreaterThanOrEqual(90, $women);

        [$first, $last, $women] = NameDictionary::lookup(NameDictionary::key('Dupont'));
        self::assertSame(0, $first);
        self::assertGreaterThan(0, $last);
        self::assertNull($women);

        self::assertSame([0, 0, null], NameDictionary::lookup('NOT A NAME'));
    }

    #[\PHPUnit\Framework\Attributes\Group('performance')]
    public function testPerformance(): void
    {
        $normalizer = new PersonNameNormalizer();
        $start = microtime(true);

        for ($i = 0; $i < 10_000; ++$i) {
            $normalizer->normalize('M. DUPONT Jean-Pierre');
        }

        // About 10 µs per name: millions of rows stay fast
        self::assertLessThan(2.0, microtime(true) - $start);
    }

    /**
     * @return array{string|null, string|null, string|null}
     */
    private static function parts(mixed $name): array
    {
        \assert(\is_array($name));

        return [$name['title'] ?? null, $name['first_name'] ?? null, $name['last_name'] ?? null];
    }
}
