<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214193100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Users, babies and their caregivers, weighings, diaper changes and feedings.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, api_token VARCHAR(64) DEFAULT NULL, api_token_expires_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_88BDF3E9E7927C74 (email), UNIQUE INDEX UNIQ_88BDF3E97BA2F5EB (api_token), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE baby (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, birth_date DATE NOT NULL, sex VARCHAR(10) DEFAULT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE baby_caregiver (baby_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_A7D4B8D72E288954 (baby_id), INDEX IDX_A7D4B8D7A76ED395 (user_id), PRIMARY KEY (baby_id, user_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE diaper_change (id INT AUTO_INCREMENT NOT NULL, changed_at DATETIME NOT NULL, wet TINYINT NOT NULL, dirty TINYINT NOT NULL, note VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, baby_id INT NOT NULL, created_by_id INT DEFAULT NULL, INDEX IDX_CF5FF8682E288954452042E1 (baby_id, changed_at), INDEX IDX_CF5FF8682E288954 (baby_id), INDEX IDX_CF5FF868B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE feeding (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(20) NOT NULL, started_at DATETIME NOT NULL, ended_at DATETIME DEFAULT NULL, left_seconds INT NOT NULL, right_seconds INT NOT NULL, active_side VARCHAR(1) DEFAULT NULL, active_since DATETIME DEFAULT NULL, last_side VARCHAR(1) DEFAULT NULL, note VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, baby_id INT NOT NULL, created_by_id INT DEFAULT NULL, INDEX IDX_A70BE25C2E288954D46F4E3 (baby_id, started_at), INDEX IDX_A70BE25C2E288954 (baby_id), INDEX IDX_A70BE25CB03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE weight_entry (id INT AUTO_INCREMENT NOT NULL, measured_at DATETIME NOT NULL, grams INT NOT NULL, note VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, baby_id INT NOT NULL, created_by_id INT DEFAULT NULL, INDEX IDX_1486C8C02E288954FF8CEB12 (baby_id, measured_at), INDEX IDX_1486C8C02E288954 (baby_id), INDEX IDX_1486C8C0B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE baby_caregiver ADD CONSTRAINT FK_A7D4B8D72E288954 FOREIGN KEY (baby_id) REFERENCES baby (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE baby_caregiver ADD CONSTRAINT FK_A7D4B8D7A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE diaper_change ADD CONSTRAINT FK_CF5FF8682E288954 FOREIGN KEY (baby_id) REFERENCES baby (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE diaper_change ADD CONSTRAINT FK_CF5FF868B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE feeding ADD CONSTRAINT FK_A70BE25C2E288954 FOREIGN KEY (baby_id) REFERENCES baby (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE feeding ADD CONSTRAINT FK_A70BE25CB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE weight_entry ADD CONSTRAINT FK_1486C8C02E288954 FOREIGN KEY (baby_id) REFERENCES baby (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE weight_entry ADD CONSTRAINT FK_1486C8C0B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE baby_caregiver DROP FOREIGN KEY FK_A7D4B8D72E288954');
        $this->addSql('ALTER TABLE baby_caregiver DROP FOREIGN KEY FK_A7D4B8D7A76ED395');
        $this->addSql('ALTER TABLE diaper_change DROP FOREIGN KEY FK_CF5FF8682E288954');
        $this->addSql('ALTER TABLE diaper_change DROP FOREIGN KEY FK_CF5FF868B03A8386');
        $this->addSql('ALTER TABLE feeding DROP FOREIGN KEY FK_A70BE25C2E288954');
        $this->addSql('ALTER TABLE feeding DROP FOREIGN KEY FK_A70BE25CB03A8386');
        $this->addSql('ALTER TABLE weight_entry DROP FOREIGN KEY FK_1486C8C02E288954');
        $this->addSql('ALTER TABLE weight_entry DROP FOREIGN KEY FK_1486C8C0B03A8386');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE baby');
        $this->addSql('DROP TABLE baby_caregiver');
        $this->addSql('DROP TABLE diaper_change');
        $this->addSql('DROP TABLE feeding');
        $this->addSql('DROP TABLE weight_entry');
    }
}
