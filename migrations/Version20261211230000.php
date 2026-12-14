<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crear banco de preguntas de informes inteligentes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("
            CREATE TABLE IF NOT EXISTS intelligent_report_question (
                id INT AUTO_INCREMENT NOT NULL,
                question VARCHAR(500) NOT NULL,
                category VARCHAR(100) NOT NULL,
                report_key VARCHAR(100) DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
                usage_count INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY(id),
                INDEX idx_question_category (category),
                INDEX idx_question_status (status)
            ) DEFAULT CHARACTER SET utf8mb4
            COLLATE utf8mb4_unicode_ci
            ENGINE = InnoDB
        ");
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'DROP TABLE IF EXISTS intelligent_report_question'
        );
    }
}
