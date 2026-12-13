<?php

/*
 * This file is part of package ang3/php-person-name-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\PersonName\Tests;

use Ang3\Component\Normalizer\PersonName\PersonNameNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * Measures the accuracy on a corpus annotated by hand (tests/Fixtures/corpus.csv), published in the README.
 */
final class CorpusTest extends TestCase
{
    public const MIN_ACCURACY = 0.95;

    public function testAccuracy(): void
    {
        $normalizer = new PersonNameNormalizer();
        $file = new \SplFileObject(__DIR__.'/Fixtures/corpus.csv');
        $file->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY | \SplFileObject::READ_AHEAD);
        $file->setCsvControl(';', '"', '');
        $total = 0;
        $errors = [];

        foreach ($file as $index => $row) {
            if (0 === $index || !\is_array($row) || 3 !== \count($row)) {
                continue;
            }

            [$input, $first, $last] = array_map('strval', $row);
            $name = $normalizer->normalize($input);
            \assert(\is_array($name));
            ++$total;

            if ($name['first_name'] !== $first || $name['last_name'] !== $last) {
                $errors[] = sprintf('%s: "%s" / "%s" instead of "%s" / "%s"', $input, $name['first_name'], $name['last_name'], $first, $last);
            }
        }

        $accuracy = ($total - \count($errors)) / $total;
        fwrite(\STDERR, sprintf("\nAccuracy: %.1f %% on %d names.\n%s", 100 * $accuracy, $total, implode('', array_map(static fn (string $error): string => '  - '.$error."\n", $errors))));

        self::assertGreaterThanOrEqual(self::MIN_ACCURACY, $accuracy);
    }
}
