<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\GraphQl;

use Exception;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\Type;
use Vconnect\IntegrityChecker\Domain\GraphQlSchema\GraphQlReader;
use Vconnect\IntegrityChecker\Domain\PackagesRegistry;

/**
 * Decides which package a package depends on for a GraphQL type.
 *
 * Magento merges a type declared in several modules (StoreConfig is declared by about 20 modules), so any
 * declarer of the type satisfies the dependency. Declarers are ranked by priority rules (core sort order,
 * type resolver, interface implementation, @doc); the top-ranked ones are the type's original declarers.
 */
class TypeDependencyResolver
{
    /**
     * @var array<string, array<string, int>>|null type => [package => priority], best first
     */
    private ?array $declarersMap = null;

    public function __construct(
        private readonly GraphQlReader $schemaReader,
        private readonly PackagesRegistry $packagesRegistry
    ) {
    }

    /**
     * Declarers of $type that $packageName can depend on, best first (alphabetical on equal priority). Empty when
     * nothing is needed: the package is one of the type's original (top-ranked) declarers, or nobody else
     * declares the type. Depending on any of the returned packages satisfies the type.
     *
     * @return string[]
     */
    public function getCandidates(string $type, string $packageName): array
    {
        $declarers = $this->getDeclarers($type);
        if (isset($declarers[$packageName]) && $declarers[$packageName] === reset($declarers)) {
            return [];
        }
        unset($declarers[$packageName]);

        return array_map(strval(...), array_keys($declarers));
    }

    /**
     * Types a definition depends on: implemented interfaces and field types, without standard scalars.
     *
     * @return string[]
     */
    public function getTypesUsedInDefinition(string $definition): array
    {
        $types = [];
        $ast = dot($this->parseDefinition($definition)['definitions'][0] ?? []);
        foreach ($ast->get('interfaces', []) as $interface) {
            $types[] = $interface['name']['value'];
        }

        foreach (dot($ast->get('fields', []))->flatten() as $flattenKey => $fieldProperty) {
            if (str_ends_with((string) $flattenKey, '.type.name.value') && !in_array($fieldProperty, Type::STANDARD_TYPE_NAMES)) {
                $types[] = $fieldProperty;
            }
        }

        return array_values(array_unique($types));
    }

    /**
     * @return array<string, int> package => priority, best first; alphabetical on equal priority
     */
    private function getDeclarers(string $type): array
    {
        $this->declarersMap ??= $this->collectDeclarers();

        return $this->declarersMap[$type] ?? [];
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function collectDeclarers(): array
    {
        $declarersMap = [];
        foreach ($this->schemaReader->getAllGraphQlTypesDefinitions() as $type => $definitions) {
            $priorities = [];
            foreach ($definitions as $package => $definition) {
                $priorities[$package] = $this->prioritizeCandidate($definition, (string) $package);
            }
            uksort(
                $priorities,
                fn (string $a, string $b): int => [$priorities[$b], $a] <=> [$priorities[$a], $b]
            );
            $declarersMap[$type] = $priorities;
        }

        return $declarersMap;
    }

    private function prioritizeCandidate(
        string $definition,
        string $package
    ): int {
        $parsedAST = $this->parseDefinition($definition);
        $priority = 0;

        foreach ($this->getTypeOwnerPriorityRules() as $rule) {
            $priority = max($rule($package, $parsedAST), $priority);
        }

        return $priority;
    }

    /**
     * @return callable[]
     */
    private function getTypeOwnerPriorityRules(): array
    {
        return [
            $this->isMagentoCoreType(...),
            $this->isInterfaceWithTypeResolver(...),
            $this->hasInterfaceImplementation(...),
            $this->hasDescription(...),
        ];
    }

    private function isMagentoCoreType(string $package, array $parsedAST): int
    {
        return $this->packagesRegistry->getTopologicallySortedCorePackages()[$package] ?? 0;
    }

    private function isInterfaceWithTypeResolver(string $package, array $parsedAST): int
    {
        $parsedAST = dot($parsedAST);
        $isInterface = $parsedAST['definitions.0.kind'] === 'InterfaceTypeDefinition';
        if ($isInterface) {
            foreach ($parsedAST['definitions.0.directives'] as $directive) {
                if (dot($directive)['name.value'] === 'typeResolver') {
                    return 3;
                }
            }
        }

        return 0;
    }

    private function hasInterfaceImplementation(string $package, array $parsedAST): int
    {
        $parsedAST = dot($parsedAST);
        if ($parsedAST['definitions.0.kind'] === 'ObjectTypeDefinition') {
            foreach ($parsedAST['definitions.0.interfaces'] as $interface) {
                if (dot($interface)['name.value']) {
                    return 2;
                }
            }
        }

        return 0;
    }

    private function hasDescription(string $package, array $parsedAST): int
    {
        $parsedAST = dot($parsedAST);
        foreach ($parsedAST->get('definitions.0.directives', []) as $directive) {
            $directive = dot($directive);
            if ($directive['arguments.0.name.value'] === 'description' && $directive['arguments.0.value.value']) {
                return 1;
            }
        }

        return 0;
    }

    private function parseDefinition(string $definition): array
    {
        try {
            $parsedAST = Parser::parse($definition)->toArray();
        } catch (Exception) {
            $parsedAST = [];
        }

        return $parsedAST;
    }
}
