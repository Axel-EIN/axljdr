<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203100000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'lieu : ajoute le plan extérieur et sa description.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lieu ADD exterior_map VARCHAR(255) DEFAULT NULL, ADD exterior_desc LONGTEXT DEFAULT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lieu DROP exterior_map, DROP exterior_desc');
  }
}
