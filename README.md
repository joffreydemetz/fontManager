# JDZ Fonts Manager
Utility to manage a local web fonts database

## Description

`FontsDb` keeps a folder of web fonts indexed by YAML files. It fetches font
families from remote providers (Google Fonts, google-webfonts-helper), copies the
TTF files of the variants you ask for, converts them to WOFF / WOFF2 subsetted to
the requested character sets, and gives back each variant's properties and file
paths so you can write the `@font-face` rules. Fonts you drop into the folder
yourself (local fonts) are indexed the same way.

## Installation

```bash
composer require jdz/fontmanager
```

## Requirements

- PHP 8.5 or higher (tested on 8.5 and 8.6); on PHP 8.2 to 8.4, use the 2.2 line (`^2.2`)
- `ext-curl` (fetching font lists and files from the providers)
- `symfony/yaml` ^7.4.23
- `symfony/filesystem` ^7.4.23
- Python with *fonttools* — the WOFF / WOFF2 conversion shells out to `pyftsubset`, which must be on the `PATH`:

```bash
pip install fonttools[woff]
```

Optional: `symfony/dotenv` to load `GOOGLE_FONTS_API_KEY` from a `.env` file (see `.env.dist`).

## Usage

```php
use JDZ\FontManager\FontsDb;
use JDZ\FontManager\Providers\GooglefontsProvider;
use JDZ\FontManager\Providers\MrandtlfProvider;
use JDZ\FontManager\Exceptions\FontException;

$fontsDb = new FontsDb(__DIR__ . '/fonts', ['ttf', 'woff2', 'woff']);

$fontsDb
    ->addProvider(new MrandtlfProvider())
    ->addProvider(new GooglefontsProvider()) // API key from $_ENV['GOOGLE_FONTS_API_KEY'], or pass it
    ->load()                                  // index the local folder (it must exist)
    ->loadDistantFonts();                     // add the provider catalogs (needed before install())

$subsets = ['latin', 'latin-ext'];

try {
    $fontsDb->install('Roboto', 300, null, $subsets);
    $fontsDb->install('Montserrat/700italic@latin,latin-ext');
} catch (FontException $e) {
    echo $e->getFontError();
}

$font = $fontsDb->get('Roboto', 'light', null, $subsets);
// a FontFace: id, family, style, weight, display, version, local,
//             files => ['ttf' => '…', 'woff2' => '…', 'woff' => '…']
// or false when the variant is not installed
```

A full walk-through (check, install, get, with and without the provider catalogs)
is in [examples/example.php](examples/example.php).

### Querying a font

Every query method takes `(string $family, string|int|null $weight = null, ?string $style = null, ?array $subsets = null)`:

- `$weight` — `100`…`900`, or `extralight` (200), `light` (300), `bold` (700), `extrabold` (800), `regular`; a `…italic` suffix sets the style (`'700italic'`).
- The same query can be packed into the family string: `'Family/variant@subset1,subset2'` (`'Roboto/regular@latin'`, `'Montserrat/700italic@latin,latin-ext'`).

## API

### `JDZ\FontManager\FontsDb`

| Method | Description |
|---|---|
| `__construct(string $fontsPath, array $formats = ['ttf', 'woff2', 'woff'])` | The fonts folder and the formats every installed variant must have |
| `addProvider(ProviderInterface $provider): self` | Register a remote font provider |
| `load(bool $prefetch = false): self` | Index `fonts.yml` and the font folders, creating the missing WOFF / WOFF2; `true` also loads the provider catalogs and saves |
| `loadDistantFonts(bool $save = false): self` | Load the provider catalogs (once) |
| `isAvailable(...): bool` | The font is known, the variant and subsets exist |
| `isInstalled(...): bool` | Available, and its files are present in every format |
| `check(...): void` | Same as `isInstalled()`, but throws a `FontException` subclass saying what is missing |
| `install(...): void` | Create the formats a variant lacks when its TTF is there; otherwise download its files from the first provider that has it (`https://` only), generate the missing formats, save the index |
| `has(...): bool` / `get(...): FontFace\|false` | Whether an installed variant exists / its data and file paths |
| `save(): void` | Write the YAML index files (also called on destruct; a failed save there is a warning) |

Only `load()` and `install()` run `pyftsubset`; every other method just looks at the files.

`install()` copies a font file only from an `https://` location: a provider answer that names a
local path, `file://` or `http://` throws a `FontException` before anything is copied. Files and
indexes are written `0644`. Provider requests time out after 5 s to connect and 30 s in all.

### Providers (`JDZ\FontManager\Providers\`)

| Class | Source |
|---|---|
| `GooglefontsProvider(?string $googleFontsApiKey = null)` | Google Fonts Developer API (`https://www.googleapis.com/webfonts/v1/webfonts`); without an argument the key is read from `$_ENV['GOOGLE_FONTS_API_KEY']` |
| `MrandtlfProvider` | google-webfonts-helper API (`https://gwfh.mranftl.com/api/fonts`) |
| `Provider` | Abstract base: implement `fetchList(): array` and `fetchInfos(string $id, string $family): object\|false` to add a source; `list()` and `infos()` turn what they return into `ProviderFont` and `ProviderVariant` objects |

### Exceptions (`JDZ\FontManager\Exceptions\`)

`FontException` (with `getFontError()`), `FontNotAvailableException` (unknown
family), `VariantNotAvailableException` (unknown variant; lists the available ones).

## Folder layout

```
fonts/
├── fonts.yml                     # index of the installed fonts
└── roboto/
    ├── font.yml                  # family: id, family, version, category, …
    └── 300/
        ├── font.yml              # variant: id, family, style, weight, display
        ├── roboto-300.ttf
        ├── roboto-300.woff2
        └── roboto-300.woff
```

A local font is a folder laid out the same way by hand (`local: true` in its
`font.yml`, a TTF in each variant folder); the missing WOFF / WOFF2 files are
generated when the folder is loaded. Local fonts are never installed from a provider.

## Tests

```bash
composer test
```

## Changelog

See [CHANGELOG.md](CHANGELOG.md); [UPGRADE.md](UPGRADE.md) shows how to move from 2.x to 3.0.0.

## License

This project is licensed under the MIT License. See the LICENSE file for details.

## Author

(c) Joffrey Demetz <joffrey.demetz@gmail.com>
