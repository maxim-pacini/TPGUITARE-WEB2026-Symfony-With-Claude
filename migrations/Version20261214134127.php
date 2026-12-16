<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214134127 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute les caractéristiques des guitares sur product (marque, année, état, gaucher, nombre de cordes) et l\'index idx_product_brand.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product ADD brand VARCHAR(100) DEFAULT NULL, ADD manufacture_year SMALLINT UNSIGNED DEFAULT NULL, ADD product_condition VARCHAR(20) DEFAULT \'new\' NOT NULL, ADD left_handed TINYINT DEFAULT 0 NOT NULL, ADD string_count SMALLINT UNSIGNED DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_product_brand ON product (brand)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_product_brand ON product');
        $this->addSql('ALTER TABLE product DROP brand, DROP manufacture_year, DROP product_condition, DROP left_handed, DROP string_count');
    }
}
