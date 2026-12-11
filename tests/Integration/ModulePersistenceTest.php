<?php declare(strict_types=1);

namespace App\Tests\Integration;

use App\Leads\Domain\Lead;
use App\Leads\Domain\PersonName;
use App\Shared\Domain\Money;
use App\Tests\Support\RollsBackTransaction;
use App\Tests\Support\SharedKernelTestCase;
use App\Tests\Support\Structure\ModulePersistence;
use App\Tests\Support\Structure\ModuleStructure;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * B2 and B3 as far as the database and the mappings show them: modules share no foreign key and no
 * association, and each owns the schema named after it and the migrations that touch it.
 */
final class ModulePersistenceTest extends SharedKernelTestCase
{
    use RollsBackTransaction;

    private string $scratch = '';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->beginRollbackTransaction();
    }

    protected function tearDown(): void
    {
        if ('' !== $this->scratch) {
            foreach (ModuleStructure::files($this->scratch.'/Infrastructure/Persistence/Migrations/*') as $file) {
                unlink($file);
            }
            @rmdir($this->scratch.'/Infrastructure/Persistence/Migrations');
            @rmdir($this->scratch.'/Infrastructure/Persistence');
            @rmdir($this->scratch.'/Infrastructure');
            @rmdir($this->scratch);
            @rmdir(\dirname($this->scratch));
        }

        parent::tearDown();
    }

    public function test_no_foreign_key_in_the_database_connects_two_schemas(): void
    {
        $this->connection()->executeStatement('SELECT 1'); // the connection is open and migrated

        self::assertSame([], ModulePersistence::foreignKeysBetweenSchemas($this->connection()));
    }

    public function test_the_check_for_foreign_keys_sees_one_that_connects_two_schemas(): void
    {
        $this->connection()->executeStatement('CREATE SCHEMA tests_first');
        $this->connection()->executeStatement('CREATE SCHEMA tests_second');
        $this->connection()->executeStatement('CREATE TABLE tests_first.parent (id INT PRIMARY KEY)');
        $this->connection()->executeStatement('CREATE TABLE tests_second.child (parent_id INT REFERENCES tests_first.parent (id))');

        self::assertSame(['tests_second.child -> tests_first.parent'], ModulePersistence::foreignKeysBetweenSchemas($this->connection()));
    }

    public function test_the_check_for_foreign_keys_lets_a_key_inside_one_schema_pass(): void
    {
        $this->connection()->executeStatement('CREATE SCHEMA tests_first');
        $this->connection()->executeStatement('CREATE TABLE tests_first.parent (id INT PRIMARY KEY)');
        $this->connection()->executeStatement('CREATE TABLE tests_first.child (parent_id INT REFERENCES tests_first.parent (id))');

        self::assertSame([], ModulePersistence::foreignKeysBetweenSchemas($this->connection()));
    }

    public function test_the_database_has_the_schema_of_each_directory_that_has_migrations(): void
    {
        $checked = 0;
        foreach (ModuleStructure::directories() as $directory) {
            if ([] === ModuleStructure::files($directory.'/Infrastructure/Persistence/Migrations/*.php')) {
                continue;
            }

            self::assertSame(1, $this->connection()->fetchOne('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ?', [ModuleStructure::schemaOf(basename($directory))]), basename($directory));
            ++$checked;
        }

        self::assertGreaterThan(0, $checked, 'No directory has migrations; the check had nothing to look at.');
    }

    public function test_no_association_of_the_mapping_targets_an_entity_of_another_top_level_directory(): void
    {
        $metadata = $this->metadata();

        self::assertNotSame([], $metadata, 'The ORM maps no entity; the check had nothing to look at.');
        self::assertSame([], ModulePersistence::associationsBetweenModules($metadata));
    }

    public function test_the_check_for_associations_sees_one_that_targets_another_modules_entity(): void
    {
        $entity = new ClassMetadata(Lead::class);
        $entity->mapManyToOne(['fieldName' => 'customer', 'targetEntity' => Money::class]);

        self::assertSame([Lead::class.'.customer -> '.Money::class], ModulePersistence::associationsBetweenModules([$entity]));
    }

    public function test_the_check_for_associations_lets_one_inside_a_module_pass(): void
    {
        $entity = new ClassMetadata(Lead::class);
        $entity->mapManyToOne(['fieldName' => 'note', 'targetEntity' => PersonName::class]);

        self::assertSame([], ModulePersistence::associationsBetweenModules([$entity]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideDirectories(): iterable
    {
        foreach (ModuleStructure::directories() as $directory) {
            yield basename($directory) => [basename($directory)];
        }
    }

    #[DataProvider('provideDirectories')]
    public function test_every_mapped_table_of_a_directory_is_in_the_schema_named_after_it(string $name): void
    {
        $metadata = $this->metadata();
        $mappingFiles = ModuleStructure::files(\dirname(__DIR__, 2).'/src/'.$name.'/Infrastructure/Persistence/Mapping/*.xml');

        // A directory that maps nothing has nothing to check; one that has mapping files must show entities.
        if ([] !== $mappingFiles) {
            $own = array_filter($metadata, static fn (ClassMetadata $entity): bool => $name === ModuleStructure::directoryOfClass($entity->getName()));
            self::assertNotSame([], $own, \sprintf('%s has mapping files and the ORM maps no entity of it.', $name));
        }

        self::assertSame([], ModulePersistence::tablesOutsideTheSchemaOf($name, $metadata));
    }

    public function test_the_check_for_schemas_sees_a_table_in_another_schema_and_one_in_none(): void
    {
        $elsewhere = new ClassMetadata(Lead::class);
        $elsewhere->setPrimaryTable(['name' => 'lead', 'schema' => 'customers']);
        $nowhere = new ClassMetadata(PersonName::class);
        $nowhere->setPrimaryTable(['name' => 'contact']);

        self::assertSame([
            Lead::class.': customers.lead, expected the schema "leads"',
            PersonName::class.': (none).contact, expected the schema "leads"',
        ], ModulePersistence::tablesOutsideTheSchemaOf('Leads', [$elsewhere, $nowhere]));
    }

    public function test_the_check_for_schemas_lets_a_table_in_its_schema_pass_and_leaves_other_directories_alone(): void
    {
        $own = new ClassMetadata(Lead::class);
        $own->setPrimaryTable(['name' => 'lead', 'schema' => 'leads']);
        $foreign = new ClassMetadata(Money::class);
        $foreign->setPrimaryTable(['name' => 'money', 'schema' => 'customers']);

        self::assertSame([], ModulePersistence::tablesOutsideTheSchemaOf('Leads', [$own, $foreign]));
    }

    public function test_the_schema_of_a_directory_is_its_name_in_snake_case(): void
    {
        self::assertSame('leads', ModuleStructure::schemaOf('Leads'));
        self::assertSame('customer_care', ModuleStructure::schemaOf('CustomerCare'));
        self::assertSame('shared', ModuleStructure::schemaOf('Shared'));
    }

    #[DataProvider('provideDirectories')]
    public function test_no_migration_of_a_directory_names_the_schema_of_another(string $name): void
    {
        self::assertSame([], ModulePersistence::migrationsNamingAnotherSchema(\dirname(__DIR__, 2).'/src/'.$name));
    }

    public function test_at_least_one_directory_has_migrations_for_the_check_to_read(): void
    {
        $migrations = [];
        foreach (ModuleStructure::directories() as $directory) {
            $migrations = [...$migrations, ...ModuleStructure::files($directory.'/Infrastructure/Persistence/Migrations/*.php')];
        }

        self::assertNotSame([], $migrations);
    }

    public function test_the_check_for_migrations_sees_one_that_names_the_schema_of_another_directory(): void
    {
        $this->scratch = sys_get_temp_dir().'/'.uniqid('structure', true).'/Pretend';
        mkdir($this->scratch.'/Infrastructure/Persistence/Migrations', 0o777, true);
        file_put_contents($this->scratch.'/Infrastructure/Persistence/Migrations/Version1.php', "<?php\n\$this->addSql('ALTER TABLE leads.lead ADD x INT');");
        file_put_contents($this->scratch.'/Infrastructure/Persistence/Migrations/Version2.php', "<?php\n\$this->addSql('CREATE TABLE pretend.thing (id INT)');");

        self::assertSame([$this->scratch.'/Infrastructure/Persistence/Migrations/Version1.php' => 'leads'], ModulePersistence::migrationsNamingAnotherSchema($this->scratch));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideMigrationSql(): iterable
    {
        yield 'a qualified table' => ["\$this->addSql('CREATE TABLE leads.lead (id INT)');", ['leads']];
        yield 'a quoted qualified table' => ["\$this->addSql('CREATE TABLE \"leads\".\"lead\" (id INT)');", ['leads']];
        yield 'a qualified table in upper case' => ["\$this->addSql('DROP TABLE LEADS.lead');", ['leads']];
        yield 'a created schema' => ["\$this->addSql('CREATE SCHEMA leads');", ['leads']];
        yield 'a dropped schema' => ["\$this->addSql('DROP SCHEMA IF EXISTS leads CASCADE');", ['leads']];
        yield 'two schemas' => ["\$this->addSql('INSERT INTO shared.a SELECT * FROM leads.b');", ['shared', 'leads']];
        yield 'its own schema only' => ["\$this->addSql('CREATE TABLE customers.customer (id INT)');", []];
        yield 'a comment that names a schema' => ["// the schema leads.lead\n/* shared.outbox */\n\$this->addSql('SELECT 1');", []];
        yield 'a column that only ends like a schema' => ["\$this->addSql('ALTER TABLE customers.customer ADD misleads.x INT');", []];
        yield 'a word that only contains a schema name' => ["\$this->addSql('CREATE SCHEMA leadership');", []];
    }

    /**
     * @param list<string> $named
     */
    #[DataProvider('provideMigrationSql')]
    public function test_a_migration_names_a_schema_when_its_code_qualifies_a_name_with_it_or_creates_it(string $code, array $named): void
    {
        self::assertSame($named, ModuleStructure::schemasNamedIn("<?php\n".$code, ['shared', 'leads']));
    }

    /**
     * @return list<ClassMetadata<object>>
     */
    private function metadata(): array
    {
        $manager = $this->managers()->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager->getMetadataFactory()->getAllMetadata();
    }
}
