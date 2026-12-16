<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Blocage de compte utilisateur.
 */
final class Version20261214150256 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute le champ de blocage de compte (is_blocked) sur app_user.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD is_blocked TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP is_blocked');
    }
}
