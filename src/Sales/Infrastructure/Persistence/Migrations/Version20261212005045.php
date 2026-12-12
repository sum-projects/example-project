<?php declare(strict_types=1);

namespace App\Sales\Infrastructure\Persistence\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212005045 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the schema sales with the table deal';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE SCHEMA sales');
        $this->addSql('CREATE TABLE sales.deal (id UUID NOT NULL, customer_id UUID NOT NULL, lead_id UUID NOT NULL, title VARCHAR(255) NOT NULL, value JSONB NOT NULL, stage VARCHAR(20) NOT NULL, owner_id UUID NOT NULL, loss_reason VARCHAR(500) DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, closed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, version INT DEFAULT 1 NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX deal_created_at_id_idx ON sales.deal (created_at, id)');
        $this->addSql('CREATE INDEX deal_customer_id_idx ON sales.deal (customer_id)');
        $this->addSql('CREATE INDEX deal_owner_id_idx ON sales.deal (owner_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE sales.deal');
        $this->addSql('DROP SCHEMA sales');
    }
}
