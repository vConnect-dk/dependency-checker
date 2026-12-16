<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Unit\Analysis\Dependencies;

use Invoker\InvokerInterface;
use PHPUnit\Framework\TestCase;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\DependencyInterface;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\DependenciesScannerInterface;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\ScannerResult\ScannerResult;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\ScannerPool;
use Vconnect\IntegrityChecker\Application\Framework\Events\Manager;
use Vconnect\IntegrityChecker\Domain\Package;
use Vconnect\IntegrityChecker\Domain\Package\LoaderInterface;
use Vconnect\IntegrityChecker\Domain\PackagesRegistry;
use Vconnect\IntegrityChecker\Domain\Project\ComposerProvider;

/**
 * Composer comparison against a real PackagesRegistry, on a Mage-OS install (core packages are mage-os/* and
 * replace magento/*) and on a Magento Open Source install (core packages are magento/*).
 */
class DependenciesComposerComparisonTest extends TestCase
{
    /** installed package name => replaced magento/* package */
    private const MAGE_OS = [
        'mage-os/framework' => 'magento/framework',
        'mage-os/module-store' => 'magento/module-store',
        'mage-os/module-theme' => 'magento/module-theme',
        'vendor/library' => null,
    ];

    private const MAGENTO_OPEN_SOURCE = [
        'magento/framework' => null,
        'magento/module-store' => null,
        'vendor/library' => null,
    ];

    public function testDeclaredMagentoNameIsSatisfiedByInstalledMageOsReplacement(): void
    {
        $composer = $this->analyse(declaredRequire: ['magento/framework'], detectedHard: ['mage-os/framework']);

        $this->assertSame([], array_values($composer[DependencyInterface::TYPE_HARD]));
        $this->assertSame([], $composer[DependencyInterface::TYPE_EXCESSIVE]);
    }

    public function testDeclaredInstalledNameIsSatisfiedToo(): void
    {
        $composer = $this->analyse(declaredRequire: ['mage-os/framework'], detectedHard: ['mage-os/framework']);

        $this->assertSame([], array_values($composer[DependencyInterface::TYPE_HARD]));
        $this->assertSame([], $composer[DependencyInterface::TYPE_EXCESSIVE]);
    }

    public function testDeclaringBothMagentoAndMageOsNameIsNotExcessive(): void
    {
        $composer = $this->analyse(
            declaredRequire: ['magento/framework', 'mage-os/framework'],
            detectedHard: ['mage-os/framework'],
        );

        $this->assertSame([], array_values($composer[DependencyInterface::TYPE_HARD]));
        $this->assertSame([], $composer[DependencyInterface::TYPE_EXCESSIVE]);
    }

    public function testMissingCoreDependencyIsSuggestedByPortableMagentoName(): void
    {
        $composer = $this->analyse(
            declaredRequire: [],
            detectedHard: ['mage-os/module-store', 'vendor/library'],
            detectedSoft: ['mage-os/module-theme'],
        );

        $this->assertSame(['magento/module-store', 'vendor/library'], array_values($composer[DependencyInterface::TYPE_HARD]));
        $this->assertSame(['magento/module-theme'], array_values($composer[DependencyInterface::TYPE_SOFT]));
    }

    public function testMageOsForkGetsInstalledNamesForItsSiblingForks(): void
    {
        $composer = $this->analyse(
            declaredRequire: [],
            detectedHard: ['mage-os/module-store'],
            packageName: 'mage-os/module-catalog',
            packageReplaces: 'magento/module-catalog',
        );

        $this->assertSame(['mage-os/module-store'], array_values($composer[DependencyInterface::TYPE_HARD]));
    }

    public function testUnusedDeclarationIsExcessiveUnderItsDeclaredName(): void
    {
        $composer = $this->analyse(
            declaredRequire: ['magento/framework', 'magento/module-store'],
            detectedHard: ['mage-os/framework'],
        );

        $this->assertSame(['magento/module-store'], $composer[DependencyInterface::TYPE_EXCESSIVE]);
    }

    public function testSoftDependencyDeclaredInRequireByMagentoNameIsNotMissing(): void
    {
        $composer = $this->analyse(
            declaredRequire: ['magento/module-theme'],
            detectedHard: [],
            detectedSoft: ['mage-os/module-theme'],
        );

        $this->assertSame([], array_values($composer[DependencyInterface::TYPE_SOFT]));
        $this->assertSame([], $composer[DependencyInterface::TYPE_EXCESSIVE]);
    }

    public function testMagentoOpenSourceDeclaredAndMissingDependenciesKeepMagentoNames(): void
    {
        $composer = $this->analyse(
            declaredRequire: ['magento/framework', 'mage-os/module-theme'],
            detectedHard: ['magento/framework', 'magento/module-store'],
            installed: self::MAGENTO_OPEN_SOURCE,
        );

        $this->assertSame(['magento/module-store'], array_values($composer[DependencyInterface::TYPE_HARD]));
        $this->assertSame(['mage-os/module-theme'], $composer[DependencyInterface::TYPE_EXCESSIVE]);
    }

    /**
     * @param string[] $declaredRequire
     * @param string[] $detectedHard
     * @param string[] $detectedSoft
     * @param array<string, string|null> $installed installed package name => replaced package
     */
    private function analyse(
        array $declaredRequire,
        array $detectedHard,
        array $detectedSoft = [],
        string $packageName = 'testvendor/module',
        ?string $packageReplaces = null,
        array $installed = self::MAGE_OS,
    ): array {
        $scannerResult = new ScannerResult();
        $scannerResult->addHardDependencies($detectedHard);
        $scannerResult->addSoftDependencies($detectedSoft);
        $scanner = $this->createStub(DependenciesScannerInterface::class);
        $scanner->method('lookupDependencies')->willReturn($scannerResult);

        $package = $this->package($packageName, $packageReplaces, $declaredRequire);
        $packages = [$packageName => $package];
        foreach ($installed as $installedName => $replaces) {
            $packages[$installedName] = $this->package($installedName, $replaces);
        }

        $loader = $this->createStub(LoaderInterface::class);
        $loader->method('loadPackages')->willReturn($packages);
        $registry = new PackagesRegistry($loader, $this->createStub(ComposerProvider::class));

        $scannerPool = new ScannerPool([$scanner], new Manager($this->createStub(InvokerInterface::class)));
        $result = (new Dependencies($scannerPool, $registry))->analyse([$package])->current();

        return $result->getResult()['composer'];
    }

    /**
     * @param string[] $require
     */
    private function package(string $name, ?string $replaces, array $require = []): Package
    {
        $package = $this->createStub(Package::class);
        $package->method('getName')->willReturn($name);
        $package->method('getPackageType')->willReturn(Package::MAGENTO_PACKAGE_TYPE);
        $package->method('getPackageNamespaces')->willReturn(['Ns\\' . str_replace(['/', '-'], '', ucwords($name, '/-'))]);
        $package->method('getComposerReplacePackages')->willReturn($replaces !== null ? [$replaces] : []);
        $package->method('getComposerRequirePackages')->willReturn($require);
        $package->method('getComposerSuggestPackages')->willReturn([]);
        $package->method('getModuleXmlDependencies')->willReturn([]);

        return $package;
    }
}
