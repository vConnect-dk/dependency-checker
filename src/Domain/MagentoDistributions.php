<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Domain;

/**
 * Known Magento distributions and how their packages map to the original magento/* packages.
 *
 * A fork package is recognized by its vendor plus a composer "replace" of the magento/* package with the
 * same short name (mage-os/module-catalog replaces magento/module-catalog). A package that only replaces
 * magento/* packages to remove them (e.g. yireo/magento2-replace-inventory) is not a fork.
 *
 * To support another distribution, add its vendor to FORK_VENDORS.
 */
final class MagentoDistributions
{
    public const string MAGENTO_VENDOR = 'magento';

    /**
     * Vendors whose packages replace magento/* packages one-to-one under the same short name.
     */
    public const array FORK_VENDORS = [
        'mage-os',
    ];

    /**
     * A package of Magento itself or of a known distribution: magento/* packages and every package of a fork
     * vendor, including distribution-only modules without a magento/* counterpart (mage-os/module-aeo).
     */
    public static function isCorePackage(Package $package): bool
    {
        $vendor = strstr($package->getName(), '/', true);

        return $vendor === self::MAGENTO_VENDOR || in_array($vendor, self::FORK_VENDORS, true);
    }

    /**
     * Name of the original magento/* package the package is or forks: its own name for magento/* packages,
     * the replaced magento/* package for a known distribution fork, otherwise null.
     */
    public static function getOriginalName(Package $package): ?string
    {
        $packageName = $package->getName();
        [$vendor, $shortName] = array_pad(explode('/', $packageName, 2), 2, '');
        if ($vendor === self::MAGENTO_VENDOR) {
            return $packageName;
        }

        if (!in_array($vendor, self::FORK_VENDORS, true)) {
            return null;
        }

        $magentoName = self::MAGENTO_VENDOR . '/' . $shortName;

        return in_array($magentoName, $package->getComposerReplacePackages(), true) ? $magentoName : null;
    }

    /**
     * A distribution fork of a magento/* package (mage-os/module-catalog forks magento/module-catalog).
     */
    public static function isFork(Package $package): bool
    {
        $originalName = self::getOriginalName($package);

        return $originalName !== null && $originalName !== $package->getName();
    }
}
