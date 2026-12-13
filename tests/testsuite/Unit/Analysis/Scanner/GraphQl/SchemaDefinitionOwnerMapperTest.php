<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Unit\Analysis\Scanner\GraphQl;

use PHPUnit\Framework\TestCase;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\GraphQl\SchemaDefinitionOwnerMapper;
use Vconnect\IntegrityChecker\Domain\GraphQlSchema\GraphQlReader;
use Vconnect\IntegrityChecker\Domain\Package;
use Vconnect\IntegrityChecker\Domain\PackagesRegistry;

class SchemaDefinitionOwnerMapperTest extends TestCase
{
    private const DOCUMENTED = 'type Shared @doc(description: "Original") { id: Int }';
    private const EXTENSION = 'type Shared { extra: String }';

    public function testDocumentedDeclarationOwnsTypeOverUndocumentedExtension(): void
    {
        // Extension is declared first: ownership must come from the rules, not declaration order.
        $mapper = $this->createMapper(['Shared' => ['vendor/ext' => self::EXTENSION, 'vendor/orig' => self::DOCUMENTED]]);

        $this->assertSame('vendor/orig', $mapper->getSoftDependency('Shared'));
    }

    public function testCorePackageOwnsTypeOverDocumentedThirdPartyDeclaration(): void
    {
        $mapper = $this->createMapper(
            ['Shared' => ['vendor/ext' => self::DOCUMENTED, 'mage-os/module-core' => self::EXTENSION]],
            sortOrder: ['mage-os/module-core' => 10]
        );

        $this->assertSame('mage-os/module-core', $mapper->getSoftDependency('Shared'));
    }

    public function testTieIsResolvedToThePackageTheOtherCandidateDependsOn(): void
    {
        $mapper = $this->createMapper(
            ['Shared' => ['vendor/ext' => self::EXTENSION, 'vendor/orig' => self::EXTENSION]],
            composerRequire: ['vendor/ext' => ['vendor/orig'], 'vendor/orig' => []]
        );

        $this->assertSame('vendor/orig', $mapper->getSoftDependency('Shared'));
    }

    public function testHardDependenciesAreOwnersOfFieldTypesSkippingScalars(): void
    {
        $mapper = $this->createMapper([
            'Shared' => ['vendor/orig' => self::DOCUMENTED],
            'Output' => ['vendor/ext' => 'type Output { shared: Shared, label: String }'],
        ]);

        $this->assertSame(['vendor/orig'], $mapper->getHardDependencies('type Output { shared: Shared, label: String }'));
    }

    /**
     * @param array<string, array<string, string>> $definitions type => [package => definition]
     * @param array<string, int> $sortOrder
     * @param array<string, string[]> $composerRequire
     */
    private function createMapper(array $definitions, array $sortOrder = [], array $composerRequire = []): SchemaDefinitionOwnerMapper
    {
        $reader = $this->createStub(GraphQlReader::class);
        $reader->method('getAllGraphQlTypesDefinitions')->willReturn($definitions);

        $registry = $this->createStub(PackagesRegistry::class);
        $registry->method('getTopologicallySortedCorePackages')->willReturn($sortOrder);
        $packages = [];
        foreach (array_keys($composerRequire) as $name) {
            $package = $this->createStub(Package::class);
            $package->method('getName')->willReturn($name);
            $packages[$name] = $package;
        }
        $registry->method('getPackage')->willReturnCallback(fn (string $name): ?Package => $packages[$name] ?? null);
        $registry->method('getDeclaredDependencies')->willReturnCallback(
            fn (Package $package): array => $composerRequire[$package->getName()]
        );

        return new SchemaDefinitionOwnerMapper($reader, $registry);
    }
}
