<?php declare(strict_types=1);

namespace App\Tests\Unit\Tools\PHPStan;

use Closure;
use PHPUnit\Framework\Attributes\After;
use Symfony\Component\Filesystem\Filesystem;

trait WritesSources
{
    private ?string $sourceDirectory = null;

    /**
     * @var array<string, string>
     */
    private array $sourceFilesByClass = [];

    private ?Closure $sourceAutoloader = null;

    private function source(string $name, string $body): string
    {
        $this->sourceDirectory ??= sys_get_temp_dir().'/phpstan-rule-'.bin2hex(random_bytes(4));
        new Filesystem()->mkdir($this->sourceDirectory);

        $path = $this->sourceDirectory.'/'.$name.'.php';
        file_put_contents($path, "<?php declare(strict_types=1);\n\n".$body."\n");

        foreach ($this->declaredClasses($body) as $class) {
            $this->sourceFilesByClass[$class] = $path;
        }

        $this->registerSourceAutoloader();

        return $path;
    }

    /**
     * @return list<string>
     */
    private function declaredClasses(string $body): array
    {
        preg_match_all('/^namespace ([^;]+);|^(?:(?:final|abstract|readonly) )*(?:class|interface|trait|enum) (\w+)/m', $body, $matches, \PREG_SET_ORDER);

        $namespace = '';
        $classes = [];
        foreach ($matches as $match) {
            if (isset($match[2])) {
                $classes[] = $namespace.'\\'.$match[2];
            } else {
                $namespace = $match[1] ?? '';
            }
        }

        return $classes;
    }

    private function registerSourceAutoloader(): void
    {
        if (null !== $this->sourceAutoloader) {
            return;
        }

        $this->sourceAutoloader = function (string $class): void {
            if (isset($this->sourceFilesByClass[$class])) {
                require $this->sourceFilesByClass[$class];
            }
        };
        spl_autoload_register($this->sourceAutoloader);
    }

    #[After]
    protected function removeSources(): void
    {
        if (null !== $this->sourceAutoloader) {
            spl_autoload_unregister($this->sourceAutoloader);
        }

        if (null !== $this->sourceDirectory) {
            new Filesystem()->remove($this->sourceDirectory);
        }
    }
}
