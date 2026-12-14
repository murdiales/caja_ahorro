<?php

namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

final class SavingsReportService
{
    public function __construct(
        private Connection $connection
    ) {}

    public function totalAhorros(): array
    {
        $total = $this->connection->fetchOne(
            "SELECT COALESCE(SUM(current_balance), 0)
             FROM account"
        );

        return [
            'titulo' => 'Total de ahorros',
            'valor' => number_format((float)$total, 2, ',', '.'),
            'unidad' => 'USD'
        ];
    }

    public function rankingMayores(int $limite = 10): array
    {
        return $this->ranking($limite, 'DESC');
    }

    public function rankingMenores(int $limite = 10): array
    {
        return $this->ranking($limite, 'ASC');
    }

    private function ranking(int $limite, string $orden): array
    {
        $limite = max(1, min(100, $limite));
        $orden = $orden === 'ASC' ? 'ASC' : 'DESC';

        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                u.id,
                CONCAT(u.first_name, ' ', u.last_name) AS socio,
                COUNT(a.id) AS cuentas,
                SUM(a.current_balance) AS saldo
             FROM account a
             INNER JOIN user u ON u.id = a.user_id
             GROUP BY u.id, u.first_name, u.last_name
             ORDER BY saldo $orden, u.id ASC
             LIMIT $limite"
        );

        return [
            'titulo' => $orden === 'DESC'
                ? 'Socios con mayores ahorros'
                : 'Socios con menores ahorros',
            'tabla' => $datos
        ];
    }

    public function promedio(): array
    {
        $promedio = $this->connection->fetchOne(
            "SELECT COALESCE(AVG(current_balance), 0)
             FROM account"
        );

        return [
            'titulo' => 'Saldo promedio por cuenta',
            'valor' => number_format((float)$promedio, 2, ',', '.'),
            'unidad' => 'USD'
        ];
    }

    public function cuentasSaldoCero(): array
    {
        $datos = $this->connection->fetchAllAssociative(
            "SELECT account_number, current_balance
             FROM account
             WHERE current_balance = 0
             ORDER BY account_number"
        );

        return [
            'titulo' => 'Cuentas con saldo cero',
            'tabla' => $datos
        ];
    }

    public function totalCuentas(): array
    {
        $total = $this->connection->fetchOne(
            "SELECT COUNT(*) FROM account"
        );

        return [
            'titulo' => 'Total de cuentas registradas',
            'valor' => (string)$total,
            'unidad' => 'cuentas'
        ];
    }
}
