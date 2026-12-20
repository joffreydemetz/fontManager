# Upgrade Guide

## From 2.x to 3.0.0

3.0.0 requires **PHP 8.5**. Until you move, stay on `^2.2`: 2.2.0 runs on PHP 8.2 to 8.6 without a
deprecation and keeps receiving fixes on the `2.2` branch.

### Requirements

- `"php": ">=8.5"`; the test suite moves to PHPUnit 13.

### Strict types

Every file in `src/` declares `strict_types=1`. Your own calls are not affected: strict mode follows
the file that makes the call. The YAML indexes are affected: a hand-written `font.yml` must quote
`version` and `lastModified` (an unquoted `2024-03-12` is read as a timestamp, an unquoted `2` as an
integer, and neither fits a string property any more). The files `save()` writes are quoted already.

### Changed

- **Fluent setters**: `FontException::setDistantLoaded()`, `FontException::setFontData()` and
  `VariantNotAvailableException::setAvailableVariants()` declare `: static`. A subclass that
  overrides one of them must declare it too. `setFontData()` takes the weight as
  `string|int|null`, the type of the property it fills.
- **Queries have no side effect**: `has()`, `isInstalled()`, `check()` and `get()` only look. In 2.x
  they create a missing WOFF / WOFF2 with `pyftsubset` on the way; in 3.0.0 that is a step of its
  own, run by `install()` and `load()`. Code that relied on a query to convert must call that step.
- **Typed results**: the providers and `FontsDb::get()` return value objects instead of `stdClass`
  bags. Reading their properties stays the same; code that adds properties to them or tests
  `instanceof \stdClass` must change.

### Removed

- `Provider::getFont()` (protected, deprecated in 2.2.0): nothing called it.
