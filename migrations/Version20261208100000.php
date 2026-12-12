<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208100000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'fiche_personnage reçoit wounds_taken et void_spent : blessures subies et points de Vide dépensés, gardés d\'un combat à l\'autre.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE fiche_personnage ADD wounds_taken INT DEFAULT 0 NOT NULL, ADD void_spent INT DEFAULT 0 NOT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE fiche_personnage DROP wounds_taken, DROP void_spent');
  }
}
