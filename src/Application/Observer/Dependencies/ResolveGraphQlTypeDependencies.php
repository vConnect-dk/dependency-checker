<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Application\Observer\Dependencies;

use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Dependency;
use Vconnect\IntegrityChecker\Analysis\Service\Dependencies\Scanner\GraphQl\GraphQlSchemaDependencyProvider;
use Vconnect\IntegrityChecker\Application\Framework\Events\ObserverInterface;
use Vconnect\IntegrityChecker\Domain\Package;

/**
 * After all scanners ran: resolve GraphQL types the package does not declare a declarer for yet, preferring
 * declarers other scanners already found (see GraphQlSchemaDependencyProvider::resolvePendingDependencies()).
 */
class ResolveGraphQlTypeDependencies implements ObserverInterface
{
    public function __construct(
        private readonly GraphQlSchemaDependencyProvider $dependencyProvider
    ) {
    }

    public function execute(array $eventData): void
    {
        /** @var Package $package */
        $package = $eventData['package'];
        /** @var Dependency $dependencies */
        $dependencies = $eventData['dependencies'];

        $this->dependencyProvider->resolvePendingDependencies($package, $dependencies);
    }
}
