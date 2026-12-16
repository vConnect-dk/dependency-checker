<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use Vconnect\IntegrityChecker\Domain\Package;
use Vconnect\IntegrityChecker\Domain\Package\LoaderInterface;
use Vconnect\IntegrityChecker\Domain\PackagesRegistry;
use Vconnect\IntegrityChecker\Domain\Project\ComposerProvider;

class PackagesRegistryTest extends TestCase
{
    public function testGetPackageNameByNamespaceReturnsNullForUnknownNamespaceWithoutError(): void
    {
        $loader = $this->createStub(LoaderInterface::class);
        $composerProvider = $this->createStub(ComposerProvider::class);

        $package = $this->createStub(Package::class);
        $package->method('getName')->willReturn('vendor/package-a');
        $package->method('getPackageNamespaces')->willReturn(['Vendor\\PackageA']);

        $loader->method('loadPackages')->willReturn([
            'vendor/package-a' => $package,
        ]);

        $registry = new PackagesRegistry($loader, $composerProvider);

        $this->assertEquals('vendor/package-a', $registry->getPackageNameByNamespace('Vendor\\PackageA\\SomeClass'));
        $this->assertNull($registry->getPackageNameByNamespace('Unknown\\Namespace\\SomeClass'));
    }

    public function testResolvePackageNameIgnoresPackagesThatReplaceMagentoPackagesToRemoveThem(): void
    {
        $registry = $this->createRegistry([
            'mage-os/framework' => ['magento/framework'],
            'yireo/magento2-replace-bundled' => ['magento/module-amqp', 'magento/module-mysql-mq'],
            'php-webdriver/webdriver' => ['facebook/webdriver'],
        ]);

        $this->assertSame('mage-os/framework', $registry->resolvePackageName('magento/framework'));
        $this->assertSame('magento/module-amqp', $registry->resolvePackageName('magento/module-amqp'));
        $this->assertSame('magento/module-mysql-mq', $registry->resolvePackageName('magento/module-mysql-mq'));
        $this->assertSame('php-webdriver/webdriver', $registry->resolvePackageName('facebook/webdriver'));
    }

    public function testDeclaredDependenciesAreResolvedToInstalledPackages(): void
    {
        $catalog = $this->createStub(Package::class);
        $catalog->method('getName')->willReturn('mage-os/module-catalog');
        $catalog->method('getPackageNamespaces')->willReturn(['Magento\\Catalog']);
        $catalog->method('getComposerReplacePackages')->willReturn(['magento/module-catalog']);

        $base = $this->createStub(Package::class);
        $base->method('getName')->willReturn('testvendor/base');
        $base->method('getPackageNamespaces')->willReturn(['TestVendor\\Base']);
        $base->method('getComposerReplacePackages')->willReturn([]);

        $module = $this->createStub(Package::class);
        $module->method('getName')->willReturn('testvendor/module');
        $module->method('getPackageNamespaces')->willReturn([]);
        $module->method('getComposerReplacePackages')->willReturn([]);
        $module->method('getComposerRequirePackages')->willReturn(
            ['magento/module-catalog', 'testvendor/base', 'vendor/not-installed']
        );
        $module->method('getModuleXmlDependencies')->willReturn(['Magento_Catalog', 'Unknown_Module']);

        $loader = $this->createStub(LoaderInterface::class);
        $loader->method('loadPackages')->willReturn([
            'mage-os/module-catalog' => $catalog,
            'testvendor/base' => $base,
            'testvendor/module' => $module,
        ]);
        $registry = new PackagesRegistry($loader, $this->createStub(ComposerProvider::class));

        $this->assertSame(
            ['mage-os/module-catalog', 'testvendor/base', 'vendor/not-installed'],
            $registry->getDeclaredDependencies($module)
        );
    }

    /**
     * @param array<string, string[]> $replacesByPackage
     */
    private function createRegistry(array $replacesByPackage): PackagesRegistry
    {
        $packages = [];
        foreach ($replacesByPackage as $name => $replaces) {
            $package = $this->createStub(Package::class);
            $package->method('getName')->willReturn($name);
            $package->method('getPackageNamespaces')->willReturn([]);
            $package->method('getComposerReplacePackages')->willReturn($replaces);
            $packages[$name] = $package;
        }

        $loader = $this->createStub(LoaderInterface::class);
        $loader->method('loadPackages')->willReturn($packages);

        return new PackagesRegistry($loader, $this->createStub(ComposerProvider::class));
    }
}
