# Person name normalizer

> 🇫🇷 [Version française](../fr/index.md)

`PersonNameNormalizer` splits a person name into title, first name(s), last name and suffix.

## How it reads a name

1. The value is cleaned (encoding read as Windows-1252 when invalid, Unicode spaces, typographic punctuation, stray
   punctuation around the words, other characters); a dot between two names separates them (`Jean.Dupont`).
2. A company is rejected ("SARL Dupont", "Cabinet Martin"): `not_a_person`; so are several persons ("Jean & Marie
   Dupont", "M. Dupont / Mme Martin"): `several_persons`.
3. The titles at the start ("M.", "Mme", "Dr", "M. et Mme") and a suffix at the end ("Jr", "III", "fils") are extracted.
4. A comma separates the last name from the first names: "DUPONT, Jean", "Dupont Jr, M. Jean".
5. Otherwise, every split of the words is scored — first names then last name, and last name then first names — with:
   - the frequencies of each word as a first name and as a surname (dictionaries of 48 000 names);
   - the case: a word in upper case in a mixed case value ("DUPONT Jean") is a surname;
   - the particles ("de", "du", "van", "von", "di", "dos", "Le", "Ben", "El", "Ould"...), which start a surname — except
     a particle starting the value which is also a common first name ("Ben Affleck", "Al Pacino");
   - a penalty for compound surnames without dash, which are rarer than several first names.
6. The best split wins; its **confidence** is its probability among all the splits.

A single word is a surname unless it is clearly a first name ("Yasmine"). An initial ("J.") is a first name.

## Parameters

| Parameter          | Type        | Default  | Description                                                                         |
|--------------------|-------------|----------|-------------------------------------------------------------------------------------|
| `$part`            | `NamePart`  | `All`    | Result, see below.                                                                  |
| `$order`           | `NameOrder` | `Auto`   | `Auto` (per value), `FirstLast` ("Jean Dupont") or `LastFirst` ("Dupont Jean").     |
| `$firstNameCase`   | `NameCase`  | `Proper` | `Proper` ("Jean-Pierre"), `Upper` or `Keep` (as written).                           |
| `$lastNameCase`    | `NameCase`  | `Proper` | `Proper` ("de La Fontaine", "O'Brien", "McDonald"), `Upper` or `Keep`.              |
| `$minConfidence`   | `float`     | `0.0`    | Below it, the reading is ambiguous.                                                 |
| `$onAmbiguous`     | `OnInvalid` | `Pass`   | Ambiguous reading: `Pass` (keep the best one), `Null` or `Error`.                   |
| `$detectCompanies` | `bool`      | `true`   | Reject the names of companies.                                                      |
| `$inferGenderFromFirstName` | `bool` | `false` | Without title, deduce the gender from a first name given to one sex at 90 % or more. |
| `$onInvalid`       | `OnInvalid` | `Error`  | Not a person name: `Error`, `Null` or `Pass` (the value unchanged).                 |

| `$part` (`NamePart`)      | Result                                                                                |
|---------------------------|---------------------------------------------------------------------------------------|
| `All` (`all`)             | `['title', 'first_name', 'last_name', 'suffix', 'gender', 'order', 'confidence']`     |
| `Object` (`object`)       | A `PersonName`                                                                        |
| `FirstName`, `LastName`, `Title`, `Gender` | One part                                                             |
| `FullName` (`full_name`)  | "Jean Dupont"                                                                         |

`gender` comes from the title (`Mme`, `M.`). A first name is no proof of the gender, which is a personal data: it is
deduced from the first name, as a statistic (first name given to one sex at 90 % or more), only with
`$inferGenderFromFirstName`.

## Ambiguous names

When every word can be a first name and a surname ("Laurent Bernard"), the frequencies decide but the confidence is
low (here 0.62). To review such names rather than guess, set a threshold:

```php
new PersonNameNormalizer(minConfidence: 0.8, onAmbiguous: OnInvalid::Error);
```

When a file follows a known order, give it: `order: NameOrder::LastFirst`. It is also the way to read the names written
family name first with middle names, such as Vietnamese names ("NGUYEN Van Anh"), where "Van" is not a particle.

## Errors

`invalid_person_name`, with the `reason`: `not_a_person`, `several_persons`, `no_name` (titles only) or `ambiguous` (with
the `confidence`).

## Dictionary

`NameDictionary::lookup(NameDictionary::key('Marie'))` gives the frequencies of a name as a first name and as a surname
(per 100 million) and the share of women among the people with this first name. See [NOTICE](../../NOTICE) for the
sources and their licenses.
