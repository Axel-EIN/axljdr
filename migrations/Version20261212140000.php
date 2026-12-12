<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212140000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'combatant : ajoute le Vide dépensé d\'un PNJ sans fiche et l\'initiative automatique.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE combatant ADD quick_void_spent INT DEFAULT 0 NOT NULL, ADD auto_initiative TINYINT(1) DEFAULT 0 NOT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE combatant DROP quick_void_spent, DROP auto_initiative');
  }
}
