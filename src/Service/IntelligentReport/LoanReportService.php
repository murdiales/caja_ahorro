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



    public function carteraPorPrestamo(): array
    {
        return [
            'titulo' => 'Reporte ejecutivo de cartera pendiente por préstamo',
            'tabla' => $this->obtenerCarteraEjecutiva(null)
        ];
    }


    public function rankingCartera(): array
    {
        return [
            'titulo' => 'Reporte ejecutivo de préstamos con mayor saldo pendiente',
            'tabla' => $this->obtenerCarteraEjecutiva(10)
        ];
    }



    private function obtenerCarteraEjecutiva(?int $limite): array
    {
        $sql = "
            SELECT
                l.number AS prestamo,
                CONCAT(u.first_name, ' ', u.last_name) AS socio,
                u.identification_number AS identificacion,
                DATE_FORMAT(l.request_date, '%d/%m/%Y') AS solicitud,
                DATE_FORMAT(l.approval_date, '%d/%m/%Y') AS aprobacion,
                DATE_FORMAT(l.disbursement_date, '%d/%m/%Y') AS desembolso,
                l.amount AS monto_solicitado,
                l.term_months AS plazo_meses,

                SUM(
                    CASE
                        WHEN li.status = 'PAGADO'
                        THEN 1 ELSE 0
                    END
                ) AS cuotas_pagadas,

                SUM(
                    CASE
                        WHEN li.status IN ('PENDIENTE', 'PARCIAL')
                        THEN 1 ELSE 0
                    END
                ) AS cuotas_pendientes,

                SUM(
                    CASE
                        WHEN li.due_date < CURRENT_DATE()
                        AND li.status IN ('PENDIENTE', 'PARCIAL')
                        THEN 1 ELSE 0
                    END
                ) AS cuotas_vencidas,

                COALESCE(
                    SUM(
                        CASE
                            WHEN li.status IN ('PENDIENTE', 'PARCIAL')
                            THEN GREATEST(
                                li.installment_amount -
                                COALESCE(li.paid_amount, 0),
                                0
                            )
                            ELSE 0
                        END
                    ), 0
                ) AS saldo_pendiente,

                COALESCE(
                    SUM(
                        CASE
                            WHEN li.due_date < CURRENT_DATE()
                            AND li.status IN ('PENDIENTE', 'PARCIAL')
                            THEN GREATEST(
                                li.installment_amount -
                                COALESCE(li.paid_amount, 0),
                                0
                            )
                            ELSE 0
                        END
                    ), 0
                ) AS saldo_vencido,

                l.status AS estado

            FROM loan l

            INNER JOIN account a ON a.id = l.account_id
            INNER JOIN user u ON u.id = a.user_id
            INNER JOIN loan_installment li ON li.loan_id = l.id

            GROUP BY
                l.id,
                l.number,
                u.first_name,
                u.last_name,
                u.identification_number,
                l.request_date,
                l.approval_date,
                l.disbursement_date,
                l.amount,
                l.term_months,
                l.status

            HAVING saldo_pendiente > 0

            ORDER BY saldo_pendiente DESC, l.id ASC
        ";

        if ($limite !== null) {
            $limite = max(1, min(100, $limite));
            $sql .= " LIMIT " . $limite;
        }

        return $this->connection->fetchAllAssociative($sql);
    }


    public function resumenEjecutivoCartera(): array
    {
        $datos = $this->connection->fetchAssociative(
            "SELECT
                COUNT(DISTINCT l.id) AS prestamos,
                COALESCE(SUM(
                    CASE
                        WHEN li.status IN ('PENDIENTE', 'PARCIAL')
                        THEN GREATEST(
                            li.installment_amount -
                            COALESCE(li.paid_amount, 0),
                            0
                        )
                        ELSE 0
                    END
                ), 0) AS cartera_pendiente,

                COALESCE(SUM(
                    CASE
                        WHEN li.due_date < CURRENT_DATE()
                        AND li.status IN ('PENDIENTE', 'PARCIAL')
                        THEN GREATEST(
                            li.installment_amount -
                            COALESCE(li.paid_amount, 0),
                            0
                        )
                        ELSE 0
                    END
                ), 0) AS cartera_vencida,

                SUM(
                    CASE
                        WHEN li.status IN ('PENDIENTE', 'PARCIAL')
                        THEN 1 ELSE 0
                    END
                ) AS cuotas_pendientes,

                SUM(
                    CASE
                        WHEN li.due_date < CURRENT_DATE()
                        AND li.status IN ('PENDIENTE', 'PARCIAL')
                        THEN 1 ELSE 0
                    END
                ) AS cuotas_vencidas

             FROM loan l
             INNER JOIN loan_installment li ON li.loan_id = l.id"
        );

        $pendiente = (float)($datos['cartera_pendiente'] ?? 0);
        $vencida = (float)($datos['cartera_vencida'] ?? 0);

        $porcentaje = $pendiente > 0
            ? ($vencida / $pendiente) * 100
            : 0;

        return [
            'titulo' => 'Resumen ejecutivo de cartera',
            'tabla' => [[
                'prestamos' => $datos['prestamos'] ?? 0,
                'cartera_pendiente' => number_format($pendiente, 2, '.', ''),
                'cartera_vencida' => number_format($vencida, 2, '.', ''),
                'cuotas_pendientes' => $datos['cuotas_pendientes'] ?? 0,
                'cuotas_vencidas' => $datos['cuotas_vencidas'] ?? 0,
                'porcentaje_vencido' => number_format($porcentaje, 2, '.', '')
            ]]
        ];
    }


    public function antiguedadMora(): array
    {
        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                l.number AS prestamo,
                CONCAT(u.first_name, ' ', u.last_name) AS socio,
                DATE_FORMAT(l.request_date, '%d/%m/%Y') AS solicitud,

                SUM(CASE
                    WHEN li.due_date < CURRENT_DATE()
                    AND li.status IN ('PENDIENTE', 'PARCIAL')
                    THEN 1 ELSE 0
                END) AS cuotas_vencidas,

                COALESCE(SUM(CASE
                    WHEN li.status IN ('PENDIENTE', 'PARCIAL')
                    THEN GREATEST(
                        li.installment_amount - COALESCE(li.paid_amount, 0),
                        0
                    )
                    ELSE 0
                END), 0) AS saldo_pendiente,

                COALESCE(SUM(CASE
                    WHEN li.due_date < CURRENT_DATE()
                    AND li.status IN ('PENDIENTE', 'PARCIAL')
                    THEN GREATEST(
                        li.installment_amount - COALESCE(li.paid_amount, 0),
                        0
                    )
                    ELSE 0
                END), 0) AS saldo_vencido,

                COALESCE(MAX(CASE
                    WHEN li.due_date < CURRENT_DATE()
                    AND li.status IN ('PENDIENTE', 'PARCIAL')
                    AND li.installment_amount > COALESCE(li.paid_amount, 0)
                    THEN DATEDIFF(CURRENT_DATE(), li.due_date)
                    ELSE 0
                END), 0) AS dias_mora

             FROM loan l
             INNER JOIN account a ON a.id = l.account_id
             INNER JOIN user u ON u.id = a.user_id
             INNER JOIN loan_installment li ON li.loan_id = l.id

             GROUP BY l.id, l.number, u.id,
                      u.first_name, u.last_name, l.request_date

             HAVING saldo_pendiente > 0
             ORDER BY dias_mora DESC, saldo_vencido DESC"
        );

        foreach ($datos as &$fila) {
            $dias = (int) $fila['dias_mora'];
            $fila['nivel_mora'] = $this->clasificarMora($dias);
        }
        unset($fila);

        return [
            'titulo' => 'Antigüedad de mora por préstamo',
            'tabla' => $datos,
            'resumen' => $this->resumenTotalesMora()
        ];
    }

    private function clasificarMora(int $dias): string
    {
        if ($dias <= 0) return 'AL DIA';
        if ($dias <= 30) return 'INICIAL';
        if ($dias <= 60) return 'MODERADA';
        if ($dias <= 90) return 'ELEVADA';

        return 'CRITICA';
    }


    public function carteraVencidaPorSocio(): array
    {
        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                CONCAT(u.first_name, ' ', u.last_name) AS socio,
                u.identification_number AS identificacion,
                COUNT(DISTINCT l.id) AS prestamos,
                COUNT(li.id) AS cuotas_vencidas,

                COALESCE(SUM(
                    GREATEST(
                        li.installment_amount - COALESCE(li.paid_amount, 0),
                        0
                    )
                ), 0) AS saldo_vencido,

                MAX(
                    DATEDIFF(CURRENT_DATE(), li.due_date)
                ) AS dias_atraso

             FROM loan_installment li
             INNER JOIN loan l ON l.id = li.loan_id
             INNER JOIN account a ON a.id = l.account_id
             INNER JOIN user u ON u.id = a.user_id

             WHERE li.due_date < CURRENT_DATE()
               AND li.status IN ('PENDIENTE', 'PARCIAL')
               AND li.installment_amount > COALESCE(li.paid_amount, 0)

             GROUP BY u.id, u.first_name,
                      u.last_name, u.identification_number

             ORDER BY saldo_vencido DESC"
        );

        foreach ($datos as &$fila) {
            $dias = (int) $fila['dias_atraso'];
            $fila['nivel_mora'] = $this->clasificarMora($dias);
        }
        unset($fila);

        return [
            'titulo' => 'Cartera vencida por socio',
            'tabla' => $datos,
            'resumen' => $this->resumenTotalesMora()
        ];
    }


    public function resumenTotalesMora(): array
    {
        $datos = $this->connection->fetchAssociative(
            "SELECT
                COUNT(DISTINCT l.id) AS prestamos_con_mora,
                COUNT(DISTINCT u.id) AS socios_con_mora,
                COUNT(li.id) AS cuotas_vencidas,

                COALESCE(SUM(
                    GREATEST(
                        li.installment_amount -
                        COALESCE(li.paid_amount, 0),
                        0
                    )
                ), 0) AS saldo_vencido,

                COALESCE(MAX(
                    DATEDIFF(CURRENT_DATE(), li.due_date)
                ), 0) AS mora_maxima

             FROM loan_installment li
             INNER JOIN loan l ON l.id = li.loan_id
             INNER JOIN account a ON a.id = l.account_id
             INNER JOIN user u ON u.id = a.user_id

             WHERE li.due_date < CURRENT_DATE()
               AND li.status IN ('PENDIENTE', 'PARCIAL')
               AND li.installment_amount > COALESCE(li.paid_amount, 0)"
        );

        return [
            'prestamos_con_mora' => (int)($datos['prestamos_con_mora'] ?? 0),
            'socios_con_mora' => (int)($datos['socios_con_mora'] ?? 0),
            'cuotas_vencidas' => (int)($datos['cuotas_vencidas'] ?? 0),
            'saldo_vencido' => (float)($datos['saldo_vencido'] ?? 0),
            'mora_maxima' => (int)($datos['mora_maxima'] ?? 0)
        ];
    }

}
