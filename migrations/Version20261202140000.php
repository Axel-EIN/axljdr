<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202140000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'plan_marker : ajoute l\'image affichée dans la bulle du marqueur.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE plan_marker ADD image VARCHAR(255) DEFAULT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE plan_marker DROP image');
  }
}
