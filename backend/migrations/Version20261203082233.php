<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261203082233 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE access_request (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, description CLOB NOT NULL, end_date DATE NOT NULL, status VARCHAR(16) NOT NULL, decision_note CLOB DEFAULT NULL, decided_at DATETIME DEFAULT NULL, close_note CLOB DEFAULT NULL, closed_at DATETIME DEFAULT NULL, last_reminder_at DATETIME DEFAULT NULL, reminder_count INTEGER NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, requester_id INTEGER NOT NULL, environment_id INTEGER NOT NULL, application_id INTEGER NOT NULL, approver_id INTEGER NOT NULL, decided_by_id INTEGER DEFAULT NULL, closed_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_F3B2558AED442CF4 FOREIGN KEY (requester_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558A903E3A94 FOREIGN KEY (environment_id) REFERENCES environment (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558A3E030ACD FOREIGN KEY (application_id) REFERENCES application (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558ABB23766C FOREIGN KEY (approver_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558AE26B496B FOREIGN KEY (decided_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558AE1FA7797 FOREIGN KEY (closed_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_access_request_status_end ON access_request (status, end_date)');
        $this->addSql('CREATE INDEX IDX_F3B2558AED442CF4 ON access_request (requester_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558A903E3A94 ON access_request (environment_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558A3E030ACD ON access_request (application_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558ABB23766C ON access_request (approver_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558AE26B496B ON access_request (decided_by_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558AE1FA7797 ON access_request (closed_by_id)');
        $this->addSql('CREATE TABLE access_request_event (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, "action" VARCHAR(20) NOT NULL, note CLOB DEFAULT NULL, created_at DATETIME NOT NULL, request_id INTEGER NOT NULL, actor_id INTEGER DEFAULT NULL, CONSTRAINT FK_FEB7DAA6427EB8A5 FOREIGN KEY (request_id) REFERENCES access_request (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_FEB7DAA610DAF24A FOREIGN KEY (actor_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_FEB7DAA6427EB8A5 ON access_request_event (request_id)');
        $this->addSql('CREATE INDEX IDX_FEB7DAA610DAF24A ON access_request_event (actor_id)');
        $this->addSql('CREATE TABLE app_user (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, email VARCHAR(180) NOT NULL, name VARCHAR(120) NOT NULL, is_active BOOLEAN NOT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql('CREATE TABLE application (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(120) NOT NULL, description CLOB DEFAULT NULL, url VARCHAR(255) DEFAULT NULL, is_active BOOLEAN NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A45BDDC15E237E06 ON application (name)');
        $this->addSql('CREATE TABLE environment (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(64) NOT NULL, sort_order INTEGER NOT NULL, is_active BOOLEAN NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_4626DE225E237E06 ON environment (name)');
        $this->addSql('CREATE TABLE login_otp (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, email VARCHAR(180) NOT NULL, code_hash VARCHAR(128) NOT NULL, expires_at DATETIME NOT NULL, attempts INTEGER NOT NULL, consumed_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('CREATE INDEX idx_login_otp_email ON login_otp (email)');
        $this->addSql('CREATE TABLE responsibility (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, environment_id INTEGER NOT NULL, application_id INTEGER NOT NULL, user_id INTEGER NOT NULL, CONSTRAINT FK_694E8A08903E3A94 FOREIGN KEY (environment_id) REFERENCES environment (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_694E8A083E030ACD FOREIGN KEY (application_id) REFERENCES application (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_694E8A08A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX uniq_responsibility_env_app ON responsibility (environment_id, application_id)');
        $this->addSql('CREATE INDEX IDX_694E8A08903E3A94 ON responsibility (environment_id)');
        $this->addSql('CREATE INDEX IDX_694E8A083E030ACD ON responsibility (application_id)');
        $this->addSql('CREATE INDEX IDX_694E8A08A76ED395 ON responsibility (user_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE access_request');
        $this->addSql('DROP TABLE access_request_event');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE application');
        $this->addSql('DROP TABLE environment');
        $this->addSql('DROP TABLE login_otp');
        $this->addSql('DROP TABLE responsibility');
    }
}
