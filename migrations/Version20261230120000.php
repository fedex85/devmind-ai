<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fase 7b: tabla ingest_keys.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ingest_keys (id UUID NOT NULL, organization_id UUID NOT NULL, project_id UUID NOT NULL, hash VARCHAR(64) NOT NULL, hint VARCHAR(4) NOT NULL, issued_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_ingest_keys_project ON ingest_keys (organization_id, project_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_ingest_keys_hash ON ingest_keys (hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ingest_keys');
    }
}
