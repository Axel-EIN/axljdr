<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212120000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'play_state : ajoute le Groupe et son import automatique dans les Scènes de jeu.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('CREATE TABLE play_state_group (play_state_id INT NOT NULL, personnage_id INT NOT NULL, INDEX IDX_229EB820CECF912A (play_state_id), INDEX IDX_229EB8205E315342 (personnage_id), PRIMARY KEY(play_state_id, personnage_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    $this->addSql('ALTER TABLE play_state_group ADD CONSTRAINT FK_229EB820CECF912A FOREIGN KEY (play_state_id) REFERENCES play_state (id) ON DELETE CASCADE');
    $this->addSql('ALTER TABLE play_state_group ADD CONSTRAINT FK_229EB8205E315342 FOREIGN KEY (personnage_id) REFERENCES personnage (id) ON DELETE CASCADE');
    $this->addSql('ALTER TABLE play_state ADD import_group TINYINT(1) DEFAULT 1 NOT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('DROP TABLE play_state_group');
    $this->addSql('ALTER TABLE play_state DROP import_group');
  }
}
