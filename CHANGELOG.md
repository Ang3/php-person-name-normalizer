# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Until 1.0, minor versions may contain breaking changes.

## [0.2.0] - 2026-12-14

### Changed

- The gender comes from the title only by default: it is deduced from the first name (given to one sex at 90 % or more)
  with the new `$inferGenderFromFirstName` parameter only, the first name being no proof of it.

- Compatible with `ang3/php-normalizer` 0.2.
- The documentation presents the normalizer as a standalone library, without reference to any consumer.

## [0.1.0] - 2026-12-14

First release: `PersonNameNormalizer` (title, first names, last name, suffix, gender, order and confidence), with
dictionaries of 48 000 first names and surnames built from INSEE and U.S. Census open data (aggregated frequencies, see
NOTICE).

[0.2.0]: https://github.com/Ang3/php-person-name-normalizer/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/Ang3/php-person-name-normalizer/releases/tag/v0.1.0
