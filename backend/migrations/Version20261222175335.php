<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222175335 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Button tokens: a hardware button logs diaper changes for one baby without a sign-in.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE button_token (id INT AUTO_INCREMENT NOT NULL, token_hash VARCHAR(64) NOT NULL, label VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL, last_used_at DATETIME DEFAULT NULL, baby_id INT NOT NULL, created_by_id INT NOT NULL, UNIQUE INDEX UNIQ_D4AB14D9B3BC57DA (token_hash), INDEX IDX_D4AB14D92E288954 (baby_id), INDEX IDX_D4AB14D9B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE button_token ADD CONSTRAINT FK_D4AB14D92E288954 FOREIGN KEY (baby_id) REFERENCES baby (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE button_token ADD CONSTRAINT FK_D4AB14D9B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE button_token DROP FOREIGN KEY FK_D4AB14D92E288954');
        $this->addSql('ALTER TABLE button_token DROP FOREIGN KEY FK_D4AB14D9B03A8386');
        $this->addSql('DROP TABLE button_token');
    }
}
