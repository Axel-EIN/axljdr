<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208110000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'Création de battle : un combat, rattaché ou non à une scène, avec son état, son mode de jets et son round.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('CREATE TABLE battle (id INT AUTO_INCREMENT NOT NULL, scene_id INT DEFAULT NULL, title VARCHAR(255) NOT NULL, background VARCHAR(255) DEFAULT NULL, status VARCHAR(16) DEFAULT \'waiting\' NOT NULL, mode VARCHAR(16) DEFAULT \'auto\' NOT NULL, round SMALLINT DEFAULT 0 NOT NULL, winner_side VARCHAR(8) DEFAULT NULL, created_at DATETIME NOT NULL, INDEX IDX_13991734166053B4 (scene_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    $this->addSql('ALTER TABLE battle ADD CONSTRAINT FK_13991734166053B4 FOREIGN KEY (scene_id) REFERENCES scene (id) ON DELETE SET NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE battle DROP FOREIGN KEY FK_13991734166053B4');
    $this->addSql('DROP TABLE battle');
  }
}
