<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216112736 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tokens move from the user row to api_token, one row per signed-in device, stored hashed.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE api_token (id INT AUTO_INCREMENT NOT NULL, token_hash VARCHAR(64) NOT NULL, remembered TINYINT NOT NULL, expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL, user_id INT NOT NULL, UNIQUE INDEX UNIQ_7BA2F5EBB3BC57DA (token_hash), INDEX IDX_7BA2F5EBA76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE api_token ADD CONSTRAINT FK_7BA2F5EBA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');

        // Nobody is signed out by the deploy. The old tokens sit in localStorage, so they become
        // remembered ones; their first use stretches them from 30 days to a year.
        $this->addSql('INSERT INTO api_token (user_id, token_hash, remembered, expires_at, created_at) SELECT id, SHA2(api_token, 256), 1, api_token_expires_at, UTC_TIMESTAMP() FROM app_user WHERE api_token IS NOT NULL AND api_token_expires_at > UTC_TIMESTAMP()');

        $this->addSql('DROP INDEX UNIQ_88BDF3E97BA2F5EB ON app_user');
        $this->addSql('ALTER TABLE app_user DROP api_token, DROP api_token_expires_at');
    }

    public function down(Schema $schema): void
    {
        // The hashes cannot be turned back into tokens: going down signs everyone out.
        $this->addSql('ALTER TABLE api_token DROP FOREIGN KEY FK_7BA2F5EBA76ED395');
        $this->addSql('DROP TABLE api_token');
        $this->addSql('ALTER TABLE app_user ADD api_token VARCHAR(64) DEFAULT NULL, ADD api_token_expires_at DATETIME DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E97BA2F5EB ON app_user (api_token)');
    }
}
