<?php declare(strict_types=1);

namespace App\Customers\Infrastructure\Persistence\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212002052 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the schema customers with the table customer';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE SCHEMA customers');
        $this->addSql('CREATE TABLE customers.customer (id UUID NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, email VARCHAR(254) NOT NULL, company_name VARCHAR(200) DEFAULT NULL, lead_id UUID NOT NULL, status VARCHAR(20) NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, version INT DEFAULT 1 NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX customer_created_at_id_idx ON customers.customer (created_at, id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE customers.customer');
        $this->addSql('DROP SCHEMA customers');
    }
}
