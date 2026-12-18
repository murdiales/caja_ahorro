<?php

namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

final class MemberReportService
{
    public function __construct(
        private Connection $connection
    ) {}

    public function listarSocios(): array
    {
        return $this->connection->fetchAllAssociative(
            "SELECT DISTINCT
                u.id,
                CONCAT(u.first_name, ' ', u.last_name) AS nombre,
                u.identification_number AS identificacion
             FROM user u
             INNER JOIN account a ON a.user_id = u.id
             ORDER BY nombre"
        );
    }

    public function obtenerSocio(int $id): ?array
    {
        $resultado = $this->connection->fetchAssociative(
            "SELECT
                u.id,
                CONCAT(u.first_name, ' ', u.last_name) AS nombre,
                u.identification_number AS identificacion
             FROM user u
             WHERE u.id = :id
               AND EXISTS (
                   SELECT 1
                   FROM account a
                   WHERE a.user_id = u.id
               )",
            ['id' => $id]
        );

        return $resultado ?: null;
    }
}
