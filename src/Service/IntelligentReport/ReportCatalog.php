<?php

namespace App\Service\IntelligentReport;

final class ReportCatalog
{
    public const REPORTS = [

        // AHORROS
        'ahorros_total' => 'Ahorros',
        'ahorros_ranking_mayor' => 'Ahorros',
        'ahorros_ranking_menor' => 'Ahorros',
        'ahorros_promedio' => 'Ahorros',
        'ahorros_saldo_cero' => 'Ahorros',
        'ahorros_superiores' => 'Ahorros',
        'ahorros_inferiores' => 'Ahorros',
        'ahorros_por_socio' => 'Ahorros',
        'ahorros_evolucion' => 'Ahorros',
        'ahorros_comparacion' => 'Ahorros',

        // PRESTAMOS
        'prestamos_aprobados' => 'Préstamos',
        'prestamos_rechazados' => 'Préstamos',
        'prestamos_capital_aprobado' => 'Préstamos',
        'prestamos_desembolsados' => 'Préstamos',
        'prestamos_capital_pendiente' => 'Préstamos',
        'prestamos_por_socio' => 'Préstamos',
        'prestamos_por_periodo' => 'Préstamos',
        'prestamos_ranking' => 'Préstamos',
        'prestamos_finalizacion' => 'Préstamos',
        'prestamos_resumen' => 'Préstamos',

        // CARTERA
        'cuotas_pendientes' => 'Cuotas y cartera',
        'cuotas_pagadas' => 'Cuotas y cartera',
        'cuotas_parciales' => 'Cuotas y cartera',
        'cuotas_vencidas' => 'Cuotas y cartera',
        'cartera_valor_vencido' => 'Cuotas y cartera',
        'cartera_capital_pendiente' => 'Cuotas y cartera',
        'cartera_intereses_pendientes' => 'Cuotas y cartera',
        'cartera_recuperacion' => 'Cuotas y cartera',
        'cartera_socios_vencidos' => 'Cuotas y cartera',
        'cartera_morosidad' => 'Cuotas y cartera',

        // VENTANILLA
        'depositos_diarios' => 'Depósitos y retiros',
        'depositos_mensuales' => 'Depósitos y retiros',
        'depositos_anuales' => 'Depósitos y retiros',
        'retiros_diarios' => 'Depósitos y retiros',
        'retiros_mensuales' => 'Depósitos y retiros',
        'retiros_anuales' => 'Depósitos y retiros',
        'ventanilla_operaciones' => 'Depósitos y retiros',
        'ventanilla_mayores_depositos' => 'Depósitos y retiros',
        'ventanilla_mayores_retiros' => 'Depósitos y retiros',
        'ventanilla_resumen' => 'Depósitos y retiros',

        // SOCIOS
        'socios_total' => 'Socios',
        'socios_cuentas_activas' => 'Socios',
        'socios_con_prestamos' => 'Socios',
        'socios_sin_prestamos' => 'Socios',
        'socios_mayores_ahorros' => 'Socios',
        'socios_mayores_deudas' => 'Socios',
        'socios_inactivos' => 'Socios',
        'socios_por_periodo' => 'Socios',
        'socios_estado_individual' => 'Socios',
        'socios_resumen' => 'Socios'
    ];

    public function obtenerTodos(): array
    {
        return self::REPORTS;
    }

    public function existe(string $clave): bool
    {
        return array_key_exists($clave, self::REPORTS);
    }

    public function obtenerCategoria(string $clave): ?string
    {
        return self::REPORTS[$clave] ?? null;
    }
}
