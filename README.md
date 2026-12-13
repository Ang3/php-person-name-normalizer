PHP Person Name Normalizer
==========================

[![CI](https://github.com/Ang3/php-person-name-normalizer/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Ang3/php-person-name-normalizer/actions/workflows/ci.yml)
[![PHP Version Require](https://poser.pugx.org/ang3/php-person-name-normalizer/require/php)](https://packagist.org/packages/ang3/php-person-name-normalizer)
[![Latest Stable Version](https://poser.pugx.org/ang3/php-person-name-normalizer/v/stable)](https://packagist.org/packages/ang3/php-person-name-normalizer)
[![Latest Unstable Version](https://poser.pugx.org/ang3/php-person-name-normalizer/v/unstable)](https://packagist.org/packages/ang3/php-person-name-normalizer)
[![Total Downloads](https://poser.pugx.org/ang3/php-person-name-normalizer/downloads)](https://packagist.org/packages/ang3/php-person-name-normalizer)
[![License](https://poser.pugx.org/ang3/php-person-name-normalizer/license)](https://packagist.org/packages/ang3/php-person-name-normalizer)

A [normalizer](https://github.com/Ang3/php-normalizer) splitting **person names** into title, first name(s), last name
and suffix — "M. DUPONT Jean-Pierre", "jean pierre de la fontaine", "Dupont, Marie", "Mohamed Ben Ali" — with
dictionaries of first names and surnames built from open data, and a **confidence** for each reading.

- **Both orders**: "Prénom NOM" and "NOM Prénom", decided per value.
- **Names which can be first names and surnames** ("Martin Thomas", "Laurent Bernard"): the frequencies decide, and the
  confidence tells how sure the reading is.
- **Particles** ("de la", "van der", "Ben", "El"...), compound names, initials, titles ("M. et Mme"), suffixes, companies.
- **Proper case**: "Jean-Pierre de La Fontaine", "O'Brien", "McDonald".
- **Fast and light**: about 40 µs per name on one core, a dictionary of 48 000 names loaded once (4 MB, shared by opcache).

Accuracy: **99.1 %** on a corpus of 110 names annotated by hand (`tests/Fixtures/corpus.csv`: French, English, Maghrebi,
West African, Spanish, Italian, German, Dutch names, in both orders and all cases). The corpus was written along with the
normalizer: it is a regression test, not an independent benchmark.

Installation
------------

```bash
composer require ang3/php-person-name-normalizer
```

Requires PHP >= 8.2. The `intl` extension improves the removal of the accents.

Usage
-----

```php
use Ang3\Component\Normalizer\PersonName\PersonNameNormalizer;

(new PersonNameNormalizer())->normalize('M. DUPONT jean-pierre');
// ['title' => 'M.', 'first_name' => 'Jean-Pierre', 'last_name' => 'Dupont', 'suffix' => null,
//  'gender' => 'male', 'order' => 'last_first', 'confidence' => 1.0]
```

In a pipeline of the [PHP ETL Engine](https://github.com/Ang3/php-etl-engine), register it with
`ang3/php-etl-normalizer-transformer`, e.g. one field per part:
`new ComponentMetadata('person_name', ['part' => 'last_name'])`.

Documentation
-------------

  * 🇬🇧 [English](docs/en/index.md)
  * 🇫🇷 [Français](docs/fr/index.md)

Data
----

The dictionary holds aggregated frequencies computed from INSEE (Licence Ouverte 2.0) and U.S. Census Bureau (public
domain) data: see [NOTICE](NOTICE). Rebuild it with `php resources/build/build-dictionary.php` (needs ext-intl and
ext-zip, and a network access).
