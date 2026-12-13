<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Unit\Analysis\Scanner\GraphQl;

use PHPUnit\Framework\TestCase;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Dependency;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\GraphQl\GraphQlSchemaDependencyProvider;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\GraphQl\TypeDependencyResolver;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\ScannerResult\ScannerResult;
use Vconnect\IntegrityChecker\Domain\GraphQlSchema\GraphQlReader;
use Vconnect\IntegrityChecker\Domain\Package;
use Vconnect\IntegrityChecker\Domain\PackagesRegistry;

class GraphQlSchemaDependencyProviderTest extends TestCase
{
    /**
     * Shared: vendor/orig ranks first (@doc), vendor/ext declares it too; vendor/module extends Shared (soft)
     * and uses it in Output (hard).
     */
    private const DEFINITIONS = [
        'Shared' => [
            'vendor/ext' => 'type Shared { extra: String }',
            'vendor/orig' => 'type Shared @doc(description: "Original") { id: Int }',
            'vendor/module' => 'type Shared { more: String }',
        ],
        'Output' => [
            'vendor/module' => 'type Output { shared: Shared }',
        ],
    ];

    private Package $package;

    public function testDeclaredCandidateIsReportedByTheScannerItself(): void
    {
        $provider = $this->createProvider(declared: ['vendor/ext']);

        $this->assertSame([['vendor/ext'], ['vendor/ext']], $provider->getPackageDependencies($this->package));
    }

    public function testUndeclaredCandidatesAreLeftToTheAfterScanResolution(): void
    {
        $this->assertSame([[], []], $this->createProvider()->getPackageDependencies($this->package));
    }

    public function testCandidateFoundByAnotherScannerIsPreferredOverTopRanked(): void
    {
        // The PHP scanner found vendor/ext: GraphQL must not add vendor/orig on top of it.
        $dependencies = $this->resolve($this->createProvider(), foundHard: ['vendor/ext']);

        $this->assertSame(['vendor/ext'], array_values($dependencies->getHardDependencies()));
        $this->assertSame([], array_values($dependencies->getSoftDependencies()));
    }

    public function testSuggestedCandidateIsPromotedForHardNeed(): void
    {
        $dependencies = $this->resolve($this->createProvider(suggested: ['vendor/ext']));

        $this->assertSame(['vendor/ext'], array_values($dependencies->getHardDependencies()));
    }

    public function testCandidateFoundByAnotherScannerWinsOverSuggested(): void
    {
        $dependencies = $this->resolve($this->createProvider(suggested: ['vendor/ext']), foundHard: ['vendor/orig']);

        $this->assertSame(['vendor/orig'], array_values($dependencies->getHardDependencies()));
    }

    public function testCandidateFoundAsSoftByAnotherScannerIsPromotedForHardNeed(): void
    {
        // A plugin made vendor/ext a soft dependency: the Shared field makes it hard instead of adding
        // vendor/orig, so the result is not "soft vendor/ext + hard vendor/orig".
        $dependencies = $this->resolve($this->createProvider(), foundSoft: ['vendor/ext']);

        $this->assertSame(['vendor/ext'], array_values($dependencies->getHardDependencies()));
        $this->assertSame([], array_values($dependencies->getSoftDependencies()));
    }

    public function testTopRankedCandidateWhenNothingElseFits(): void
    {
        $dependencies = $this->resolve($this->createProvider());

        $this->assertSame(['vendor/orig'], array_values($dependencies->getHardDependencies()));
        $this->assertSame([], array_values($dependencies->getSoftDependencies()), 'soft Shared is already hard');
    }

    public function testResolvedTypeSatisfiesTheNextOne(): void
    {
        // Shared falls back to its top-ranked vendor/orig. Other ranks vendor/other first, but vendor/orig
        // declares it too and is already a dependency now, so it is reused instead of adding vendor/other.
        $definitions = self::DEFINITIONS + ['Other' => [
            'vendor/other' => 'type Other @doc(description: "Original") { id: Int }',
            'vendor/orig' => 'type Other { extra: String }',
        ]];
        $definitions['Output']['vendor/module'] = 'type Output { shared: Shared, other: Other }';

        $dependencies = $this->resolve($this->createProvider(definitions: $definitions));

        $this->assertSame(['vendor/orig'], array_values($dependencies->getHardDependencies()));
    }

    public function testSoftNeedPrefersCandidateFoundAsSoftByAnotherScanner(): void
    {
        $provider = $this->createProvider(definitions: ['Shared' => self::DEFINITIONS['Shared']]);

        $dependencies = $this->resolve($provider, foundSoft: ['vendor/ext']);

        $this->assertSame(['vendor/ext'], array_values($dependencies->getSoftDependencies()));
        $this->assertSame([], array_values($dependencies->getHardDependencies()));
    }

    /**
     * Scanner phase plus the after-scan resolution, as ScannerPool runs them.
     *
     * @param string[] $foundHard found by other scanners
     * @param string[] $foundSoft found by other scanners
     */
    private function resolve(GraphQlSchemaDependencyProvider $provider, array $foundHard = [], array $foundSoft = []): Dependency
    {
        $package = $this->package;
        [$hard, $soft] = $provider->getPackageDependencies($package);
        $result = new ScannerResult();
        $result->addHardDependencies(array_merge($foundHard, $hard));
        $result->addSoftDependencies(array_merge($foundSoft, $soft));
        $dependencies = new Dependency();
        $dependencies->mergeDependencies($result);

        $provider->resolvePendingDependencies($package, $dependencies);

        return $dependencies;
    }

    /**
     * @param string[] $declared
     * @param string[] $suggested
     * @param array<string, array<string, string>> $definitions
     */
    private function createProvider(
        array $declared = [],
        array $suggested = [],
        array $definitions = self::DEFINITIONS
    ): GraphQlSchemaDependencyProvider {
        $reader = $this->createStub(GraphQlReader::class);
        $reader->method('getAllGraphQlTypesDefinitions')->willReturn($definitions);

        $this->package = $this->createStub(Package::class);
        $this->package->method('getName')->willReturn('vendor/module');
        $this->package->method('getComposerSuggestPackages')->willReturn($suggested);

        $registry = $this->createStub(PackagesRegistry::class);
        $registry->method('getTopologicallySortedCorePackages')->willReturn([]);
        $registry->method('getDeclaredDependencies')->willReturn($declared);
        $registry->method('resolveDeclaredPackages')->willReturnCallback(
            fn (array $packages): array => array_combine($packages, $packages)
        );

        return new GraphQlSchemaDependencyProvider($reader, new TypeDependencyResolver($reader, $registry), $registry);
    }
}
