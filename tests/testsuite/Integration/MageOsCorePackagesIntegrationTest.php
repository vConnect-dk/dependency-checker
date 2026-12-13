<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Integration;

use Vconnect\IntegrityChecker\Domain\Config\DbSchema\ModulesSchemaCollector;
use Vconnect\IntegrityChecker\Domain\MagentoDistributions;
use Vconnect\IntegrityChecker\Domain\PackagesRegistry;

/**
 * The sandbox is Mage-OS: core packages are named mage-os/* and declare "replace": {"magento/*": ...}.
 * Core-package detection must not rely on the magento/* prefix alone.
 */
class MageOsCorePackagesIntegrationTest extends SandboxIntegrationTestCase
{
    private PackagesRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = $this->container->get(PackagesRegistry::class);
    }

    public function testResolvesReplacedMagentoPackagesToInstalledMageOsPackages(): void
    {
        $this->assertSame('mage-os/framework', $this->registry->resolvePackageName(PackagesRegistry::MAGENTO_LIBRARY));
        $this->assertSame('mage-os/module-theme', $this->registry->resolvePackageName('magento/module-theme'));
        $this->assertSame('mage-os/module-catalog', $this->registry->resolvePackageName('mage-os/module-catalog'));
        $this->assertSame('vendor/not-installed', $this->registry->resolvePackageName('vendor/not-installed'));
    }

    public function testMageOsForksResolveToTheirOriginalMagentoName(): void
    {
        $catalog = $this->registry->getPackage('mage-os/module-catalog');
        $this->assertSame('magento/module-catalog', MagentoDistributions::getOriginalName($catalog));
        $this->assertTrue(MagentoDistributions::isFork($catalog));

        $this->assertSame(PackagesRegistry::MAGENTO_LIBRARY, MagentoDistributions::getOriginalName($this->registry->getPackage('mage-os/framework')));

        $base = $this->getFixturePackage(self::FIXTURE_BASE);
        $this->assertNull(MagentoDistributions::getOriginalName($base));
        $this->assertFalse(MagentoDistributions::isFork($base));
    }

    public function testMageOsOnlyModuleIsNotAFork(): void
    {
        // Mage-OS-only module: no magento/* counterpart, declares portable magento/* dependencies itself.
        $aeo = $this->registry->getPackage('mage-os/module-aeo');
        $this->assertNull(MagentoDistributions::getOriginalName($aeo));
        $this->assertFalse(MagentoDistributions::isFork($aeo));
    }

    public function testTopologicalSortContainsMageOsCoreModulesInDependencyOrder(): void
    {
        $sortOrder = $this->registry->getTopologicallySortedCorePackages();

        $this->assertArrayHasKey('mage-os/module-store', $sortOrder);
        $this->assertArrayHasKey('mage-os/module-catalog', $sortOrder);
        $this->assertArrayHasKey('mage-os/module-aeo', $sortOrder, 'Mage-OS-only modules are core too');
        $this->assertArrayNotHasKey(self::FIXTURE_BASE, $sortOrder, 'app/code modules are not core');
        // Kahn order over module.xml: Magento_Catalog declares a sequence on Magento_Store,
        // so the dependent module is dequeued first and gets the lower sort order.
        $this->assertLessThan($sortOrder['mage-os/module-store'], $sortOrder['mage-os/module-catalog']);
    }

    public function testCoreTableIsOwnedByCoreModule(): void
    {
        $collector = $this->container->get(ModulesSchemaCollector::class);

        $this->assertSame('mage-os/module-catalog', $collector->getSchemaOwnerPackageName('catalog_product_entity'));
    }
}
