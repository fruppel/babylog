<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bottle feedings: the amount and the kind of milk.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feeding ADD amount_ml INT DEFAULT NULL, ADD milk VARCHAR(20) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // Without its amount a bottle would be left as a breastfeeding of no length on no side.
        $this->addSql("DELETE FROM feeding WHERE type = 'bottle'");
        $this->addSql('ALTER TABLE feeding DROP amount_ml, DROP milk');
    }
}
