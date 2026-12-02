<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202100000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'chapitre : ajoute le statut terminé, vrai par défaut.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE chapitre ADD closed TINYINT(1) DEFAULT 1 NOT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE chapitre DROP closed');
  }
}
