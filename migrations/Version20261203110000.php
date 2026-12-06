<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203110000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'lieu : ajoute le mode d\'affichage et le zoom des plans d\'exploration.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lieu ADD surroundings_fit TINYINT(1) DEFAULT 1 NOT NULL, ADD surroundings_zoomable TINYINT(1) DEFAULT 0 NOT NULL, ADD exterior_fit TINYINT(1) DEFAULT 1 NOT NULL, ADD exterior_zoomable TINYINT(1) DEFAULT 0 NOT NULL, ADD plan_fit TINYINT(1) DEFAULT 1 NOT NULL, ADD plan_zoomable TINYINT(1) DEFAULT 0 NOT NULL');
    $this->addSql('UPDATE lieu SET surroundings_fit = 0, surroundings_zoomable = 1 WHERE surroundings_map IS NOT NULL');
    $this->addSql('UPDATE lieu SET exterior_fit = 0, exterior_zoomable = 1 WHERE exterior_map IS NOT NULL');
    $this->addSql('UPDATE lieu SET plan_fit = 0, plan_zoomable = 1 WHERE plan_map IS NOT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lieu DROP surroundings_fit, DROP surroundings_zoomable, DROP exterior_fit, DROP exterior_zoomable, DROP plan_fit, DROP plan_zoomable');
  }
}
