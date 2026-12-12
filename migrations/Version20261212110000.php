<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212110000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'battle : ajoute la Scène de jeu d\'où le combat est lancé.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE battle ADD stage_id INT DEFAULT NULL');
    $this->addSql('ALTER TABLE battle ADD CONSTRAINT FK_139917342298D193 FOREIGN KEY (stage_id) REFERENCES stage (id) ON DELETE SET NULL');
    $this->addSql('CREATE INDEX IDX_139917342298D193 ON battle (stage_id)');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE battle DROP FOREIGN KEY FK_139917342298D193');
    $this->addSql('DROP INDEX IDX_139917342298D193 ON battle');
    $this->addSql('ALTER TABLE battle DROP stage_id');
  }
}
