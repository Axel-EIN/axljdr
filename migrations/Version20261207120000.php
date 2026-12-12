<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207120000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'play_state : crée l\'état en direct du Scene Player, avec sa ligne unique.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('CREATE TABLE play_state (id INT AUTO_INCREMENT NOT NULL, stage_id INT DEFAULT NULL, location_id INT DEFAULT NULL, mode VARCHAR(16) DEFAULT \'idle\' NOT NULL, level VARCHAR(16) DEFAULT NULL, time_of_day VARCHAR(16) DEFAULT NULL, weather VARCHAR(16) DEFAULT NULL, version INT DEFAULT 0 NOT NULL, updated_at DATETIME NOT NULL, INDEX IDX_524C35472298D193 (stage_id), INDEX IDX_524C354764D218E (location_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    $this->addSql('ALTER TABLE play_state ADD CONSTRAINT FK_524C35472298D193 FOREIGN KEY (stage_id) REFERENCES stage (id) ON DELETE SET NULL');
    $this->addSql('ALTER TABLE play_state ADD CONSTRAINT FK_524C354764D218E FOREIGN KEY (location_id) REFERENCES lieu (id) ON DELETE SET NULL');
    $this->addSql('INSERT INTO play_state (id, mode, version, updated_at) VALUES (1, \'idle\', 0, NOW())');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('DROP TABLE play_state');
  }
}
