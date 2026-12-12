<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209100000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'play_state : ajoute la pause de la partie en cours.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE play_state ADD paused TINYINT(1) DEFAULT 0 NOT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE play_state DROP paused');
  }
}
