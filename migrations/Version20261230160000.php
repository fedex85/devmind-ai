<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fase 7d: nota de resolución de una incidencia.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE incidents ADD resolution VARCHAR(1000) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_incidents_organization_class ON incidents (organization_id, exception_class)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_incidents_organization_class');
        $this->addSql('ALTER TABLE incidents DROP resolution');
    }
}
