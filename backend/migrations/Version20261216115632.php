<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216115632 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Which entries of another app\'s export have been imported, so a later export adds only what is new.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE imported_record (id INT AUTO_INCREMENT NOT NULL, source VARCHAR(30) NOT NULL, external_id VARCHAR(64) NOT NULL, imported_at DATETIME NOT NULL, baby_id INT NOT NULL, UNIQUE INDEX UNIQ_DC5822F22E2889545F8A7F739F75D7B0 (baby_id, source, external_id), INDEX IDX_DC5822F22E288954 (baby_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE imported_record ADD CONSTRAINT FK_DC5822F22E288954 FOREIGN KEY (baby_id) REFERENCES baby (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE imported_record DROP FOREIGN KEY FK_DC5822F22E288954');
        $this->addSql('DROP TABLE imported_record');
    }
}
