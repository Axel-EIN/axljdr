<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208120000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'Création de combatant : un personnage dans un combat, avec son camp, son initiative, sa posture et ses statistiques rapides de PNJ.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('CREATE TABLE combatant (id INT AUTO_INCREMENT NOT NULL, battle_id INT NOT NULL, personnage_id INT NOT NULL, side VARCHAR(1) NOT NULL, initiative SMALLINT DEFAULT NULL, stance VARCHAR(16) DEFAULT \'attack\' NOT NULL, stance_tn SMALLINT DEFAULT NULL, played TINYINT(1) DEFAULT 0 NOT NULL, is_out TINYINT(1) DEFAULT 0 NOT NULL, center_round SMALLINT DEFAULT NULL, quick_stats JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', quick_wounds INT DEFAULT 0 NOT NULL, INDEX IDX_807DA381C9732719 (battle_id), INDEX IDX_807DA3815E315342 (personnage_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    $this->addSql('ALTER TABLE combatant ADD CONSTRAINT FK_807DA381C9732719 FOREIGN KEY (battle_id) REFERENCES battle (id) ON DELETE CASCADE');
    $this->addSql('ALTER TABLE combatant ADD CONSTRAINT FK_807DA3815E315342 FOREIGN KEY (personnage_id) REFERENCES personnage (id) ON DELETE CASCADE');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE combatant DROP FOREIGN KEY FK_807DA381C9732719');
    $this->addSql('ALTER TABLE combatant DROP FOREIGN KEY FK_807DA3815E315342');
    $this->addSql('DROP TABLE combatant');
  }
}
