<?php

declare(strict_types=1);

namespace JDZ\FontManager\Tests\Support;

use JDZ\FontManager\FontsDb;

/**
 * A FontsDb that also copies font files from local paths: the test providers serve
 * files from the temp folder, while FontsDb itself accepts https:// sources only.
 */
final class LocalFontsDb extends FontsDb
{
    protected function isAllowedSource(string $file): bool
    {
        return parent::isAllowedSource($file) || is_file($file);
    }
}
