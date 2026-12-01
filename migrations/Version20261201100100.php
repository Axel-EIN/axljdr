<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201100100 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'plan_marker : crée les marqueurs du plan et du plan des alentours d\'un lieu.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('CREATE TABLE plan_marker (id INT AUTO_INCREMENT NOT NULL, location_id INT NOT NULL, target_id INT DEFAULT NULL, plan VARCHAR(20) NOT NULL, x NUMERIC(5, 2) NOT NULL, y NUMERIC(5, 2) NOT NULL, label VARCHAR(8) DEFAULT NULL, title VARCHAR(255) NOT NULL, text LONGTEXT DEFAULT NULL, position INT NOT NULL, INDEX IDX_3697388C64D218E (location_id), INDEX IDX_3697388C158E0B66 (target_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    $this->addSql('ALTER TABLE plan_marker ADD CONSTRAINT FK_3697388C64D218E FOREIGN KEY (location_id) REFERENCES lieu (id) ON DELETE CASCADE');
    $this->addSql('ALTER TABLE plan_marker ADD CONSTRAINT FK_3697388C158E0B66 FOREIGN KEY (target_id) REFERENCES lieu (id) ON DELETE SET NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('DROP TABLE plan_marker');
  }
}
