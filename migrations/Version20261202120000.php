<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202120000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'lieu : ajoute la description des alentours.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lieu ADD surroundings_desc LONGTEXT DEFAULT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lieu DROP surroundings_desc');
  }
}
