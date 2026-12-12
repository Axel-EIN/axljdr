<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209110000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'play_state_character : crée la distribution en direct de la partie en cours.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('CREATE TABLE play_state_character (play_state_id INT NOT NULL, personnage_id INT NOT NULL, INDEX IDX_C5EA751CECF912A (play_state_id), INDEX IDX_C5EA7515E315342 (personnage_id), PRIMARY KEY(play_state_id, personnage_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    $this->addSql('ALTER TABLE play_state_character ADD CONSTRAINT FK_C5EA751CECF912A FOREIGN KEY (play_state_id) REFERENCES play_state (id) ON DELETE CASCADE');
    $this->addSql('ALTER TABLE play_state_character ADD CONSTRAINT FK_C5EA7515E315342 FOREIGN KEY (personnage_id) REFERENCES personnage (id) ON DELETE CASCADE');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('DROP TABLE play_state_character');
  }
}
