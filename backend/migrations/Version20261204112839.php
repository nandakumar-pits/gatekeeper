<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204112839 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__access_request AS SELECT id, description, end_date, status, decision_note, decided_at, close_note, closed_at, last_reminder_at, reminder_count, created_at, updated_at, requester_id, environment_id, application_id, approver_id, decided_by_id, closed_by_id FROM access_request');
        $this->addSql('DROP TABLE access_request');
        $this->addSql('CREATE TABLE access_request (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, description CLOB NOT NULL, end_date DATE NOT NULL, status VARCHAR(16) NOT NULL, decision_note CLOB DEFAULT NULL, decided_at DATETIME DEFAULT NULL, close_note CLOB DEFAULT NULL, closed_at DATETIME DEFAULT NULL, last_reminder_at DATETIME DEFAULT NULL, reminder_count INTEGER NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, requester_id INTEGER NOT NULL, environment_id INTEGER NOT NULL, application_id INTEGER NOT NULL, approver_id INTEGER NOT NULL, decided_by_id INTEGER DEFAULT NULL, closed_by_id INTEGER DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, deleted_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_F3B2558AED442CF4 FOREIGN KEY (requester_id) REFERENCES app_user (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558A903E3A94 FOREIGN KEY (environment_id) REFERENCES environment (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558A3E030ACD FOREIGN KEY (application_id) REFERENCES application (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558ABB23766C FOREIGN KEY (approver_id) REFERENCES app_user (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558AE26B496B FOREIGN KEY (decided_by_id) REFERENCES app_user (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558AE1FA7797 FOREIGN KEY (closed_by_id) REFERENCES app_user (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558AC76F1F52 FOREIGN KEY (deleted_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO access_request (id, description, end_date, status, decision_note, decided_at, close_note, closed_at, last_reminder_at, reminder_count, created_at, updated_at, requester_id, environment_id, application_id, approver_id, decided_by_id, closed_by_id) SELECT id, description, end_date, status, decision_note, decided_at, close_note, closed_at, last_reminder_at, reminder_count, created_at, updated_at, requester_id, environment_id, application_id, approver_id, decided_by_id, closed_by_id FROM __temp__access_request');
        $this->addSql('DROP TABLE __temp__access_request');
        $this->addSql('CREATE INDEX IDX_F3B2558AE1FA7797 ON access_request (closed_by_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558AE26B496B ON access_request (decided_by_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558ABB23766C ON access_request (approver_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558A3E030ACD ON access_request (application_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558A903E3A94 ON access_request (environment_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558AED442CF4 ON access_request (requester_id)');
        $this->addSql('CREATE INDEX idx_access_request_status_end ON access_request (status, end_date)');
        $this->addSql('CREATE INDEX IDX_F3B2558AC76F1F52 ON access_request (deleted_by_id)');
        $this->addSql('ALTER TABLE app_user ADD COLUMN deleted_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE application ADD COLUMN deleted_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE environment ADD COLUMN deleted_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TEMPORARY TABLE __temp__access_request AS SELECT id, description, end_date, status, decision_note, decided_at, close_note, closed_at, last_reminder_at, reminder_count, created_at, updated_at, requester_id, environment_id, application_id, approver_id, decided_by_id, closed_by_id FROM access_request');
        $this->addSql('DROP TABLE access_request');
        $this->addSql('CREATE TABLE access_request (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, description CLOB NOT NULL, end_date DATE NOT NULL, status VARCHAR(16) NOT NULL, decision_note CLOB DEFAULT NULL, decided_at DATETIME DEFAULT NULL, close_note CLOB DEFAULT NULL, closed_at DATETIME DEFAULT NULL, last_reminder_at DATETIME DEFAULT NULL, reminder_count INTEGER NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, requester_id INTEGER NOT NULL, environment_id INTEGER NOT NULL, application_id INTEGER NOT NULL, approver_id INTEGER NOT NULL, decided_by_id INTEGER DEFAULT NULL, closed_by_id INTEGER DEFAULT NULL, CONSTRAINT FK_F3B2558AED442CF4 FOREIGN KEY (requester_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558A903E3A94 FOREIGN KEY (environment_id) REFERENCES environment (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558A3E030ACD FOREIGN KEY (application_id) REFERENCES application (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558ABB23766C FOREIGN KEY (approver_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558AE26B496B FOREIGN KEY (decided_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F3B2558AE1FA7797 FOREIGN KEY (closed_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO access_request (id, description, end_date, status, decision_note, decided_at, close_note, closed_at, last_reminder_at, reminder_count, created_at, updated_at, requester_id, environment_id, application_id, approver_id, decided_by_id, closed_by_id) SELECT id, description, end_date, status, decision_note, decided_at, close_note, closed_at, last_reminder_at, reminder_count, created_at, updated_at, requester_id, environment_id, application_id, approver_id, decided_by_id, closed_by_id FROM __temp__access_request');
        $this->addSql('DROP TABLE __temp__access_request');
        $this->addSql('CREATE INDEX idx_access_request_status_end ON access_request (status, end_date)');
        $this->addSql('CREATE INDEX IDX_F3B2558AED442CF4 ON access_request (requester_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558A903E3A94 ON access_request (environment_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558A3E030ACD ON access_request (application_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558ABB23766C ON access_request (approver_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558AE26B496B ON access_request (decided_by_id)');
        $this->addSql('CREATE INDEX IDX_F3B2558AE1FA7797 ON access_request (closed_by_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__app_user AS SELECT id, email, name, is_active, created_at FROM app_user');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('CREATE TABLE app_user (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, email VARCHAR(180) NOT NULL, name VARCHAR(120) NOT NULL, is_active BOOLEAN NOT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('INSERT INTO app_user (id, email, name, is_active, created_at) SELECT id, email, name, is_active, created_at FROM __temp__app_user');
        $this->addSql('DROP TABLE __temp__app_user');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9E7927C74 ON app_user (email)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__application AS SELECT id, name, description, url, is_active FROM application');
        $this->addSql('DROP TABLE application');
        $this->addSql('CREATE TABLE application (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(120) NOT NULL, description CLOB DEFAULT NULL, url VARCHAR(255) DEFAULT NULL, is_active BOOLEAN NOT NULL)');
        $this->addSql('INSERT INTO application (id, name, description, url, is_active) SELECT id, name, description, url, is_active FROM __temp__application');
        $this->addSql('DROP TABLE __temp__application');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A45BDDC15E237E06 ON application (name)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__environment AS SELECT id, name, sort_order, is_active FROM environment');
        $this->addSql('DROP TABLE environment');
        $this->addSql('CREATE TABLE environment (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(64) NOT NULL, sort_order INTEGER NOT NULL, is_active BOOLEAN NOT NULL)');
        $this->addSql('INSERT INTO environment (id, name, sort_order, is_active) SELECT id, name, sort_order, is_active FROM __temp__environment');
        $this->addSql('DROP TABLE __temp__environment');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_4626DE225E237E06 ON environment (name)');
    }
}
