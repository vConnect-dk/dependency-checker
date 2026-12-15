<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Domain;

use Generator;
use Vconnect\IntegrityChecker\Domain\Package\LoaderInterface;
use Vconnect\IntegrityChecker\Domain\Package\SortOrder\Topological;
use Vconnect\IntegrityChecker\Domain\Project\ComposerProvider;

class PackagesRegistry
{
    public const MAGENTO_LIBRARY = 'magento/framework';

    private array $packagesNamespaceMap = [];

    /**
     * @var array<string, string> replaced package name => installed package name
     */
    private array $replacedPackagesMap = [];
    private ?array $topologicalSort = null;
    private readonly Topological $topologicalSorter;

    /**
     * @var Package[]
     */
    private array $allPackages = [];

    public function __construct(
        private readonly LoaderInterface $loader,
        private readonly ComposerProvider  $lock,
    ) {
        $this->topologicalSorter = new Topological($this);
    }

    /**
     * Provide already preloaded packages by directories filter.
     *
     * @param string[] $directories absolute directory path.
     *
     */
    public function getPackages(array $directories = [], bool $withDev = true): Generator
    {
        $packages = $withDev ? $this->getAllPackages() : $this->getAllPackagesExcludingDev();

        foreach ($packages as $package) {
            foreach ($directories as $directory) {
                if (str_contains($package->getPath(), $directory)) {
                    yield $package;
                    break;
                }
            }
        }
    }

    /**
     * @return Package[]
     */
    public function getAllPackagesExcludingDev(): array
    {
        return array_diff_key($this->getAllPackages(), array_flip($this->lock->getDevPackages()));
    }

    /**
     * @return Package[]
     */
    public function getMagentoModules(): array
    {
        return array_filter(
            $this->getAllPackages(),
            fn (Package $package): bool => $package->getPackageType() === Package::MAGENTO_PACKAGE_TYPE
        );
    }

    public function getTopologicallySortedCorePackages(): array
    {
        $this->topologicalSort ??= $this->topologicalSorter->getTopologicallyOrderedMagentoPackages();

        return $this->topologicalSort;
    }

    /**
     * Get all packages from app/code and packages installed via composer.
     *
     * @return Package[]
     */
    public function getAllPackages(): array
    {
        if ($this->allPackages !== []) {
            return $this->allPackages;
        }

        $packages = $this->loader->loadPackages();
        ksort($packages);

        foreach ($packages as $package) {
            foreach ($package->getPackageNamespaces() as $namespace) {
                $this->packagesNamespaceMap[$namespace] = $package->getName();
            }
            foreach ($package->getComposerReplacePackages() as $replacedPackage) {
                if ($this->isReplacement($package, $replacedPackage)) {
                    $this->replacedPackagesMap[$replacedPackage] ??= $package->getName();
                }
            }
        }

        $this->allPackages = $packages;
        return $this->allPackages;
    }

    /**
     * Provide Package Name by Module Namespace.
     *
     *
     */
    public function getPackageNameByNamespace(string $namespace): ?string
    {
        if ($this->packagesNamespaceMap === []) {
            $this->getAllPackages();
        }

        $realNamespace = $this->getRealPackageNamespace($namespace);
        if ($realNamespace === null) {
            return null;
        }

        return $this->packagesNamespaceMap[$realNamespace] ?? null;
    }

    public function getRealPackageNamespace(string $namespace): ?string
    {
        if ($this->packagesNamespaceMap === []) {
            $this->getAllPackages();
        }

        $parts = explode('\\', $namespace);

        for ($i = count($parts); $i >= 1; $i--) {
            $namespace = implode('\\', array_slice($parts, 0, $i));
            if (isset($this->packagesNamespaceMap[$namespace])) {
                return $namespace;
            }
        }

        return null;
    }

    /**
     * Installed packages the package declares as dependencies: composer require (without require-dev), resolved
     * through replace (magento/framework => mage-os/framework), plus module.xml sequence mapped to packages.
     * Dependencies that are not installed keep their declared composer name; unknown modules are skipped.
     *
     * @return string[]
     */
    public function getDeclaredDependencies(Package $package): array
    {
        $composerDependencies = $this->resolveDeclaredPackages($package->getComposerRequirePackages(false));
        $moduleXmlDependencies = array_map(
            fn (string $moduleName): ?string => $this->getPackageNameByNamespace(str_replace('_', '\\', $moduleName)),
            $package->getModuleXmlDependencies()
        );

        return array_values(array_unique(array_filter(array_merge($composerDependencies, $moduleXmlDependencies))));
    }

    /**
     * Resolve declared composer package names to installed package names, see resolvePackageName().
     *
     * @param string[] $declaredPackages
     * @return array<string, string> declared package name => installed package name
     */
    public function resolveDeclaredPackages(array $declaredPackages): array
    {
        $resolved = [];
        foreach ($declaredPackages as $declaredPackage) {
            $resolved[$declaredPackage] = $this->resolvePackageName($declaredPackage);
        }

        return $resolved;
    }

    /**
     * Resolve a package name to the installed package: itself if installed, otherwise the package that
     * replaces it (e.g. magento/framework => mage-os/framework). Unknown names are returned unchanged.
     */
    public function resolvePackageName(string $packageName): string
    {
        $packages = $this->getAllPackages();
        if (isset($packages[$packageName])) {
            return $packageName;
        }

        return $this->replacedPackagesMap[$packageName] ?? $packageName;
    }

    /**
     * A replaced magento/* package counts only for a known distribution fork, not for packages that replace
     * magento/* packages to remove them (yireo/magento2-replace-*). Other replaces count as declared.
     */
    private function isReplacement(Package $package, string $replacedPackage): bool
    {
        if (!str_starts_with($replacedPackage, MagentoDistributions::MAGENTO_VENDOR . '/')) {
            return true;
        }

        return MagentoDistributions::getOriginalName($package) === $replacedPackage;
    }

    public function getPackage(string $packageName): ?Package
    {
        return $this->getAllPackages()[$packageName] ?? null;
    }

    public function getPackageType(string $packageName): string
    {
        $package = $this->getPackage($packageName);
        return $package instanceof Package ? $package->getPackageType() : Package::UNKNOWN_PACKAGE_TYPE;
    }

    public function getAllProjectNamespaces(): array
    {
        if ($this->packagesNamespaceMap === []) {
            $this->getAllPackages();
        }

        return array_keys($this->packagesNamespaceMap);
    }
}
