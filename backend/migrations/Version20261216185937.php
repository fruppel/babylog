<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216185937 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Birth weight and the day vitamin D starts, per baby, and the doses given.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE vitamin_d_dose (id INT AUTO_INCREMENT NOT NULL, given_at DATETIME NOT NULL, baby_id INT NOT NULL, created_by_id INT DEFAULT NULL, INDEX IDX_DF6077E42E288954BA1C6F62 (baby_id, given_at), INDEX IDX_DF6077E42E288954 (baby_id), INDEX IDX_DF6077E4B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE vitamin_d_dose ADD CONSTRAINT FK_DF6077E42E288954 FOREIGN KEY (baby_id) REFERENCES baby (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE vitamin_d_dose ADD CONSTRAINT FK_DF6077E4B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE baby ADD birth_weight INT DEFAULT NULL, ADD vitamin_d_from DATE DEFAULT NULL');

        // Babies logged before the field existed: a weighing on the birth day is the birth weight.
        // Measured times are UTC and the birth date the parents' calendar day, so midnight in a
        // zone east of UTC lands on the evening before — hence the day's grace either side.
        $this->addSql('UPDATE baby b SET b.birth_weight = (SELECT w.grams FROM weight_entry w WHERE w.baby_id = b.id AND w.measured_at >= b.birth_date - INTERVAL 1 DAY AND w.measured_at < b.birth_date + INTERVAL 1 DAY ORDER BY w.measured_at ASC LIMIT 1) WHERE b.birth_weight IS NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vitamin_d_dose DROP FOREIGN KEY FK_DF6077E42E288954');
        $this->addSql('ALTER TABLE vitamin_d_dose DROP FOREIGN KEY FK_DF6077E4B03A8386');
        $this->addSql('DROP TABLE vitamin_d_dose');
        $this->addSql('ALTER TABLE baby DROP birth_weight, DROP vitamin_d_from');
    }
}
