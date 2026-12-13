<?php

/*
 * This file is part of package ang3/php-person-name-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\PersonName;

/**
 * Case of a normalized name.
 */
enum NameCase: string
{
    /**
     * "Jean-Pierre", "de La Fontaine", "O'Brien".
     */
    case Proper = 'proper';

    /**
     * "JEAN-PIERRE".
     */
    case Upper = 'upper';

    /**
     * As written in the value.
     */
    case Keep = 'keep';
}
