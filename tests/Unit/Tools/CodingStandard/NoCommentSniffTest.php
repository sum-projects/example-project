<?php declare(strict_types=1);

namespace App\Tests\Unit\Tools\CodingStandard;

use App\Tools\CodingStandard\NoCommentSniff;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class NoCommentSniffTest extends TestCase
{
    private const string SNIFF = NoCommentSniff::class;
    private const string HEADER = "<?php declare(strict_types=1);\n\n";

    private static string $directory;

    /**
     * @var array<string, list<string>>
     */
    private static array $sourcesByFixture = [];

    #[Override]
    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir().'/no-comment-sniff-'.bin2hex(random_bytes(4));
        new Filesystem()->mkdir(self::$directory);

        foreach (self::fixtures() as $name => $body) {
            file_put_contents(self::$directory.'/'.$name.'.php', self::HEADER.$body);
        }

        self::$sourcesByFixture = self::check();
    }

    #[Override]
    public static function tearDownAfterClass(): void
    {
        new Filesystem()->remove(self::$directory);
    }

    #[DataProvider('reportedFixtures')]
    public function test_it_reports(string $fixture, string $source): void
    {
        self::assertSame([$source], self::$sourcesByFixture[$fixture] ?? []);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function reportedFixtures(): iterable
    {
        $comment = self::SNIFF.'.Comment';
        $description = self::SNIFF.'.Description';
        $tag = self::SNIFF.'.Tag';

        yield 'a double slash comment' => ['double_slash', $comment];
        yield 'a hash comment' => ['hash', $comment];
        yield 'a block comment' => ['block', $comment];
        yield 'a doc comment with a summary' => ['summary', $description];
        yield 'a doc comment with a summary and a type tag' => ['summary_with_tag', $description];
        yield 'an internal tag' => ['internal_tag', $tag];
        yield 'a see tag' => ['see_tag', $tag];
        yield 'a phpstan ignore tag' => ['phpstan_ignore_tag', $tag];
        yield 'prose after a param type' => ['param_prose', $description];
        yield 'prose after a return type' => ['return_prose', $description];
        yield 'prose after a throws type' => ['throws_prose', $description];
        yield 'prose after a var type' => ['var_prose', $description];
    }

    public function test_it_accepts_doc_comments_that_declare_types_only(): void
    {
        self::assertSame([], self::$sourcesByFixture['types_only'] ?? []);
    }

    /**
     * @return array<string, string>
     */
    private static function fixtures(): array
    {
        return [
            'double_slash' => "// explains\nfinal class A {}\n",
            'hash' => "# explains\nfinal class A {}\n",
            'block' => "/* explains */\nfinal class A {}\n",
            'summary' => "/**\n * Does things.\n */\nfinal class A {}\n",
            'summary_with_tag' => "final class A\n{\n    /**\n     * Does things.\n     *\n     * @return list<int>\n     */\n    public function f(): array\n    {\n        return [];\n    }\n}\n",
            'internal_tag' => "/**\n * @internal\n */\nfinal class A {}\n",
            'see_tag' => "/**\n * @see https://example.com\n */\nfinal class A {}\n",
            'phpstan_ignore_tag' => "final class A\n{\n    /**\n     * @phpstan-ignore return.type\n     */\n    public function f(): int\n    {\n        return 1;\n    }\n}\n",
            'param_prose' => "final class A\n{\n    /**\n     * @param list<int> \$ids the identifiers\n     */\n    public function f(array \$ids): void\n    {\n    }\n}\n",
            'return_prose' => "final class A\n{\n    /**\n     * @return list<int> the identifiers\n     */\n    public function f(): array\n    {\n        return [];\n    }\n}\n",
            'throws_prose' => "final class A\n{\n    /**\n     * @throws \\RuntimeException when it fails\n     */\n    public function f(): void\n    {\n    }\n}\n",
            'var_prose' => "final class A\n{\n    /**\n     * @var list<int> the identifiers\n     */\n    public array \$ids = [];\n}\n",
            'types_only' => "/**\n * @template T of object\n * @template-covariant U\n * @extends \\ArrayObject<int, T>\n * @implements \\IteratorAggregate<int, U>\n */\nabstract class A extends \\ArrayObject implements \\IteratorAggregate\n{\n    /**\n     * @var list<int>\n     */\n    public array \$ids = [];\n\n    /**\n     * @param list<int> \$ids\n     * @phpstan-param non-empty-list<int> \$ids\n     * @phpstan-return list<int>\n     * @return list<int>\n     * @throws \\RuntimeException\n     */\n    public function f(array \$ids): array\n    {\n        return \$ids;\n    }\n}\n",
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private static function check(): array
    {
        $root = \dirname(__DIR__, 4);
        $process = new Process([
            $root.'/vendor/bin/ecs',
            'check',
            '--no-blink',
            '--no-progress-bar',
            '--clear-cache',
            '--output-format=json',
            '--config='.$root.'/tests/Support/CodingStandard/no-comment-ecs.php',
            self::$directory,
        ], $root);
        $process->run();

        /** @var array{files?: array<string, array{errors: list<array{source_class: string}>}>} $report */
        $report = json_decode($process->getOutput(), true, 512, \JSON_THROW_ON_ERROR);
        $sourcesByFixture = [];
        foreach ($report['files'] ?? [] as $path => $file) {
            foreach ($file['errors'] as $error) {
                $sourcesByFixture[basename($path, '.php')][] = $error['source_class'];
            }
        }

        return $sourcesByFixture;
    }
}
