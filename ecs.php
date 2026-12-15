<?php declare(strict_types=1);

use App\Tools\CodingStandard\NoCommentSniff;
use PhpCsFixer\FixerFactory;
use PhpCsFixer\RuleSet\RuleSet;
use PhpCsFixerCustomFixers\Fixer\DeclareAfterOpeningTagFixer;
use PhpCsFixerCustomFixers\Fixer\NoDoctrineMigrationsGeneratedCommentFixer;
use PhpCsFixerCustomFixers\Fixers;
use SlevomatCodingStandard\Sniffs\Classes\RequireAbstractOrFinalSniff;
use Symplify\EasyCodingStandard\Config\ECSConfig;

// The PHP-CS-Fixer rule sets, expanded here into their fixers because ECS no longer loads sets by name.
// The migration sets follow the PHP and PHPUnit versions required in composer.json.
$phpCsFixerRules = new RuleSet([
    '@PER-CS' => true,
    '@Symfony' => true,
    '@autoPHPMigration' => true,
    '@autoPHPMigration:risky' => true,
    '@autoPHPUnitMigration:risky' => true,
    'declare_strict_types' => true,
    'ordered_imports' => true,
    'php_unit_method_casing' => ['case' => 'snake_case'],
    // Global classes are imported like any other; functions and constants keep the leading
    // backslash, which lets OPcache resolve a native function at compile time.
    'global_namespace_import' => ['import_classes' => true, 'import_constants' => false, 'import_functions' => false],
    // Project style: "<?php declare(strict_types=1);" on the opening line.
    // The two stock rules would move the declaration back to its own line.
    'blank_line_after_opening_tag' => false,
    'linebreak_after_opening_tag' => false,
    DeclareAfterOpeningTagFixer::name() => true,
    // A generated migration arrives with comments that `make migration` removes.
    NoDoctrineMigrationsGeneratedCommentFixer::name() => true,
]);

$rules = [
    NoCommentSniff::class,
    // D2: every class is final unless it is abstract.
    RequireAbstractOrFinalSniff::class,
];
$configuredRules = [];

$fixers = new FixerFactory()
    ->registerBuiltInFixers()
    ->registerCustomFixers(new Fixers())
    ->useRuleSet($phpCsFixerRules)
    ->getFixers();

foreach ($fixers as $fixer) {
    $configuration = $phpCsFixerRules->getRuleConfiguration($fixer->getName());
    if (null === $configuration) {
        $rules[] = $fixer::class;
    } else {
        $configuredRules[$fixer::class] = $configuration;
    }
}

$config = ECSConfig::configure()
    ->withPaths([__DIR__, __DIR__.'/bin/console', __DIR__.'/bin/phpunit'])
    ->withSkip([
        __DIR__.'/var',
        __DIR__.'/vendor',
        __DIR__.'/.git',
        __DIR__.'/.idea',
        __DIR__.'/.claude',
        // Generated and overwritten by Symfony Flex.
        __DIR__.'/config/bundles.php',
        __DIR__.'/config/reference.php',
        // Code explains itself (ADR 0023). Configuration has no names to do so and keeps its comments.
        NoCommentSniff::class => [
            __DIR__.'/bin',
            __DIR__.'/config',
            __DIR__.'/public',
            __DIR__.'/deptrac.php',
            __DIR__.'/ecs.php',
            __DIR__.'/rector.php',
        ],
    ])
    ->withCache(__DIR__.'/var/ecs')
    ->withRules($rules);

foreach ($configuredRules as $fixer => $configuration) {
    $config->withConfiguredRule($fixer, $configuration);
}

return $config;
