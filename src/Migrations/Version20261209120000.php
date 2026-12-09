<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Plafonds de commande par adhérent (poids et/ou montant) sur une vente.
 */
final class Version20261209120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Plafonds par adhérent des ventes (max_poids_par_adherent, max_montant_par_adherent)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform, 'Migration can only be executed safely on \'mysql\'.');

        $this->addSql('ALTER TABLE jour_distrib ADD max_poids_par_adherent DOUBLE PRECISION DEFAULT NULL, ADD max_montant_par_adherent DOUBLE PRECISION DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform, 'Migration can only be executed safely on \'mysql\'.');

        $this->addSql('ALTER TABLE jour_distrib DROP max_poids_par_adherent, DROP max_montant_par_adherent');
    }
}
