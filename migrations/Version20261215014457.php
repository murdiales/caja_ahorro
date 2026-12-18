<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261215014457 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE transaction_reason (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(10) NOT NULL, name VARCHAR(150) NOT NULL, category VARCHAR(80) NOT NULL, operation_type VARCHAR(20) NOT NULL, is_active TINYINT NOT NULL, UNIQUE INDEX uniq_transaction_reason_code (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs

        $this->addSql('DROP TABLE transaction_reason');
    }
}
