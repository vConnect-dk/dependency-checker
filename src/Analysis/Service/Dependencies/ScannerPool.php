<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Analysis\Service\Dependencies;

use Traversable;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\DependenciesScannerInterface;

class ScannerPool implements \IteratorAggregate
{
    /**
     * @var DependenciesScannerInterface[]
     */
    private readonly array $scanners;

    /**
     * @param array<mixed> $scanners scanners from the DI configuration, validated here
     */
    public function __construct(array $scanners = [])
    {
        foreach ($scanners as $scanner) {
            if (!$scanner instanceof DependenciesScannerInterface) {
                throw new \InvalidArgumentException('All scanners must implement DependenciesScannerInterface');
            }
        }
        $this->scanners = $scanners;
    }

    /**
     * @noinspection PhpDocSignatureInspection
     */
    public function getIterator(): Traversable
    {
        yield from $this->scanners;
    }
}
