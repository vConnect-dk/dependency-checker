<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Unit\Analysis\TopologicalOrder;

use Invoker\InvokerInterface;
use PHPUnit\Framework\TestCase;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\DependenciesScannerInterface;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\ScannerResult\ScannerResult;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\ScannerPool;
use Vconnect\IntegrityChecker\Analysis\Service\TopologicalOrder;
use Vconnect\IntegrityChecker\Application\Filesystem\DirectoryRegistry;
use Vconnect\IntegrityChecker\Application\Framework\Events\Manager;
use Vconnect\IntegrityChecker\Domain\Package;
use Vconnect\IntegrityChecker\Domain\Package\Cache\ChecksumCalculator;

class TopologicalOrderCacheTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/integrity-checker-graph-test-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->root . 'vendor/composer', 0777, true);
        file_put_contents($this->root . 'vendor/composer/installed.php', '<?php return ["v1"];');
        DirectoryRegistry::setRoot($this->root);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . 'var/cache/integrity-checker/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->root . 'var/cache/integrity-checker');
        @rmdir($this->root . 'var/cache');
        @rmdir($this->root . 'var');
        unlink($this->root . 'vendor/composer/installed.php');
        rmdir($this->root . 'vendor/composer');
        rmdir($this->root . 'vendor');
        rmdir($this->root);
        DirectoryRegistry::reset();
    }

    public function testGraphIsReusedForTheSameChecksum(): void
    {
        $this->analyse('1.0.0', expectedScans: 1);
        $this->analyse('1.0.0', expectedScans: 0);
    }

    public function testGraphIsRebuiltAndOldCacheRemovedForAnotherToolVersion(): void
    {
        $this->analyse('1.0.0', expectedScans: 1);
        $this->analyse('2.0.0', expectedScans: 1);

        $this->assertCount(1, glob($this->root . 'var/cache/integrity-checker/graph-*.srz'));
    }

    public function testGraphIsRebuiltWhenCacheExpired(): void
    {
        $this->analyse('1.0.0', expectedScans: 1);
        foreach (glob($this->root . 'var/cache/integrity-checker/graph-*.srz') as $file) {
            touch($file, time() - 301);
        }

        $this->analyse('1.0.0', expectedScans: 1);
    }

    private function analyse(string $toolVersion, int $expectedScans): void
    {
        $result = new ScannerResult();
        $result->addHardDependencies(['vendor/b']);
        $scanner = $this->createMock(DependenciesScannerInterface::class);
        $scanner->expects($this->exactly($expectedScans))->method('lookupDependencies')->willReturn($result);

        $package = $this->createStub(Package::class);
        $package->method('getName')->willReturn('vendor/a');
        $package->method('getComposerReplacePackages')->willReturn([]);

        $scannerPool = new ScannerPool([$scanner], new Manager($this->createStub(InvokerInterface::class)));
        $order = new TopologicalOrder($scannerPool, new ChecksumCalculator($toolVersion));

        $this->assertSame([1 => ['vendor/a' => 'vendor/a'], 2 => ['vendor/b' => 'vendor/b']], $order->analyse([$package]));
    }
}
