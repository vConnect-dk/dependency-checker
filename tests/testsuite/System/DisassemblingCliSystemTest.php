<?php

declare(strict_types=1);

namespace Vconnect\IntegrityChecker\Tests\System;

/**
 * System tests for bin/disassembling: exact CLI output (+ exit code) vs tests/fixtures/system/.
 */
class DisassemblingCliSystemTest extends CliSystemTestCase
{
    private string $bin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bin = $this->resolveBin('disassembling');
    }

    /**
     * Full roadmap covers every installed package, so only the sandbox's own modules are compared:
     * a vendor (Mage-OS) upgrade must not break this test, a change in how testvendor/* is layered must.
     */
    public function testCliWithoutExplainPlacesTestVendorModulesInExpectedLayers(): void
    {
        $cmd = sprintf(
            'php %s %s -nc',
            escapeshellarg($this->bin),
            escapeshellarg($this->sandboxRoot)
        );

        [$output, $exitCode] = $this->runCli($cmd);

        $this->assertSame(0, $exitCode, $output);
        $layers = $this->parseLayers($output);
        $this->assertGreaterThan(1, count($layers), 'Roadmap must contain several layers. Output: ' . $output);
        $this->assertSame(
            [
                1 => ['testvendor/clean', 'testvendor/dependent'],
                2 => ['testvendor/base'],
            ],
            $this->filterPackages($layers, 'testvendor/')
        );
    }

    /**
     * The roadmap is a list of composer "replace" entries. Removing a Mage-OS fork also needs a replace of the
     * magento/* package it replaces, otherwise a package requiring the magento/* name installs the original
     * back. So each listed fork is followed by its magento/* name in a later layer, never the other way round.
     */
    public function testCliListsMagentoNameOfEachRemovedMageOsForkInALaterLayer(): void
    {
        [$output, $exitCode] = $this->runCli(
            sprintf('php %s %s -nc', escapeshellarg($this->bin), escapeshellarg($this->sandboxRoot))
        );
        $this->assertSame(0, $exitCode, $output);

        $layerByPackage = [];
        foreach ($this->parseLayers($output) as $layer => $packages) {
            foreach ($packages as $package) {
                $layerByPackage[$package] = $layer;
            }
        }

        $pairs = 0;
        foreach ($layerByPackage as $package => $layer) {
            if (!str_starts_with($package, 'magento/')) {
                continue;
            }
            $fork = 'mage-os/' . substr($package, strlen('magento/'));
            $this->assertArrayHasKey($fork, $layerByPackage, sprintf('%s is listed without its fork', $package));
            $this->assertGreaterThan($layerByPackage[$fork], $layer, sprintf('%s must come after %s', $package, $fork));
            $pairs++;
        }
        $this->assertGreaterThan(0, $pairs, 'Roadmap must contain removable Mage-OS forks. Output: ' . $output);
    }

    /**
     * @return array<int, list<string>> layer number => package names, in output order
     */
    private function parseLayers(string $output): array
    {
        $layers = [];
        $layer = null;
        foreach (explode("\n", $this->normalizeCliOutput($output)) as $line) {
            if (preg_match('/^Layer (\d+)$/', $line, $matches)) {
                $layer = (int) $matches[1];
                $layers[$layer] = [];
            } elseif ($layer !== null && preg_match('/^\t"(?<package>[^"]+)": "\*",$/', $line, $matches)) {
                $layers[$layer][] = $matches['package'];
            }
        }

        return $layers;
    }

    /**
     * @param array<int, list<string>> $layers
     * @return array<int, list<string>>
     */
    private function filterPackages(array $layers, string $prefix): array
    {
        $filtered = [];
        foreach ($layers as $layer => $packages) {
            $matched = array_values(array_filter($packages, fn (string $package): bool => str_starts_with($package, $prefix)));
            if ($matched !== []) {
                $filtered[$layer] = $matched;
            }
        }

        return $filtered;
    }

    public function testCliWithExplainForKnownModuleMatchesFixture(): void
    {
        $cmd = sprintf(
            'php %s %s -e testvendor/dependent -nc',
            escapeshellarg($this->bin),
            escapeshellarg($this->sandboxRoot)
        );

        [$output, $exitCode] = $this->runCli($cmd);

        $this->assertCliMatchesFixture(
            $output,
            $exitCode,
            'disassembling_explain_dependent.txt',
            'disassembling_explain_dependent.exit'
        );
    }

    public function testCliWithExplainForNonExistentModuleMatchesFixture(): void
    {
        $cmd = sprintf(
            'php %s %s -e nonexistent/vendor/module -nc',
            escapeshellarg($this->bin),
            escapeshellarg($this->sandboxRoot)
        );

        [$output, $exitCode] = $this->runCli($cmd);

        $this->assertCliMatchesFixture(
            $output,
            $exitCode,
            'disassembling_explain_missing.txt',
            'disassembling_explain_missing.exit'
        );
    }

    public function testCliWithWhitelistExplainMatchesFixture(): void
    {
        $cmd = sprintf(
            'php %s %s -w testvendor/base -e testvendor/base -nc',
            escapeshellarg($this->bin),
            escapeshellarg($this->sandboxRoot)
        );

        [$output, $exitCode] = $this->runCli($cmd);

        $this->assertCliMatchesFixture(
            $output,
            $exitCode,
            'disassembling_explain_whitelisted_base.txt',
            'disassembling_explain_whitelisted_base.exit'
        );
    }
}
