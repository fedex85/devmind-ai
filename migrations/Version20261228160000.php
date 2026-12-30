<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fase 7a: tabla incidents.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE incidents (id UUID NOT NULL, organization_id UUID NOT NULL, project_id UUID NOT NULL, fingerprint VARCHAR(64) NOT NULL, exception_class VARCHAR(255) NOT NULL, message VARCHAR(1000) NOT NULL, file VARCHAR(500) DEFAULT NULL, line INT DEFAULT NULL, severity VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, occurrences INT NOT NULL, first_seen_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_seen_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, resolved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_incidents_organization_status ON incidents (organization_id, status, last_seen_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_incidents_fingerprint ON incidents (organization_id, project_id, fingerprint)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE incidents');
    }
}
