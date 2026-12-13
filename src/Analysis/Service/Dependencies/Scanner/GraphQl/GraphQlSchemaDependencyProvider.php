<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\GraphQl;

use SplObjectStorage;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Dependency;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\ScannerResult\ScannerResult;
use Vconnect\IntegrityChecker\Domain\GraphQlSchema\GraphQlReader;
use Vconnect\IntegrityChecker\Domain\Package;
use Vconnect\IntegrityChecker\Domain\PackagesRegistry;

/**
 * Provide information on the dependency between the modules according to the GraphQL schema.
 */
class GraphQlSchemaDependencyProvider
{
    /**
     * Types whose candidates the package does not declare yet: Package => ['hard' => string[][], 'soft' => ...].
     */
    private SplObjectStorage $pendingCandidates;

    public function __construct(
        private readonly GraphQlReader          $schemaReader,
        private readonly TypeDependencyResolver $typeDependencyResolver,
        private readonly PackagesRegistry       $packagesRegistry
    ) {
        $this->pendingCandidates = new SplObjectStorage();
    }

    /**
     * Declaring a type that another package declares too (extending it) is a soft dependency on that package;
     * implementing an interface or using a type for a field is a hard one. Any declarer of the type satisfies
     * the dependency, see TypeDependencyResolver::getCandidates().
     *
     * Returns the declarers the package already declares (require and module.xml; for soft also suggest), the
     * top-ranked one per type. Types without a declared declarer are kept and resolved by
     * resolvePendingDependencies() once all scanners ran, so other scanners' findings can satisfy them.
     *
     * @return array{0: string[], 1: string[]} hard and soft dependencies
     */
    public function getPackageDependencies(Package $package): array
    {
        $packageName = $package->getName();
        $declaredHard = $this->packagesRegistry->getDeclaredDependencies($package);
        $declaredSoft = array_merge($declaredHard, $this->getSuggested($package));

        $hard = [];
        $soft = [];
        $pending = ['hard' => [], 'soft' => []];
        foreach ($this->extractSchemaDefinitionTypesForPackage($packageName) as $definitionType => $definition) {
            $candidates = $this->typeDependencyResolver->getCandidates((string) $definitionType, $packageName);
            $this->collect($candidates, $declaredSoft, $soft, $pending['soft']);

            foreach ($this->typeDependencyResolver->getTypesUsedInDefinition($definition) as $usedType) {
                $candidates = $this->typeDependencyResolver->getCandidates($usedType, $packageName);
                $this->collect($candidates, $declaredHard, $hard, $pending['hard']);
            }
        }
        $this->pendingCandidates[$package] = $pending;

        return [array_values(array_unique($hard)), array_values(array_unique($soft))];
    }

    /**
     * Resolve the package's pending types against all scanners' findings: a candidate found by another scanner
     * is preferred, then (for hard dependencies) one in composer.json suggest, then the top-ranked candidate.
     * Each resolved type counts for the next ones, so one package can satisfy several types.
     */
    public function resolvePendingDependencies(Package $package, Dependency $dependencies): void
    {
        if (!$this->pendingCandidates->offsetExists($package)) {
            return;
        }
        $pending = $this->pendingCandidates[$package];
        $this->pendingCandidates->offsetUnset($package);

        $hard = $dependencies->getHardDependencies();
        $soft = $dependencies->getSoftDependencies();
        $suggested = $this->getSuggested($package);
        foreach ($pending['hard'] as $candidates) {
            $hard[] = $this->pick($candidates, $hard, $suggested, $soft);
        }
        foreach ($pending['soft'] as $candidates) {
            $soft[] = $this->pick($candidates, array_merge($hard, $soft));
        }

        $resolved = new ScannerResult();
        $resolved->addHardDependencies($hard);
        $resolved->addSoftDependencies($soft);
        $dependencies->mergeDependencies($resolved);
    }

    /**
     * @param string[] $candidates
     * @param string[] $declared
     * @param string[] $dependencies
     * @param string[][] $pending
     */
    private function collect(array $candidates, array $declared, array &$dependencies, array &$pending): void
    {
        if ($candidates === []) {
            return;
        }
        $declaredCandidates = array_values(array_intersect($candidates, $declared));
        if ($declaredCandidates !== []) {
            $dependencies[] = $declaredCandidates[0];
        } else {
            $pending[] = $candidates;
        }
    }

    /**
     * First candidate found in the first preferred list that has one, otherwise the top-ranked candidate.
     *
     * @param string[] $candidates best first
     * @param string[] ...$preferred
     */
    private function pick(array $candidates, array ...$preferred): string
    {
        foreach ($preferred as $packages) {
            foreach ($candidates as $candidate) {
                if (in_array($candidate, $packages, true)) {
                    return $candidate;
                }
            }
        }

        return $candidates[0];
    }

    /**
     * @return string[]
     */
    private function getSuggested(Package $package): array
    {
        return array_values($this->packagesRegistry->resolveDeclaredPackages($package->getComposerSuggestPackages()));
    }

    private function extractSchemaDefinitionTypesForPackage(string $packageName): array
    {
        $packageDefinitions = [];
        $allDefinitions = $this->schemaReader->getAllGraphQlTypesDefinitions();
        foreach ($allDefinitions as $typeName => $definitions) {
            if (isset($definitions[$packageName])) {
                $packageDefinitions[$typeName] = $definitions[$packageName];
            }
        }

        return $packageDefinitions;
    }
}
