<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vconnect\IntegrityChecker\Domain\MagentoDistributions;
use Vconnect\IntegrityChecker\Domain\Package;

class MagentoDistributionsTest extends TestCase
{
    /**
     * package name, composer replace, expected original name, expected fork, expected core package
     */
    public static function packagesProvider(): array
    {
        return [
            'magento package is its own magento name' => ['magento/module-catalog', [], 'magento/module-catalog', false, true],
            'mage-os fork replacing same short name' => [
                'mage-os/module-catalog',
                ['magento/module-catalog'],
                'magento/module-catalog',
                true,
                true,
            ],
            'mage-os package without magento replace' => ['mage-os/module-aeo', [], null, false, true],
            'mage-os package replacing another short name' => [
                'mage-os/module-catalog',
                ['magento/module-cms'],
                null,
                false,
                true,
            ],
            'removal package replacing many magento packages' => [
                'yireo/magento2-replace-inventory',
                ['magento/module-inventory', 'magento/module-inventory-api'],
                null,
                false,
                false,
            ],
            'unknown vendor replacing same short name' => [
                'acme/module-catalog',
                ['magento/module-catalog'],
                null,
                false,
                false,
            ],
            'third-party package' => ['vendor/module-a', [], null, false, false],
        ];
    }

    #[DataProvider('packagesProvider')]
    public function testOriginalNameAndFork(
        string $packageName,
        array $replaces,
        ?string $expectedOriginalName,
        bool $expectedFork,
        bool $expectedCore
    ): void {
        $package = $this->createStub(Package::class);
        $package->method('getName')->willReturn($packageName);
        $package->method('getComposerReplacePackages')->willReturn($replaces);

        $this->assertSame($expectedOriginalName, MagentoDistributions::getOriginalName($package));
        $this->assertSame($expectedFork, MagentoDistributions::isFork($package));
        $this->assertSame($expectedCore, MagentoDistributions::isCorePackage($package));
    }
}
