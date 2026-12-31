<?php

declare(strict_types=1);

namespace Survos\BakuBundle;

use Survos\Baku\BakuSocket;

/**
 * Where things go. Baku resolves a relative path against the daemon's directory, not the app's, so every path this
 * app hands Baku is absolute and lands under output_dir, in a directory that exists.
 */
final readonly class BakuPaths
{
    public function __construct(private ?string $home, private ?string $runtime, private string $outputDir)
    {
    }

    public function runtimeDir(): string
    {
        return $this->runtime ?? (null === $this->home ? BakuSocket::defaultRuntime() : $this->home.'/runtime');
    }

    public function socket(): BakuSocket
    {
        return new BakuSocket($this->runtimeDir());
    }

    public function outputDir(): string
    {
        return rtrim($this->outputDir, '/');
    }

    /**
     * An absolute path under output_dir for $relative (such as "camera/s01/purse-24.png"), with its directory made.
     * Refuses absolute paths and any ".." segment, so a request can't write outside output_dir.
     */
    public function output(string $relative): string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        if ('' === $relative || \in_array('..', explode('/', $relative), true)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a path under the Baku output directory.', $relative));
        }
        $path = $this->outputDir().'/'.$relative;
        $dir = \dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Can't create $dir.");
        }

        return $path;
    }
}
