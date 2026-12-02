<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202100100 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'personnage : ajoute la citation, facultative.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE personnage ADD citation LONGTEXT DEFAULT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE personnage DROP citation');
  }
}
