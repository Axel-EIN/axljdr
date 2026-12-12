<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212100000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'play_state : ajoute les participants placés de l\'autre côté de la scène.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE play_state ADD swapped_characters JSON DEFAULT NULL COMMENT \'(DC2Type:json)\'');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE play_state DROP swapped_characters');
  }
}
