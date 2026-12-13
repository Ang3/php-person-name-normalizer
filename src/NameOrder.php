<?php

/*
 * This file is part of package ang3/php-person-name-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\PersonName;

/**
 * Order of the first names and the surname in the values.
 */
enum NameOrder: string
{
    /**
     * Decided for each value, from the dictionaries and the case ("DUPONT Jean").
     */
    case Auto = 'auto';

    /**
     * "Jean Dupont".
     */
    case FirstLast = 'first_last';

    /**
     * "Dupont Jean".
     */
    case LastFirst = 'last_first';
}
