<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212130000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'battle : ajoute le mode de combat (rapide ou complet) et la phase du round 0.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE battle ADD play_mode VARCHAR(16) DEFAULT \'quick\' NOT NULL, ADD phase VARCHAR(16) DEFAULT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE battle DROP play_mode, DROP phase');
  }
}
