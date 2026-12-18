<?php

namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

final class DepositReasonReportService
{
    public function __construct(
        private Connection $connection
    ) {}

    public function reportePorMotivo(
        ?string $fechaInicio = null,
        ?string $fechaFin = null
    ): array {
        $condiciones = ["t.type = 'DEPOSIT'"];
        $parametros = [];

        if ($fechaInicio !== null) {
            $condiciones[] = 't.effective_date >= :inicio';
            $parametros['inicio'] = $fechaInicio;
        }

        if ($fechaFin !== null) {
            $condiciones[] = 't.effective_date < :fin';
            $parametros['fin'] = (
                new \DateTimeImmutable($fechaFin)
            )->modify('+1 day')->format('Y-m-d');
        }

        $where = implode(' AND ', $condiciones);

        $sql = "
            SELECT
                r.code AS codigo,
                r.name AS motivo,
                r.category AS categoria,
                COUNT(t.id) AS operaciones,
                COALESCE(SUM(t.amount), 0) AS importe

            FROM transaction_reason r

            LEFT JOIN transaction t
                ON t.description LIKE CONCAT(r.code, '-%')
                AND $where

            GROUP BY
                r.id,
                r.code,
                r.name,
                r.category

            ORDER BY CAST(r.code AS UNSIGNED)
        ";

        $datos = $this->connection->fetchAllAssociative(
            $sql,
            $parametros
        );

        return [
            'titulo' => 'Depósitos clasificados por motivo',
            'tabla' => $datos
        ];
    }

    public function conciliacionDepositos(): array
    {
        $datos = $this->connection->fetchAssociative(
            "SELECT
                COUNT(*) AS operaciones,
                COALESCE(SUM(amount), 0) AS total
             FROM transaction
             WHERE type = 'DEPOSIT'"
        );

        $clasificados = $this->connection->fetchAssociative(
            "SELECT
                COUNT(*) AS operaciones,
                COALESCE(SUM(t.amount), 0) AS total
             FROM transaction t
             WHERE t.type = 'DEPOSIT'
               AND EXISTS (
                   SELECT 1
                   FROM transaction_reason r
                   WHERE t.description LIKE CONCAT(r.code, '-%')
               )"
        );

        $total = (float)($datos['total'] ?? 0);
        $clasificado = (float)($clasificados['total'] ?? 0);

        return [
            'titulo' => 'Conciliación de depósitos por motivo',
            'tabla' => [
                [
                    'concepto' => 'Total de depósitos',
                    'operaciones' => (int)($datos['operaciones'] ?? 0),
                    'importe' => $total
                ],
                [
                    'concepto' => 'Depósitos clasificados',
                    'operaciones' => (int)($clasificados['operaciones'] ?? 0),
                    'importe' => $clasificado
                ],
                [
                    'concepto' => 'Depósitos sin clasificar',
                    'operaciones' =>
                        (int)($datos['operaciones'] ?? 0) -
                        (int)($clasificados['operaciones'] ?? 0),
                    'importe' => $total - $clasificado
                ]
            ]
        ];
    }

}
