<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201100000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'lieu : ajoute le lieu parent (imbrication) et le plan des alentours.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lieu ADD parent_id INT DEFAULT NULL, ADD surroundings_map VARCHAR(255) DEFAULT NULL');
    $this->addSql('ALTER TABLE lieu ADD CONSTRAINT FK_2F577D59727ACA70 FOREIGN KEY (parent_id) REFERENCES lieu (id) ON DELETE SET NULL');
    $this->addSql('CREATE INDEX IDX_2F577D59727ACA70 ON lieu (parent_id)');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lieu DROP FOREIGN KEY FK_2F577D59727ACA70');
    $this->addSql('DROP INDEX IDX_2F577D59727ACA70 ON lieu');
    $this->addSql('ALTER TABLE lieu DROP parent_id, DROP surroundings_map');
  }
}
