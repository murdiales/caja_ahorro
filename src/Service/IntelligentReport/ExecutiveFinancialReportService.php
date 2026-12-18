<?php

namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

final class ExecutiveFinancialReportService
{
    public function __construct(
        private Connection $connection
    ) {}

    public function generar(): array
    {
        $motivos = $this->connection->fetchAllAssociative(
            "SELECT
                r.code,
                r.name,
                r.category,
                COALESCE(SUM(t.amount), 0) AS importe
             FROM transaction_reason r
             LEFT JOIN transaction t
                ON t.type = 'DEPOSIT'
                AND t.description LIKE CONCAT(r.code, '-%')
             GROUP BY r.id, r.code, r.name, r.category
             ORDER BY CAST(r.code AS UNSIGNED)"
        );

        $aportaciones = 0.0;
        $otrosIngresos = 0.0;
        $recuperacionRegistrada = 0.0;

        foreach ($motivos as $motivo) {
            $importe = (float) $motivo['importe'];

            if (in_array($motivo['code'], ['101', '102'], true)) {
                $aportaciones += $importe;
            } elseif (in_array($motivo['code'], ['301', '302'], true)) {
                $recuperacionRegistrada += $importe;
            } else {
                $otrosIngresos += $importe;
            }
        }

        $retiros = (float) $this->connection->fetchOne(
            "SELECT COALESCE(SUM(amount), 0)
             FROM transaction
             WHERE type = 'WITHDRAWAL'"
        );

        $cartera = $this->connection->fetchAssociative(
            "SELECT
                COALESCE(SUM(
                    CASE
                        WHEN status IN ('PENDIENTE', 'PARCIAL')
                        THEN GREATEST(
                            installment_amount - COALESCE(paid_amount, 0),
                            0
                        )
                        ELSE 0
                    END
                ), 0) AS pendiente,

                COALESCE(SUM(
                    CASE
                        WHEN due_date < CURRENT_DATE()
                        AND status IN ('PENDIENTE', 'PARCIAL')
                        THEN GREATEST(
                            installment_amount - COALESCE(paid_amount, 0),
                            0
                        )
                        ELSE 0
                    END
                ), 0) AS vencida,

                SUM(
                    CASE
                        WHEN due_date < CURRENT_DATE()
                        AND status IN ('PENDIENTE', 'PARCIAL')
                        THEN 1 ELSE 0
                    END
                ) AS cuotas_vencidas

             FROM loan_installment"
        );

        $pendiente = (float) ($cartera['pendiente'] ?? 0);
        $vencida = (float) ($cartera['vencida'] ?? 0);

        $porcentaje = $pendiente > 0
            ? ($vencida / $pendiente) * 100
            : 0;

        return [
            'titulo' => 'Reporte ejecutivo general de la caja',
            'tabla' => [
                [
                    'concepto' => 'Aportaciones registradas',
                    'importe' => $aportaciones
                ],
                [
                    'concepto' => 'Otros depósitos clasificados',
                    'importe' => $otrosIngresos
                ],
                [
                    'concepto' => 'Cobros de préstamos clasificados',
                    'importe' => $recuperacionRegistrada
                ],
                [
                    'concepto' => 'Retiros registrados',
                    'importe' => $retiros
                ],
                [
                    'concepto' => 'Saldo pendiente de cuotas',
                    'importe' => $pendiente
                ],
                [
                    'concepto' => 'Saldo de cuotas vencidas',
                    'importe' => $vencida
                ]
            ],
            'resumen' => [
                'cuotas_vencidas' => (int) ($cartera['cuotas_vencidas'] ?? 0),
                'porcentaje_vencido' => round($porcentaje, 2)
            ]
        ];
    }
}
