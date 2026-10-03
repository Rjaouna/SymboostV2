<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261003130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create missing route-commercial profiles for existing commercial user accounts.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            INSERT INTO commercial (nom, email, is_commercial)
            SELECT user.nom_responsable, user.email, 1
            FROM user
            LEFT JOIN commercial ON LOWER(commercial.email) = LOWER(user.email)
            WHERE user.type = 'Commercial'
              AND commercial.id IS NULL
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(true, 'This data migration cannot safely be reversed.');
    }
}
