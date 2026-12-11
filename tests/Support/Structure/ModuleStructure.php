<?php declare(strict_types=1);

namespace App\Tests\Support\Structure;

/**
 * What the structure tests ask of the source tree. The top-level directories of src/ are the
 * modules, Shared and Delivery; each of them wires itself and owns the schema named after it.
 */
final readonly class ModuleStructure
{
    /**
     * @return list<string> the absolute paths of the top-level directories of src/
     */
    public static function directories(): array
    {
        $directories = glob(\dirname(__DIR__, 3).'/src/*', \GLOB_ONLYDIR);

        return false === $directories ? [] : $directories;
    }

    /**
     * @return list<string>
     */
    public static function files(string $pattern): array
    {
        $files = glob($pattern);

        return false === $files ? [] : $files;
    }

    /**
     * The schema of a module, as the Makefile derives it: Leads is leads, CustomerCare is customer_care.
     */
    public static function schemaOf(string $directoryName): string
    {
        return strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $directoryName));
    }

    /**
     * The top-level directory of src/ a class lives in, or null for a class outside of it.
     *
     * @param class-string|string $class
     */
    public static function directoryOfClass(string $class): ?string
    {
        $parts = explode('\\', ltrim($class, '\\'));
        if (3 > \count($parts) || 'App' !== $parts[0]) {
            return null;
        }

        return is_dir(\dirname(__DIR__, 3).'/src/'.$parts[1]) ? $parts[1] : null;
    }

    /**
     * Whether a PHP file of the directory puts a #[Route] attribute on a class or a method.
     * Comments and strings do not count: the code is read as PHP reads it.
     */
    public static function hasController(string $directory): bool
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && 'php' === $file->getExtension() && self::declaresRoute((string) file_get_contents($file->getPathname()))) {
                return true;
            }
        }

        return false;
    }

    public static function declaresRoute(string $code): bool
    {
        $depth = 0;
        $expectsName = false;

        foreach (\PhpToken::tokenize($code) as $token) {
            if ($token->is(\T_ATTRIBUTE)) {
                $depth = 1;
                $expectsName = true;
                continue;
            }

            if (0 === $depth || $token->is([\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT])) {
                continue;
            }

            if ($token->is('[')) {
                ++$depth;
            } elseif ($token->is(']')) {
                --$depth;
            } elseif (1 === $depth && $token->is(',')) {
                $expectsName = true;
                continue;
            }

            if ($expectsName && 1 === $depth && $token->is([\T_STRING, \T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED])) {
                if ('Route' === basename(str_replace('\\', '/', $token->text))) {
                    return true;
                }
            }

            $expectsName = false;
        }

        return false;
    }

    /**
     * The code of a migration without its comments: what is left is what runs.
     */
    public static function withoutComments(string $code): string
    {
        $kept = '';
        foreach (\PhpToken::tokenize($code) as $token) {
            if (!$token->is([\T_COMMENT, \T_DOC_COMMENT])) {
                $kept .= $token->text;
            }
        }

        return $kept;
    }

    /**
     * The schemas, of those given, that a migration refers to: by qualifying a name with one
     * (`leads.lead`) or by creating, altering or dropping one.
     *
     * @param list<string> $schemas
     *
     * @return list<string>
     */
    public static function schemasNamedIn(string $migration, array $schemas): array
    {
        $code = self::withoutComments($migration);
        $named = [];
        foreach ($schemas as $schema) {
            $quoted = preg_quote($schema, '/');
            if (1 === preg_match('/(?<![\w.])"?'.$quoted.'"?\.(?=["\w])/i', $code) || 1 === preg_match('/\bSCHEMA\s+(?:IF\s+(?:NOT\s+)?EXISTS\s+)?"?'.$quoted.'\b/i', $code)) {
                $named[] = $schema;
            }
        }

        return $named;
    }
}
