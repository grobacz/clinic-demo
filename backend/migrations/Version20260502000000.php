<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260502000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add physician_id to conflict table and remove unused user table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conflict ADD physician_id UUID DEFAULT NULL');

        $this->addSql(<<<'SQL'
            UPDATE conflict
            SET physician_id = (
                SELECT s.physician_id
                FROM appointment a
                INNER JOIN appointment_slot s ON a.slot_id = s.id
                WHERE a.id = conflict.appointment_id_a
            )
        SQL);

        $this->addSql('ALTER TABLE conflict ALTER COLUMN physician_id SET NOT NULL');
        $this->addSql('CREATE INDEX idx_conflict_physician ON conflict (physician_id)');

        $this->addSql('DROP TABLE "user"');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_conflict_physician');

        $this->addSql('ALTER TABLE conflict DROP COLUMN physician_id');

        $this->addSql(<<<'SQL'
            CREATE TABLE "user" (
                id UUID NOT NULL,
                email VARCHAR(180) NOT NULL,
                roles JSON NOT NULL,
                password VARCHAR(255) NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D649E7927C74 ON "user" (email)');
    }
}
