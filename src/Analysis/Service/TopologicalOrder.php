<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Analysis\Service;

use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Dependency;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\ScannerPool;
use Vconnect\IntegrityChecker\Analysis\Service\TopologicalOrder\Graph;
use Vconnect\IntegrityChecker\Analysis\Service\TopologicalOrder\Kahn;
use Vconnect\IntegrityChecker\Application\Filesystem\DirectoryRegistry;
use Vconnect\IntegrityChecker\Domain\Package;
use Vconnect\IntegrityChecker\Domain\Package\Cache\ChecksumCalculator;

class TopologicalOrder implements AnalyzerInterface
{
    /**
     * The graph also covers app/code, which the checksum does not track, so it expires after this many seconds.
     */
    private const CACHE_LIFETIME = 300;

    public function __construct(
        private readonly ScannerPool $scanners,
        private readonly ChecksumCalculator $checksumCalculator,
        private readonly array       $whiteList = [],
        private readonly array       $notMagentoExtensions = [],
        private readonly ?string     $explain = null,
        private readonly bool        $useCache = true
    ) {
    }

    /**
     * @param Package[] $packages
     */
    public function analyse(iterable $packages): iterable
    {
        $kahn = new Kahn($this->getGraph($packages), $this->whiteList, $this->notMagentoExtensions);
        $kahn->processGraph();

        if ($this->explain) {
            return $kahn->explain($this->explain);
        }
        return $kahn->getOrderedPackagesToRemove();
    }

    /**
     * The graph is cached per vendor packages and tool version (same checksum as the packages cache) and
     * for CACHE_LIFETIME seconds at most.
     */
    private function getGraph(iterable $packages): Graph
    {
        if (!$this->useCache) {
            return $this->createGraph($packages);
        }

        $cacheDir = DirectoryRegistry::getRoot() . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'cache'
            . DIRECTORY_SEPARATOR . 'integrity-checker' . DIRECTORY_SEPARATOR;
        $cache = $cacheDir . 'graph-' . $this->checksumCalculator->getCheckSum() . '.srz';

        foreach (glob($cacheDir . 'graph-*.srz') ?: [] as $cacheFile) {
            if ($cacheFile !== $cache || time() - filemtime($cacheFile) > self::CACHE_LIFETIME) {
                unlink($cacheFile);
            }
        }

        if (is_file($cache)) {
            return unserialize(file_get_contents($cache));
        }

        $graph = $this->createGraph($packages);
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0777, true);
        }
        file_put_contents($cache, serialize($graph));

        return $graph;
    }

    private function createGraph(iterable $packages): Graph
    {
        $graph = new Graph();

        /** @var Package $package */
        foreach ($packages as $package) {
            $dependencyModel = new Dependency();

            foreach ($this->scanners as $scanner) {
                $dependencyModel->mergeDependencies($scanner->lookupDependencies($package));
            }

            $dependencies = $dependencyModel->getHardDependencies();
            $dependencies = array_unique(
                array_merge(
                    $dependencies,
                    //$package->getComposerRequirePackages(false),
                    $package->getComposerReplacePackages()
                )
            );

            $graph->addDependencies($package->getName(), $dependencies);
        }

        return $graph;
    }
}
