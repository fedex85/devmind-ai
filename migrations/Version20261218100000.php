<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fase 2: tablas organizations y projects (PostgreSQL).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE organizations (id UUID NOT NULL, name VARCHAR(120) NOT NULL, slug VARCHAR(63) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_organizations_slug ON organizations (slug)');

        $this->addSql('CREATE TABLE projects (id UUID NOT NULL, organization_id UUID NOT NULL, name VARCHAR(120) NOT NULL, repository_url VARCHAR(255) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_projects_organization_name ON projects (organization_id, name)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE projects');
        $this->addSql('DROP TABLE organizations');
    }
}
