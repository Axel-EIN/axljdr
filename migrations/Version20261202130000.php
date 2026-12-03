<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202130000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'plan_marker : ajoute la couleur de la pastille, vermillon par défaut.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql("ALTER TABLE plan_marker ADD color VARCHAR(16) DEFAULT 'vermilion' NOT NULL");
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE plan_marker DROP color');
  }
}
