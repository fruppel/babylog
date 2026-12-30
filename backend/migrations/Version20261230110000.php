<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Pumping: the sides the milk came from.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE feeding ADD pumped_sides VARCHAR(2) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // The previous version does not know the type and would count these as meals.
        $this->addSql("DELETE FROM feeding WHERE type = 'pumping'");
        $this->addSql('ALTER TABLE feeding DROP pumped_sides');
    }
}
