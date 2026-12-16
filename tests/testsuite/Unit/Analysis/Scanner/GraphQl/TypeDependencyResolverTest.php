<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Unit\Analysis\Scanner\GraphQl;

use PHPUnit\Framework\TestCase;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\GraphQl\TypeDependencyResolver;
use Vconnect\IntegrityChecker\Domain\GraphQlSchema\GraphQlReader;
use Vconnect\IntegrityChecker\Domain\PackagesRegistry;

class TypeDependencyResolverTest extends TestCase
{
    private const DOCUMENTED = 'type Shared @doc(description: "Original") { id: Int }';
    private const EXTENSION = 'type Shared { extra: String }';

    public function testExtensionGetsDocumentedDeclarationAsCandidateAndNotTheOtherWayRound(): void
    {
        // Extension is declared first: ranking must come from the rules, not declaration order.
        $resolver = $this->createResolver(['Shared' => ['vendor/ext' => self::EXTENSION, 'vendor/orig' => self::DOCUMENTED]]);

        $this->assertSame(['vendor/orig'], $resolver->getCandidates('Shared', 'vendor/ext'));
        $this->assertSame([], $resolver->getCandidates('Shared', 'vendor/orig'));
    }

    public function testCoreDeclarationRanksAboveDocumentedThirdPartyDeclaration(): void
    {
        $resolver = $this->createResolver(
            ['Shared' => [
                'vendor/ext' => self::DOCUMENTED,
                'mage-os/module-core' => self::EXTENSION,
                'vendor/module' => self::EXTENSION,
            ]],
            sortOrder: ['mage-os/module-core' => 10]
        );

        $this->assertSame(['mage-os/module-core', 'vendor/ext'], $resolver->getCandidates('Shared', 'vendor/module'));
    }

    public function testCandidatesAreRankedAndAlphabeticalOnEqualRank(): void
    {
        $resolver = $this->createResolver(
            ['Shared' => [
                'vendor/c' => self::EXTENSION,
                'vendor/b' => self::DOCUMENTED,
                'vendor/a' => self::DOCUMENTED,
                'vendor/module' => self::EXTENSION,
            ]]
        );

        $this->assertSame(['vendor/a', 'vendor/b', 'vendor/c'], $resolver->getCandidates('Shared', 'vendor/module'));
    }

    public function testEqualRankedOriginalDeclarersNeedNothing(): void
    {
        $resolver = $this->createResolver(['Shared' => ['vendor/a' => self::DOCUMENTED, 'vendor/b' => self::DOCUMENTED]]);

        $this->assertSame([], $resolver->getCandidates('Shared', 'vendor/a'));
        $this->assertSame([], $resolver->getCandidates('Shared', 'vendor/b'));
    }

    public function testTypeDeclaredOnlyByThePackageOrUnknownNeedsNothing(): void
    {
        $resolver = $this->createResolver(['Shared' => ['vendor/module' => self::EXTENSION]]);

        $this->assertSame([], $resolver->getCandidates('Shared', 'vendor/module'));
        $this->assertSame([], $resolver->getCandidates('Unknown', 'vendor/module'));
    }

    public function testTypesUsedInDefinitionAreInterfacesAndFieldTypesWithoutScalars(): void
    {
        $resolver = $this->createResolver([]);

        $this->assertSame(
            ['Node', 'Shared'],
            $resolver->getTypesUsedInDefinition('type Output implements Node { shared: [Shared!], label: String, id: ID }')
        );
    }

    /**
     * @param array<string, array<string, string>> $definitions type => [package => definition]
     * @param array<string, int> $sortOrder
     */
    private function createResolver(array $definitions, array $sortOrder = []): TypeDependencyResolver
    {
        $reader = $this->createStub(GraphQlReader::class);
        $reader->method('getAllGraphQlTypesDefinitions')->willReturn($definitions);

        $registry = $this->createStub(PackagesRegistry::class);
        $registry->method('getTopologicallySortedCorePackages')->willReturn($sortOrder);

        return new TypeDependencyResolver($reader, $registry);
    }
}
