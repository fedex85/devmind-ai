<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fase 3a: tablas users y memberships (roles por organización).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE users (id UUID NOT NULL, email VARCHAR(254) NOT NULL, password_hash VARCHAR(255) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_users_email ON users (email)');

        $this->addSql('CREATE TABLE memberships (id UUID NOT NULL, organization_id UUID NOT NULL, user_id UUID NOT NULL, role VARCHAR(20) NOT NULL, joined_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_memberships_user ON memberships (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_memberships_organization_user ON memberships (organization_id, user_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE memberships');
        $this->addSql('DROP TABLE users');
    }
}
