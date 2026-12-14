<?php

namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

final class LoanReportService
{
    public function __construct(
        private Connection $connection
    ) {}

    public function prestamosPorEstado(): array
    {
        $datos = $this->connection->fetchAllAssociative(
            "SELECT status AS estado,
                    COUNT(*) AS cantidad
             FROM loan
             GROUP BY status
             ORDER BY status"
        );

        return [
            'titulo' => 'Préstamos por estado',
            'tabla' => $datos
        ];
    }

    public function cuotasPorEstado(): array
    {
        $datos = $this->connection->fetchAllAssociative(
            "SELECT status AS estado,
                    COUNT(*) AS cantidad
             FROM loan_installment
             GROUP BY status
             ORDER BY status"
        );

        return [
            'titulo' => 'Cuotas por estado',
            'tabla' => $datos
        ];
    }

    public function cuotasVencidas(): array
    {
        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                li.loan_id AS prestamo,
                li.due_date AS vencimiento,
                li.installment_amount AS valor_cuota,
                li.paid_amount AS valor_pagado,
                li.status AS estado
             FROM loan_installment li
             WHERE li.due_date < CURRENT_DATE()
               AND li.status IN ('PENDIENTE', 'PARCIAL')
             ORDER BY li.due_date ASC"
        );

        return [
            'titulo' => 'Cuotas vencidas',
            'tabla' => $datos
        ];
    }

    public function resumenVencimientos(): array
    {
        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                status AS estado,
                COUNT(*) AS cantidad,
                COALESCE(SUM(installment_amount), 0) AS valor_programado,
                COALESCE(SUM(paid_amount), 0) AS valor_pagado
             FROM loan_installment
             GROUP BY status
             ORDER BY status"
        );

        return [
            'titulo' => 'Resumen general de cuotas',
            'tabla' => $datos
        ];
    }

    public function valorVencido(): array
    {
        $total = $this->connection->fetchOne(
            "SELECT COALESCE(
                SUM(
                    GREATEST(
                        installment_amount - COALESCE(paid_amount, 0),
                        0
                    )
                ), 0
             )
             FROM loan_installment
             WHERE due_date < CURRENT_DATE()
               AND status IN ('PENDIENTE', 'PARCIAL')"
        );

        return [
            'titulo' => 'Valor pendiente de cuotas vencidas',
            'valor' => number_format((float)$total, 2, ',', '.'),
            'unidad' => 'USD'
        ];
    }

    public function cantidadVencidas(): array
    {
        $total = $this->connection->fetchOne(
            "SELECT COUNT(*)
             FROM loan_installment
             WHERE due_date < CURRENT_DATE()
               AND status IN ('PENDIENTE', 'PARCIAL')"
        );

        return [
            'titulo' => 'Cantidad de cuotas vencidas',
            'valor' => (string)$total,
            'unidad' => 'cuotas'
        ];
    }

    public function proximosVencimientos(): array
    {
        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                loan_id AS prestamo,
                due_date AS vencimiento,
                installment_amount AS valor_cuota,
                paid_amount AS valor_pagado,
                GREATEST(
                    installment_amount - COALESCE(paid_amount, 0),
                    0
                ) AS saldo_pendiente
             FROM loan_installment
             WHERE due_date >= CURRENT_DATE()
               AND due_date < DATE_ADD(CURRENT_DATE(), INTERVAL 31 DAY)
               AND status IN ('PENDIENTE', 'PARCIAL')
             ORDER BY due_date ASC"
        );

        return [
            'titulo' => 'Próximos vencimientos de cuotas',
            'tabla' => $datos
        ];
    }


    public function capitalProgramado(): array
    {
        $total = $this->connection->fetchOne(
            "SELECT COALESCE(SUM(principal_amount), 0)
             FROM loan_installment"
        );

        return [
            'titulo' => 'Capital programado de préstamos',
            'valor' => number_format((float)$total, 2, ',', '.'),
            'unidad' => 'USD'
        ];
    }

    public function interesesProgramados(): array
    {
        $total = $this->connection->fetchOne(
            "SELECT COALESCE(SUM(interest_amount), 0)
             FROM loan_installment"
        );

        return [
            'titulo' => 'Intereses programados de préstamos',
            'valor' => number_format((float)$total, 2, ',', '.'),
            'unidad' => 'USD'
        ];
    }

    public function saldoPendienteCuotas(): array
    {
        $total = $this->connection->fetchOne(
            "SELECT COALESCE(
                SUM(
                    GREATEST(
                        installment_amount - COALESCE(paid_amount, 0),
                        0
                    )
                ), 0
             )
             FROM loan_installment
             WHERE status IN ('PENDIENTE', 'PARCIAL')"
        );

        return [
            'titulo' => 'Saldo pendiente total de cuotas',
            'valor' => number_format((float)$total, 2, ',', '.'),
            'unidad' => 'USD'
        ];
    }

}
