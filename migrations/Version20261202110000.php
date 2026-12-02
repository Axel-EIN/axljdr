<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202110000 extends AbstractMigration
{
  public function getDescription(): string
  {
    return 'lore : ajoute les parties 6 et 7, avec leur titre et leur encart.';
  }

  public function up(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lore ADD part6 LONGTEXT DEFAULT NULL, ADD part6titre VARCHAR(255) DEFAULT NULL, ADD part6aside LONGTEXT DEFAULT NULL, ADD part7 LONGTEXT DEFAULT NULL, ADD part7titre VARCHAR(255) DEFAULT NULL, ADD part7aside LONGTEXT DEFAULT NULL');
  }

  public function down(Schema $schema): void
  {
    $this->addSql('ALTER TABLE lore DROP part6, DROP part6titre, DROP part6aside, DROP part7, DROP part7titre, DROP part7aside');
  }
}
