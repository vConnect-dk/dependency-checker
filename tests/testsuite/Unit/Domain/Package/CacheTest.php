<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\Unit\Domain\Package;

use PHPUnit\Framework\TestCase;
use Vconnect\IntegrityChecker\Application\Filesystem\DirectoryRegistry;
use Vconnect\IntegrityChecker\Domain\Package\Cache;
use Vconnect\IntegrityChecker\Domain\Package\Cache\ChecksumCalculator;

class CacheTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/integrity-checker-cache-test-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->root . 'vendor/composer', 0777, true);
        file_put_contents($this->root . 'vendor/composer/installed.php', '<?php return ["v1"];');
        DirectoryRegistry::setRoot($this->root);
    }

    protected function tearDown(): void
    {
        (new Cache(new ChecksumCalculator('1.0.0')))->clear();
        unlink($this->root . 'vendor/composer/installed.php');
        rmdir($this->root . 'vendor/composer');
        rmdir($this->root . 'vendor');
        @rmdir($this->root . 'var/cache');
        @rmdir($this->root . 'var');
        rmdir($this->root);
        DirectoryRegistry::reset();
    }

    public function testSavedPackagesAreLoadedBack(): void
    {
        $cache = new Cache(new ChecksumCalculator('1.0.0'));
        $this->assertFalse($cache->hasCache());

        $cache->save(['vendor/a' => ['name' => 'vendor/a']]);

        $this->assertTrue($cache->hasCache());
        $this->assertSame(['vendor/a' => ['name' => 'vendor/a']], $cache->loadCache());
    }

    public function testCacheIsInvalidAfterVendorPackagesChange(): void
    {
        (new Cache(new ChecksumCalculator('1.0.0')))->save(['vendor/a' => 'a']);

        file_put_contents($this->root . 'vendor/composer/installed.php', '<?php return ["v2"];');

        $this->assertFalse((new Cache(new ChecksumCalculator('1.0.0')))->hasCache());
    }

    public function testCacheIsInvalidAfterToolUpgrade(): void
    {
        (new Cache(new ChecksumCalculator('1.0.0')))->save(['vendor/a' => 'a']);

        // Serialized Package objects from an older integrity-checker version must not be unserialized.
        $this->assertFalse((new Cache(new ChecksumCalculator('2.0.0')))->hasCache());
    }
}
