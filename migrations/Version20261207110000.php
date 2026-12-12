<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207110000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'stage : crée les scènes de jeu du Scene Player et leurs PNJs présents.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('CREATE TABLE stage (id INT AUTO_INCREMENT NOT NULL, location_id INT DEFAULT NULL, title VARCHAR(255) NOT NULL, image VARCHAR(255) DEFAULT NULL, time_of_day VARCHAR(16) DEFAULT NULL, weather VARCHAR(16) DEFAULT NULL, position INT NOT NULL, INDEX IDX_C27C936964D218E (location_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    $this->addSql('CREATE TABLE stage_character (stage_id INT NOT NULL, personnage_id INT NOT NULL, INDEX IDX_A0714A152298D193 (stage_id), INDEX IDX_A0714A155E315342 (personnage_id), PRIMARY KEY(stage_id, personnage_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    $this->addSql('ALTER TABLE stage ADD CONSTRAINT FK_C27C936964D218E FOREIGN KEY (location_id) REFERENCES lieu (id) ON DELETE SET NULL');
    $this->addSql('ALTER TABLE stage_character ADD CONSTRAINT FK_A0714A152298D193 FOREIGN KEY (stage_id) REFERENCES stage (id) ON DELETE CASCADE');
    $this->addSql('ALTER TABLE stage_character ADD CONSTRAINT FK_A0714A155E315342 FOREIGN KEY (personnage_id) REFERENCES personnage (id) ON DELETE CASCADE');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('DROP TABLE stage_character');
    $this->addSql('DROP TABLE stage');
  }
}
