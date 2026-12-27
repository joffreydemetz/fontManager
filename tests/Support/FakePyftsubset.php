<?php

declare(strict_types=1);

namespace JDZ\FontManager\Tests\Support;

/**
 * A stand-in for pyftsubset, first on the PATH until restore(): it logs what it is asked to
 * create and, once $works, writes "converted <ttf content>" there.
 */
final class FakePyftsubset
{
    private string $path;

    public function __construct(private readonly string $dir)
    {
        $this->path = (string) getenv('PATH');
        mkdir($dir);

        file_put_contents($dir . '/convert.php', <<<'PHP'
            <?php
            [, $ttf, $output] = $argv;
            $target = substr($output, strlen('--output-file='));
            file_put_contents(__DIR__ . '/log.txt', basename($target) . "\n", FILE_APPEND);
            if (!is_file(__DIR__ . '/works') || !is_file($ttf)) {
                exit(1);
            }
            file_put_contents($target, 'converted ' . file_get_contents($ttf));
            PHP);

        if ('\\' === \DIRECTORY_SEPARATOR) {
            file_put_contents($dir . '/pyftsubset.bat', "@echo off\r\n\"" . \PHP_BINARY . "\" \"" . $dir . "/convert.php\" %*\r\n");
        } else {
            file_put_contents($dir . '/pyftsubset', "#!/bin/sh\nexec '" . \PHP_BINARY . "' '" . $dir . "/convert.php' \"\$@\"\n");
            chmod($dir . '/pyftsubset', 0755);
        }

        putenv('PATH=' . $dir . \PATH_SEPARATOR . $this->path);
    }

    /** Whether the conversions succeed from now on (they fail until then). */
    public function works(bool $works = true): void
    {
        $works ? touch($this->dir . '/works') : @unlink($this->dir . '/works');
    }

    /** @return list<string> the files asked for since the last call */
    public function asked(): array
    {
        $log = $this->dir . '/log.txt';
        $asked = is_file($log) ? file($log, \FILE_IGNORE_NEW_LINES) : [];
        @unlink($log);

        return $asked ?: [];
    }

    public function restore(): void
    {
        putenv('PATH=' . $this->path);
    }
}
