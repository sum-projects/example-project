<?php declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\Structure\ModuleStructure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The application imports the configuration of every top-level directory of src/
 * by file name pattern, and a file the pattern does not match is skipped without
 * an error. These tests turn such a file into a failure.
 */
final class ModuleConfigurationTest extends TestCase
{
    private const string IMPORTED = '#^(services\.yaml|routes\.yaml|packages/[^/]+\.yaml)$#';

    #[DataProvider('provideTopLevelDirectories')]
    public function test_a_top_level_directory_of_src_wires_its_own_services(string $directory): void
    {
        self::assertFileExists($directory.'/config/services.yaml');
    }

    #[DataProvider('provideTopLevelDirectories')]
    public function test_a_config_directory_holds_only_files_the_application_imports(string $directory): void
    {
        $config = $directory.'/config';
        self::assertDirectoryExists($config);

        $skipped = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($config, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $relative = substr($file->getPathname(), \strlen($config) + 1);
            if (1 !== preg_match(self::IMPORTED, $relative)) {
                $skipped[] = $relative;
            }
        }

        self::assertSame([], $skipped, 'These files are never loaded; see docs/03-architecture.md ("Module configuration").');
    }

    #[DataProvider('provideTopLevelDirectories')]
    public function test_a_directory_with_a_controller_declares_its_routes(string $directory): void
    {
        if (!ModuleStructure::hasController($directory)) {
            // Nothing to route: the directory legitimately has no routes.yaml.
            $this->addToAssertionCount(1);

            return;
        }

        self::assertFileExists($directory.'/config/routes.yaml', 'A controller is never reached without the routes of its directory; see docs/03-architecture.md ("Module configuration").');
    }

    public function test_the_controllers_of_the_application_are_found(): void
    {
        $withControllers = array_filter(ModuleStructure::directories(), ModuleStructure::hasController(...));

        self::assertNotSame([], $withControllers, 'No directory has a controller; the check above had nothing to look at.');
    }

    public function test_a_controller_is_found_by_its_route_attribute(): void
    {
        self::assertTrue(ModuleStructure::declaresRoute("<?php\nfinal class A { #[Route('/a', methods: ['GET'])] public function __invoke() {} }"));
        self::assertTrue(ModuleStructure::declaresRoute("<?php\n#[\\Symfony\\Component\\Routing\\Attribute\\Route('/a')]\nfinal class A {}"));
        self::assertTrue(ModuleStructure::declaresRoute("<?php\n#[AsController, Route('/a')]\nfinal class A {}"));
        self::assertTrue(ModuleStructure::declaresRoute("<?php\n#[Route]\nfinal class A {}"));
    }

    public function test_a_class_without_a_route_attribute_is_no_controller(): void
    {
        self::assertFalse(ModuleStructure::declaresRoute("<?php\n// #[Route('/a')]\n/* #[Route('/b')] */\nfinal class A { public string \$s = '#[Route(1)]'; #[Deprecated] public function f(array \$route = ['Route']) {} }"));
        self::assertFalse(ModuleStructure::declaresRoute("<?php\n#[RouteLoader]\nfinal class A {}"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTopLevelDirectories(): iterable
    {
        $directories = glob(\dirname(__DIR__, 2).'/src/*', \GLOB_ONLYDIR);

        foreach (false === $directories ? [] : $directories as $directory) {
            yield basename($directory) => [$directory];
        }
    }
}
