# Upgrade Guide

## From 2.x to 3.0.0

3.0.0 requires **PHP 8.5** and runs on 8.6. The font folder and its YAML files do not change. On PHP 8.2 to
8.4, stay on the 2.2 line (`^2.2`): it still gets fixes.

Code that calls `load()`, `install()`, `has()` and `get()`, and reads the properties of what `get()` returns,
has nothing to change.

### The queries only look

`has()`, `isInstalled()`, `check()` and `get()` no longer create a missing WOFF or WOFF2. `load()` does it for
every variant it finds, and `install()` for the one you ask for. Call `install()` for a TTF that you add to
the folder after `load()`, or load again.

### Typed results

| 2.x | 3.0.0 |
|---|---|
| `FontsDb::get()`, `Font::toFont()`, `FontVariant::toFont()`: `stdClass` | `FontFace` |
| `Provider::list()`: `stdClass` objects | `ProviderFont` objects |
| `Provider::infos()`: `stdClass`, its `fontVariants` too | `ProviderFont`, its `fontVariants` `ProviderVariant` objects |

The properties have the same names. The objects are read-only: copy the values to change them. A list that a
provider does not give is an empty array; the property was missing.

### If you call or extend the classes

- `FontVariant::check($fontId, $formats, $subsets)` is `check($formats)`, and only looks. To convert, call
  `convert($fontId, $formats, $subsets)` first.
- **A provider of your own**: `fetchList()` and `fetchInfos()` still return raw objects. `infos()` returns a
  `ProviderFont|false`, `formatFont()` a `ProviderFont` and `formatFontVariant()` a `ProviderVariant`: give it
  the files in the `files` entry.
- **Exceptions**: `setDistantLoaded()`, `setFontData()` and `setAvailableVariants()` declare `: static`. A
  subclass that overrides one must declare it too.
- `Provider::getFont()` (deprecated since 2.2.0) is gone: nothing called it.

### Also in 3.0.0

- `declare(strict_types=1)` in every file. It applies to the package's own code: how your code calls it
  does not change, and an unquoted number in a `font.yml` (`version: 2`) is still read.
- PHPUnit 13 for the package's own tests.
