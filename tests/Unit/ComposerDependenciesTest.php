<?php

declare(strict_types=1);

namespace AsimCreative\ApiResponse\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every Illuminate component imported in src/ must be declared in composer.json,
 * so the package installs cleanly without relying on another package to pull it in.
 */
final class ComposerDependenciesTest extends TestCase
{
    /**
     * Namespaces that ship only with laravel/framework (no standalone illuminate/* package).
     * They are used for type hints that a full Laravel application always provides.
     */
    private const FRAMEWORK_ONLY = ['Foundation'];

    public function test_every_imported_illuminate_component_is_required(): void
    {
        $root = dirname(__DIR__, 2);
        $composer = json_decode((string) file_get_contents($root.'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $required = array_keys($composer['require']);

        $components = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/src', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all('/^use Illuminate\\\\([A-Za-z]+)\\\\/m', (string) file_get_contents($file->getPathname()), $matches);

            foreach ($matches[1] as $component) {
                $components[$component] = true;
            }
        }

        $this->assertNotEmpty($components);

        foreach (array_keys($components) as $component) {
            if (in_array($component, self::FRAMEWORK_ONLY, true)) {
                continue;
            }

            $package = 'illuminate/'.strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $component));

            $this->assertContains($package, $required, "src/ imports Illuminate\\{$component} but composer.json does not require {$package}.");
        }
    }
}
