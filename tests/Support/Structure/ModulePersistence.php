<?php declare(strict_types=1);

namespace App\Tests\Support\Structure;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ManyToManyOwningSideMapping;

final readonly class ModulePersistence
{
    /**
     * @return list<string>
     */
    public static function foreignKeysBetweenSchemas(Connection $connection): array
    {
        /** @var list<string> $keys */
        $keys = $connection->fetchFirstColumn(<<<'SQL'
            SELECT from_ns.nspname || '.' || from_table.relname || ' -> ' || to_ns.nspname || '.' || to_table.relname
            FROM pg_constraint constraint_
            JOIN pg_class from_table ON from_table.oid = constraint_.conrelid
            JOIN pg_namespace from_ns ON from_ns.oid = from_table.relnamespace
            JOIN pg_class to_table ON to_table.oid = constraint_.confrelid
            JOIN pg_namespace to_ns ON to_ns.oid = to_table.relnamespace
            WHERE constraint_.contype = 'f' AND from_ns.oid <> to_ns.oid
            ORDER BY 1
            SQL);

        return $keys;
    }

    /**
     * @param list<ClassMetadata<object>> $metadata
     *
     * @return list<string>
     */
    public static function associationsBetweenModules(array $metadata): array
    {
        $found = [];
        foreach ($metadata as $entity) {
            foreach ($entity->getAssociationMappings() as $field => $association) {
                if (self::topLevelOf($entity->getName()) !== self::topLevelOf($association->targetEntity)) {
                    $found[] = \sprintf('%s.%s -> %s', $entity->getName(), $field, $association->targetEntity);
                }
            }
        }

        return $found;
    }

    /**
     * @param list<ClassMetadata<object>> $metadata
     *
     * @return list<string>
     */
    public static function tablesOutsideTheSchemaOf(string $directoryName, array $metadata): array
    {
        $schema = ModuleStructure::schemaOf($directoryName);
        $found = [];

        foreach ($metadata as $entity) {
            if ($directoryName !== ModuleStructure::directoryOfClass($entity->getName()) || $entity->isMappedSuperclass || $entity->isEmbeddedClass) {
                continue;
            }

            if ($schema !== $entity->getSchemaName()) {
                $found[] = \sprintf('%s: %s.%s, expected the schema "%s"', $entity->getName(), $entity->getSchemaName() ?? '(none)', $entity->getTableName(), $schema);
            }

            foreach ($entity->getAssociationMappings() as $field => $association) {
                if ($association instanceof ManyToManyOwningSideMapping && !str_starts_with($association->joinTable->name, $schema.'.')) {
                    $found[] = \sprintf('%s.%s: join table %s, expected the schema "%s"', $entity->getName(), $field, $association->joinTable->name, $schema);
                }
            }
        }

        return $found;
    }

    /**
     * @return array<string, string>
     */
    public static function migrationsNamingAnotherSchema(string $directory): array
    {
        $own = basename($directory);
        $others = [];
        foreach (ModuleStructure::directories() as $other) {
            if (basename($other) !== $own) {
                $others[] = ModuleStructure::schemaOf(basename($other));
            }
        }

        $found = [];
        foreach (ModuleStructure::files($directory.'/Infrastructure/Persistence/Migrations/*.php') as $migration) {
            $named = ModuleStructure::schemasNamedIn((string) file_get_contents($migration), $others);
            if ([] !== $named) {
                $found[$migration] = implode(', ', $named);
            }
        }

        return $found;
    }

    private static function topLevelOf(string $class): string
    {
        return explode('\\', ltrim($class, '\\'))[1] ?? '';
    }
}
