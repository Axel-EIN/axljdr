<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209120000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'play_state : ajoute le combat montré par la partie en cours.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE play_state ADD battle_id INT DEFAULT NULL');
    $this->addSql('ALTER TABLE play_state ADD CONSTRAINT FK_524C3547C9732719 FOREIGN KEY (battle_id) REFERENCES battle (id) ON DELETE SET NULL');
    $this->addSql('CREATE INDEX IDX_524C3547C9732719 ON play_state (battle_id)');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE play_state DROP FOREIGN KEY FK_524C3547C9732719');
    $this->addSql('DROP INDEX IDX_524C3547C9732719 ON play_state');
    $this->addSql('ALTER TABLE play_state DROP battle_id');
  }
}
