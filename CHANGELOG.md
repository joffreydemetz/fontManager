# Changelog

All notable changes to `jdz/fontmanager`. Versions follow [semantic versioning](https://semver.org/).

## 3.0.0 — 2026-12-27

PHP >= 8.5, tested on 8.5 and 8.6. The font folder does not change. The 2.2 line stays open for fixes on
PHP 8.2 to 8.4. How to move: [UPGRADE.md](UPGRADE.md).

### Fixed

- `install()` failed for every new font whose provider only has the TTF (Google Fonts): the conversion
  looked for the file in the wrong folder.

### Changed

- `has()`, `isInstalled()`, `check()` and `get()` only look. They ran `pyftsubset` when a WOFF or WOFF2 was
  missing; `load()` and `install()` still do.
- `install()` creates the missing formats of a variant that has its TTF without asking a provider.
- `FontsDb::get()` returns a `FontFace`, the providers `ProviderFont` and `ProviderVariant`: read-only
  objects with the same properties as the `stdClass` ones.
- `FontVariant::check()` takes the formats only; the conversion is `FontVariant::convert()`.
- `addProvider()` takes any `ProviderInterface`.
- The fluent setters of the exceptions declare `: static`; `setFontData()` takes the weight as an int too.
- `declare(strict_types=1)` in every file.

### Removed

- `Provider::getFont()`.

### Tests

- PHPUnit 13.

## 2.2.1 — 2026-12-27

- **Fixed**: `install()` failed for every new font whose provider only has the TTF (Google Fonts): the conversion looked for the file in the wrong folder.

## 2.2.0 — 2026-12-20

PHP 8.2 to 8.6 compatibility; still `php >=8.2`. Read [UPGRADE.md](UPGRADE.md) for what 3.0.0 changes.

- **Security**: `install()` copies a font file only from an `https://` location. A provider answer that names a local path, `file://` or `http://` throws a `FontException` before anything is copied. A subclass can widen the rule in the protected `FontsDb::isAllowedSource()`.
- **Security**: the Google Fonts API key is URL-encoded, and the `Referer` sent with the catalog request is the API URL without the key (the key travelled in the header too).
- Provider requests time out: 5 s to connect, 30 s in all (`Provider::CONNECT_TIMEOUT`, `Provider::TIMEOUT`). An unreachable provider used to hang the installer. Every request now has the same options (certificate checked, redirects followed), through the new protected `Provider::curlOptions()` and `Provider::fetch()`.
- Font files and YAML indexes are written `0644` (`FontsDb::FILE_MODE`); they were `0755`, marked executable.
- `MrandtlfProvider`: a catalog answer that is not a JSON list throws, as Google's does (it gave an empty catalog without a word); the font id is URL-encoded in the request.
- **Fixed**: a subset the font does not have throws a `FontException`, as `FontsDb::check()` documents (it was a plain `\Exception`).
- **Fixed**: a failed save when a `FontsDb` is destroyed (a read-only folder) is an `E_USER_WARNING`; it was an exception out of the destructor, a fatal error at shutdown.
- **Fixed**: `Provider::getFont()` stores a font the first time it sees its id (the test was inverted, so a new id failed with a `TypeError`). Nothing calls it: it is deprecated and 3.0.0 removes it.
- `install()` no longer passes the formats to `ProviderInterface::infos()`, which takes two arguments.
- Requires `symfony/yaml` and `symfony/filesystem` `^7.4.23`, the releases with the fixes for CVE-2026-123792 and CVE-2026-135803. Neither could be reached from this package.
- Docblocks on every method. README: the queries that create missing WOFF / WOFF2 files with `pyftsubset`, the `https://` rule. The example runs without a `.env`.
- Development: tests fail on any PHP deprecation; run on PHP 8.2 to 8.6.

## 2.1.3 — 2026-10-11

- `extralight` is weight 200 and `extrabold` 800, the CSS names (they read as 100 / 900).
- The YAML inline level reaches `Yaml::dump()` (it went to `dumpFile()`, which ignored it): the lists of `fonts.yml` and the `font.yml` files nest as blocks. Regenerate them once.
- The Google Fonts API key is masked in the error messages.

## 2.1.2 — 2026-10-10

- `FontsDb` saves on destruct only once `load()` succeeded (an index never loaded, or whose load failed, was rewritten as an empty `fonts.yml`).
- A failed woff/woff2 conversion leaves the format missing and the variant not installed (it was recorded anyway).
- Subset unicode ranges are joined with `, ` and cyrillic has its `U+`; no subset keeps every glyph; `pyftsubset` arguments are shell-quoted.
- A variant without weight is `regular`; a variant `font.yml` without `id` loads.
- `install()` refuses a subset the font does not have.
- A Google Fonts API error fails the font list instead of giving an empty catalog.

## 2.1.1 — 2026-10-04

- `install()` on a font unknown locally loads the provider catalogs itself and throws `FontNotAvailableException` instead of failing on an undefined key.
- The unused `tecnickcom/tc-lib-pdf-font` requirement is dropped.

## 2.1.0 — 2026-09-09

- The example uses a generic custom font name.

## 2.0.2 — 2026-04-09

- Test coverage configuration.

## 2.0.1 — 2026-04-09

- PHPUnit 11.

## 2.0.0 — 2026-01-19

- PHP >= 8.2, Symfony ^7.4, `ext-curl` declared; return types throughout.
- `FontsDb::loadDistantFonts()`.
- The `GooglefontsProvider` API key is optional: it falls back to `GOOGLE_FONTS_API_KEY` (`symfony/dotenv` suggested).
- `Provider::fecthInfos()` is renamed `fetchInfos()` and made abstract, with `fetchList()`.
- Test suite.

## 1.0.1 – 1.0.6 — 2025-01-29 to 2025-07-01

- The 1.x line; see the tags.
