<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Integration;

use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\DbDDL;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\DbSchema;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\DependenciesScannerInterface;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\GraphQlSchema;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\Layouts;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\PhpFiles;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\QueueConfig;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\Routes;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\XmlConfigFiles;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\ScannerPool;
use Vconnect\IntegrityChecker\Application\Framework\Events\Manager;

/**
 * Integration test: ScannerPool is wired via DI with every scanner implementation,
 * and each scanner can execute against a real sandbox package without errors.
 */
class ScannerPoolIntegrationTest extends SandboxIntegrationTestCase
{
    /** @var list<class-string<DependenciesScannerInterface>> */
    private const EXPECTED_SCANNERS = [
        PhpFiles::class,
        XmlConfigFiles::class,
        DbSchema::class,
        QueueConfig::class,
        GraphQlSchema::class,
        DbDDL::class,
        Routes::class,
        Layouts::class,
    ];

    public function testPoolContainsAllExpectedScannerTypesFromDi(): void
    {
        /** @var ScannerPool $pool */
        $pool = $this->container->get(ScannerPool::class);

        $resolvedClasses = [];
        foreach ($pool as $scanner) {
            $this->assertInstanceOf(DependenciesScannerInterface::class, $scanner);
            $resolvedClasses[] = $scanner::class;
        }

        $this->assertSame(
            self::EXPECTED_SCANNERS,
            $resolvedClasses,
            'ScannerPool must contain exactly the scanners registered in di.php, in order'
        );
    }

    /**
     * DbDDL and Routes read data collected by observers during the PhpFiles scan, so they only work
     * when the pool runs PhpFiles first. Running the pool in DI order must give every scanner its result.
     */
    public function testPoolOrderFeedsObserverBasedScannersOnSandboxDependentPackage(): void
    {
        $package = $this->getFixturePackage(self::FIXTURE_DEPENDENT);

        /** @var ScannerPool $pool */
        $pool = $this->container->get(ScannerPool::class);

        $results = [];
        foreach ($pool as $scanner) {
            $result = $scanner->lookupDependencies($package);
            $results[$scanner::class] = [
                'hard' => $this->hardDeps($result),
                'soft' => $this->softDeps($result),
            ];
        }

        $base = [self::FIXTURE_BASE];
        $this->assertSame(['mage-os/framework', self::FIXTURE_BASE], $results[PhpFiles::class]['hard']);
        $this->assertSame($base, $results[PhpFiles::class]['soft'], 'plugin on Base service');
        $this->assertSame($base, $results[XmlConfigFiles::class]['hard']);
        $this->assertSame($base, $results[DbSchema::class]['hard']);
        $this->assertSame(['mage-os/module-mysql-mq'], $results[QueueConfig::class]['hard']);
        // Dependent declares no declarer of BaseType: resolved after the scan, see testLookupDependenciesResolvesPendingGraphQlTypesAfterTheScan()
        $this->assertSame([], $results[GraphQlSchema::class]['hard']);
        $this->assertSame([], $results[GraphQlSchema::class]['soft']);
        $this->assertSame($base, $results[DbDDL::class]['hard'], 'needs PhpFiles observers');
        $this->assertSame($base, $results[Routes::class]['hard'], 'needs PhpFiles observers');
        $this->assertSame($base, $results[Layouts::class]['hard']);
    }

    /**
     * lookupDependencies() runs every scanner and then the after-scan event, where the GraphQL types the
     * package does not declare a declarer for are resolved against all scanners' findings.
     */
    public function testLookupDependenciesResolvesPendingGraphQlTypesAfterTheScan(): void
    {
        /** @var ScannerPool $pool */
        $pool = $this->container->get(ScannerPool::class);
        $dependent = $this->getFixturePackage(self::FIXTURE_DEPENDENT);

        $this->assertContains(self::FIXTURE_BASE, $pool->lookupDependencies($dependent)->getHardDependencies());

        // Only the GraphQL scanner plus the event: BaseType is declared by Base (@doc) and Dependent.
        /** @var GraphQlSchema $scanner */
        $scanner = $this->container->get(GraphQlSchema::class);
        $graphQlOnly = new ScannerPool([$scanner], $this->container->get(Manager::class));

        $this->assertSame([self::FIXTURE_BASE], array_values($graphQlOnly->lookupDependencies($dependent)->getHardDependencies()));
        $base = $graphQlOnly->lookupDependencies($this->getFixturePackage(self::FIXTURE_BASE));
        $this->assertSame([], $base->getHardDependencies(), 'Base owns BaseType: no dependency on Dependent');
        $this->assertSame([], $base->getSoftDependencies());
    }
}
