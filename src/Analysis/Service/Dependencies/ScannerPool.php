<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Analysis\Service\Dependencies;

use Traversable;
use Vconnect\IntegrityChecker\Application\Framework\Events\Manager;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\DependenciesScannerInterface;
use Vconnect\IntegrityChecker\Domain\Package;

class ScannerPool implements \IteratorAggregate
{
    /**
     * Dispatched after all scanners ran for a package, with 'package' (Package) and 'dependencies' (Dependency):
     * observers can complete the result using what every scanner found.
     */
    public const EVENT_SCAN_AFTER = 'dependencies_scan_after';

    /**
     * @var DependenciesScannerInterface[]
     */
    private readonly array $scanners;

    /**
     * @param array<mixed> $scanners scanners from the DI configuration, validated here
     */
    public function __construct(
        array $scanners = [],
        private readonly ?Manager $eventsManager = null
    ) {
        foreach ($scanners as $scanner) {
            if (!$scanner instanceof DependenciesScannerInterface) {
                throw new \InvalidArgumentException('All scanners must implement DependenciesScannerInterface');
            }
        }
        $this->scanners = $scanners;
    }

    /**
     * Dependencies found by all scanners for the package.
     */
    public function lookupDependencies(Package $package): Dependency
    {
        $dependencies = new Dependency();
        foreach ($this->scanners as $scanner) {
            $dependencies->mergeDependencies($scanner->lookupDependencies($package));
        }
        $this->eventsManager?->dispatchEvent(self::EVENT_SCAN_AFTER, [
            'package' => $package,
            'dependencies' => $dependencies,
        ]);

        return $dependencies;
    }

    /**
     * @noinspection PhpDocSignatureInspection
     */
    public function getIterator(): Traversable
    {
        yield from $this->scanners;
    }
}
