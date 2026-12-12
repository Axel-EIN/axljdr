<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208130000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'Création de battle_event : le journal d\'un combat, lu par la page de combat pour rejouer les actions.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('CREATE TABLE battle_event (id INT AUTO_INCREMENT NOT NULL, battle_id INT NOT NULL, type VARCHAR(32) NOT NULL, payload JSON NOT NULL COMMENT \'(DC2Type:json)\', created_at DATETIME NOT NULL, INDEX IDX_22955B15C9732719 (battle_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    $this->addSql('ALTER TABLE battle_event ADD CONSTRAINT FK_22955B15C9732719 FOREIGN KEY (battle_id) REFERENCES battle (id) ON DELETE CASCADE');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE battle_event DROP FOREIGN KEY FK_22955B15C9732719');
    $this->addSql('DROP TABLE battle_event');
  }
}
