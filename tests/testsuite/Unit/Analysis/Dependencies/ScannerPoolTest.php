<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Unit\Analysis\Dependencies;

use Invoker\InvokerInterface;
use PHPUnit\Framework\TestCase;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Dependency;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\DependenciesScannerInterface;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\ScannerResult\ScannerResult;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\ScannerPool;
use Vconnect\IntegrityChecker\Application\Framework\Events\Manager;
use Vconnect\IntegrityChecker\Application\Framework\Events\ObserverInterface;
use Vconnect\IntegrityChecker\Domain\Package;

class ScannerPoolTest extends TestCase
{
    public function testLookupDependenciesDispatchesAfterScanEventWithMergedResult(): void
    {
        $package = $this->createStub(Package::class);
        $observer = $this->createStub(ObserverInterface::class);

        $invoker = $this->createMock(InvokerInterface::class);
        $invoker->expects($this->once())
            ->method('call')
            ->with(
                [$observer, 'execute'],
                $this->callback(function (array $parameters) use ($package): bool {
                    [$eventData] = $parameters;
                    $this->assertSame($package, $eventData['package']);
                    $this->assertInstanceOf(Dependency::class, $eventData['dependencies']);
                    $this->assertSame(['vendor/a', 'vendor/b'], array_values($eventData['dependencies']->getHardDependencies()));

                    return true;
                })
            );
        $manager = new Manager($invoker, [ScannerPool::EVENT_SCAN_AFTER => [$observer]]);

        $pool = new ScannerPool([$this->scanner(['vendor/a']), $this->scanner(['vendor/b'])], $manager);

        $this->assertSame(['vendor/a', 'vendor/b'], array_values($pool->lookupDependencies($package)->getHardDependencies()));
    }

    /**
     * @param string[] $hard
     */
    private function scanner(array $hard): DependenciesScannerInterface
    {
        $result = new ScannerResult();
        $result->addHardDependencies($hard);
        $scanner = $this->createStub(DependenciesScannerInterface::class);
        $scanner->method('lookupDependencies')->willReturn($result);

        return $scanner;
    }
}
