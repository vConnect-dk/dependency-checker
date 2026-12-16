<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Domain\Package\Cache;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Vconnect\IntegrityChecker\Application\Filesystem\DirectoryRegistry;

class ChecksumCalculator
{
    private const string TOOL_ROOT = __DIR__ . '/../../../..';

    /**
     * @param string|null $toolVersion integrity-checker version fingerprint; computed from the tool when null
     */
    public function __construct(
        private ?string $toolVersion = null
    ) {
    }

    /**
     * Caches hold serialized objects of the tool, so they are valid only for the same installed vendor
     * packages and the same integrity-checker code (class shapes can change between versions).
     */
    public function getCheckSum(): string
    {
        $installedPackagesChecksum = hash_file('md5', DirectoryRegistry::getRoot() . 'vendor/composer/installed.php');

        return md5($installedPackagesChecksum . '|' . $this->getToolVersion());
    }

    /**
     * Version from the tool's composer.json plus the latest change time of its sources, so a development
     * checkout (same version, changed classes) gets a new fingerprint too.
     */
    private function getToolVersion(): string
    {
        if ($this->toolVersion === null) {
            $composerJson = json_decode((string) @file_get_contents(self::TOOL_ROOT . '/composer.json'), true);
            $this->toolVersion = ($composerJson['version'] ?? '') . '|' . $this->getSourcesChangeTime();
        }

        return $this->toolVersion;
    }

    private function getSourcesChangeTime(): int
    {
        $changeTime = 0;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(self::TOOL_ROOT . '/src', FilesystemIterator::SKIP_DOTS)
        );
        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $changeTime = max($changeTime, $file->getMTime());
        }

        return $changeTime;
    }
}
