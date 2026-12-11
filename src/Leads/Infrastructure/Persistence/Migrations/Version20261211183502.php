<?php declare(strict_types=1);

namespace App\Leads\Infrastructure\Persistence\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The schema `leads` and the table of the Lead aggregate. The partial unique index is the guard of
 * the rule that no two open leads share an email address (ADR 0020); its WHERE is written as
 * PostgreSQL reports it, so that the schema comparison finds no difference.
 */
final class Version20261211183502 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the schema leads with the table lead';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE SCHEMA leads');
        $this->addSql('CREATE TABLE leads.lead (id UUID NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, email VARCHAR(254) NOT NULL, company_name VARCHAR(200) DEFAULT NULL, source VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, owner_id UUID DEFAULT NULL, estimated_value JSONB DEFAULT NULL, disqualification_reason VARCHAR(500) DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, version INT DEFAULT 1 NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX lead_created_at_id_idx ON leads.lead (created_at, id)');
        $this->addSql('CREATE INDEX lead_owner_id_idx ON leads.lead (owner_id)');
        $this->addSql('CREATE UNIQUE INDEX lead_active_email_uniq ON leads.lead (email) WHERE (((status)::text <> \'converted\'::text) AND ((status)::text <> \'disqualified\'::text))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE leads.lead');
        $this->addSql('DROP SCHEMA leads');
    }
}
