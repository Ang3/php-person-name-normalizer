<?php

/*
 * This file is part of package ang3/php-person-name-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\PersonName;

/**
 * A normalized person name.
 */
final readonly class PersonName
{
    public function __construct(
        public ?string $title,
        public ?string $firstName,
        public ?string $lastName,
        public ?string $suffix,
        /**
         * "female" or "male", from the title, else (with $inferGenderFromFirstName) from the first name when it is given to
         * one sex at 90 % or more.
         */
        public ?string $gender,
        /**
         * The order read in the value: "first_last", "last_first", or null when it cannot be told (a single name).
         */
        public ?string $order,
        /**
         * Probability of the chosen reading among the possible ones, from 0 to 1.
         */
        public float $confidence,
    ) {
    }

    public function fullName(): ?string
    {
        $name = trim(sprintf('%s %s', $this->firstName ?? '', $this->lastName ?? ''));

        return '' === $name ? null : $name;
    }

    /**
     * @return array{title: string|null, first_name: string|null, last_name: string|null, suffix: string|null, gender: string|null, order: string|null, confidence: float}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'suffix' => $this->suffix,
            'gender' => $this->gender,
            'order' => $this->order,
            'confidence' => $this->confidence,
        ];
    }
}
