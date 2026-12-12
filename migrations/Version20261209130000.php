<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209130000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'play_state : ajoute le marqueur dont la partie en cours montre l\'image.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE play_state ADD marker_id INT DEFAULT NULL');
    $this->addSql('ALTER TABLE play_state ADD CONSTRAINT FK_524C3547474460EB FOREIGN KEY (marker_id) REFERENCES plan_marker (id) ON DELETE SET NULL');
    $this->addSql('CREATE INDEX IDX_524C3547474460EB ON play_state (marker_id)');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE play_state DROP FOREIGN KEY FK_524C3547474460EB');
    $this->addSql('DROP INDEX IDX_524C3547474460EB ON play_state');
    $this->addSql('ALTER TABLE play_state DROP marker_id');
  }
}
