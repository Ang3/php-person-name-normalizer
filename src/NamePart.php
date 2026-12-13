<?php

/*
 * This file is part of package ang3/php-person-name-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\PersonName;

/**
 * Result of the normalization.
 */
enum NamePart: string
{
    /**
     * An array: title, first_name, last_name, suffix, gender, order and confidence.
     */
    case All = 'all';

    /**
     * The PersonName object.
     */
    case Object = 'object';

    case FirstName = 'first_name';
    case LastName = 'last_name';
    case Title = 'title';
    case Gender = 'gender';

    /**
     * "Jean Dupont" (title and suffix excluded).
     */
    case FullName = 'full_name';
}
