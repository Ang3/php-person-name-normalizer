# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

PHP Person Name Normalizer (`ang3/php-person-name-normalizer`), namespace `Ang3\Component\Normalizer\PersonName\`: normalizers built on the core `ang3/php-normalizer` (sibling repository `../php-normalizer`, path repository in `composer.json` and volume in `compose.yaml` during development: replace it by the released version before publishing). Requires PHP >= 8.2.

Normalizer of person names: title, first name, last name and suffix, with name dictionaries.

## Language

- Always communicate with the user in French unless explicitly asked otherwise.
- Explanations, plans, reviews, summaries, questions and status updates must be written in French.
- All source code must remain in English.
- All identifiers, class names, method names, variable names, comments, PHPDoc and technical code documentation must remain in English.
- Keep literal command output, error messages and third-party messages in their original language when quoting them.
- Git commit messages must remain in English if a commit is explicitly requested.

## Commands

Run natively (composer deps are already vendored) or inside the Docker PHP container via `make bash`.

```bash
composer install              # install dependencies

bin/check-code                # static analysis: vendor/bin/phpstan analyse src (level: max, see phpstan.neon)
bin/fix-code                  # code style: vendor/bin/php-cs-fixer fix src, then tests
bin/test                      # vendor/bin/phpunit
```

All three scripts forward extra args (`"$@"`) to the underlying tool, e.g. `bin/check-code --no-progress` or `bin/test --filter=SomeTest`.

Tests live under `tests/` (PSR-4 `Ang3\Component\Normalizer\PersonName\Tests\`, mirroring `src/`'s structure), configured by `phpunit.xml.dist` (PHPUnit 11, via `symfony/test-pack`). `phpstan.neon`'s `paths` only cover `src/` — test code isn't statically analyzed.

Docker (optional, local dev environment): `make build`, `make up`, `make bash` (shell into the `php` container), `make down`, `make logs`.

CI (`.github/workflows/ci.yml`) runs on every push to `main` and every PR: `tests` (PHPUnit, matrix PHP 8.2/8.3/8.4), `static-analysis` (`bin/check-code`) and `code-style` (`bin/fix-code --dry-run --diff`), each as a separate job on PHP 8.2 unless matrixed.

## Rules

- A normalizer normalizes one value, with no context: it implements `NormalizerInterface` (usually by extending `AbstractNormalizer`), receives its parameters as named constructor arguments (enums for the closed choices, validated by the constructor), returns null for null and empty values, and throws a `NormalizationException` with a stable code, a `reason` and structured details.
- Normalizers are stateless (caches bounded by the configuration only): they normalize very large datasets with a constant memory footprint.
- Dirty values are the norm: Unicode spaces, invisible characters, typographic punctuation, broken encodings.
- Data which changes over time (countries, currencies, numbering plans...) comes from maintained libraries, never from tables copied in the code.
- The dictionaries are built from open data with aggregated frequencies only, their licenses and sources in NOTICE.
- Do not depend on the ETL engine: it depends on this package, through its generic adapter.
- Keep the cookbook in `docs/en/` and `docs/fr/` up to date, and record every user-facing change in `CHANGELOG.md`.
- Examples stay generic: no vocabulary from a consumer's business domain.

## Code style

- Prefer `readonly` classes/properties and constructor promotion, matching existing code.
- `.php-cs-fixer.dist.php` applies `@Symfony` rules plus a required license header on every file; run `bin/fix-code` rather than hand-formatting.
- `phpstan.neon` runs at `level: max` against `src/` only, with `treatPhpDocTypesAsCertain: false`.
- Stay compatible with PHP 8.2 (no typed class constants, readonly anonymous classes, property hooks...): the Docker image runs PHP 8.2.
- No new Composer dependency nor mandatory PHP extension.
- The library is not released yet: prefer a clean design over backward compatibility.
