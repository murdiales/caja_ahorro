<?php

namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

final class TransactionReportService
{
    public function __construct(
        private Connection $connection
    ) {}

    public function movimientos(
        string $tipo,
        string $periodo
    ): array {

        $tipos = [
            'DEPOSIT' => 'Depósitos',
            'WITHDRAWAL' => 'Retiros'
        ];

        if (!isset($tipos[$tipo])) {
            throw new \InvalidArgumentException(
                'Tipo de movimiento no permitido.'
            );
        }

        $hoy = new \DateTimeImmutable('today');

        switch ($periodo) {
            case 'hoy':
                $inicio = $hoy;
                $fin = $hoy->modify('+1 day');
                break;

            case 'mes':
                $inicio = $hoy->modify('first day of this month');
                $fin = $inicio->modify('+1 month');
                break;

            case 'anio':
                $inicio = $hoy->setDate(
                    (int)$hoy->format('Y'),
                    1,
                    1
                );
                $fin = $inicio->modify('+1 year');
                break;

            default:
                throw new \InvalidArgumentException(
                    'Período no permitido.'
                );
        }

        $datos = $this->connection->fetchAssociative(
            "SELECT
                COUNT(*) AS cantidad,
                COALESCE(SUM(amount), 0) AS importe
             FROM transaction
             WHERE type = :tipo
               AND effective_date >= :inicio
               AND effective_date < :fin",
            [
                'tipo' => $tipo,
                'inicio' => $inicio->format('Y-m-d'),
                'fin' => $fin->format('Y-m-d')
            ]
        );

        return [
            'titulo' => $tipos[$tipo] . ' del período',
            'tabla' => [[
                'operacion' => $tipos[$tipo],
                'cantidad' => (int)($datos['cantidad'] ?? 0),
                'importe' => (float)($datos['importe'] ?? 0),
                'periodo' => $periodo,
                'desde' => $inicio->format('d/m/Y'),
                'hasta' => $fin->modify('-1 day')->format('d/m/Y')
            ]]
        ];
    }

    public function resumenMensual(): array
    {
        $inicio = new \DateTimeImmutable(
            'first day of this month 00:00:00'
        );

        $fin = $inicio->modify('+1 month');

        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                type AS operacion,
                COUNT(*) AS cantidad,
                COALESCE(SUM(amount), 0) AS importe
             FROM transaction
             WHERE effective_date >= :inicio
               AND effective_date < :fin
               AND type IN ('DEPOSIT', 'WITHDRAWAL')
             GROUP BY type
             ORDER BY type",
            [
                'inicio' => $inicio->format('Y-m-d'),
                'fin' => $fin->format('Y-m-d')
            ]
        );

        $depositos = 0.0;
        $retiros = 0.0;

        foreach ($datos as $fila) {
            if ($fila['operacion'] === 'DEPOSIT') {
                $depositos = (float)$fila['importe'];
            }

            if ($fila['operacion'] === 'WITHDRAWAL') {
                $retiros = (float)$fila['importe'];
            }
        }

        return [
            'titulo' => 'Resumen mensual de movimientos',
            'tabla' => [
                [
                    'concepto' => 'Depósitos',
                    'importe' => $depositos
                ],
                [
                    'concepto' => 'Retiros',
                    'importe' => $retiros
                ],
                [
                    'concepto' => 'Movimiento neto',
                    'importe' => $depositos - $retiros
                ]
            ]
        ];
    }

    public function mayoresMovimientos(string $tipo): array
    {
        if (!in_array($tipo, ['DEPOSIT', 'WITHDRAWAL'], true)) {
            throw new \InvalidArgumentException(
                'Tipo de movimiento no permitido.'
            );
        }

        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                t.id AS operacion,
                CONCAT(u.first_name, ' ', u.last_name) AS socio,
                a.account_number AS cuenta,
                DATE_FORMAT(t.effective_date, '%d/%m/%Y') AS fecha,
                t.amount AS importe

             FROM transaction t
             INNER JOIN account a ON a.id = t.account_id
             INNER JOIN user u ON u.id = a.user_id

             WHERE t.type = :tipo

             ORDER BY t.amount DESC, t.id ASC
             LIMIT 10",
            ['tipo' => $tipo]
        );

        return [
            'titulo' => $tipo === 'DEPOSIT'
                ? 'Los 10 depósitos de mayor importe'
                : 'Los 10 retiros de mayor importe',
            'tabla' => $datos
        ];
    }


    public function evolucionMensual(?int $anio = null): array
    {
        $anio = $anio ?? (int) date('Y');

        if ($anio < 2000 || $anio > 2100) {
            throw new \InvalidArgumentException(
                'Año fuera del rango permitido.'
            );
        }

        $inicio = sprintf('%04d-01-01', $anio);
        $fin = sprintf('%04d-01-01', $anio + 1);

        $registros = $this->connection->fetchAllAssociative(
            "SELECT
                MONTH(effective_date) AS mes,
                SUM(CASE WHEN type = 'DEPOSIT'
                    THEN amount ELSE 0 END) AS depositos,
                SUM(CASE WHEN type = 'WITHDRAWAL'
                    THEN amount ELSE 0 END) AS retiros,
                COUNT(*) AS operaciones
             FROM transaction
             WHERE effective_date >= :inicio
               AND effective_date < :fin
               AND type IN ('DEPOSIT', 'WITHDRAWAL')
             GROUP BY MONTH(effective_date)
             ORDER BY mes",
            [
                'inicio' => $inicio,
                'fin' => $fin
            ]
        );

        $meses = [
            1 => 'Enero',
            2 => 'Febrero',
            3 => 'Marzo',
            4 => 'Abril',
            5 => 'Mayo',
            6 => 'Junio',
            7 => 'Julio',
            8 => 'Agosto',
            9 => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre'
        ];

        $porMes = [];

        foreach ($registros as $registro) {
            $porMes[(int) $registro['mes']] = $registro;
        }

        $tabla = [];

        for ($mes = 1; $mes <= 12; $mes++) {
            $registro = $porMes[$mes] ?? [];

            $depositos = (float) ($registro['depositos'] ?? 0);
            $retiros = (float) ($registro['retiros'] ?? 0);

            $tabla[] = [
                'mes' => $meses[$mes],
                'depositos' => $depositos,
                'retiros' => $retiros,
                'movimiento_neto' => $depositos - $retiros,
                'operaciones' => (int) ($registro['operaciones'] ?? 0)
            ];
        }

        return [
            'titulo' => 'Evolución mensual de depósitos y retiros ' . $anio,
            'tabla' => $tabla
        ];
    }


    public function movimientosPorSocio(int $socioId): array
    {
        if ($socioId <= 0) {
            throw new \InvalidArgumentException(
                'Debe seleccionar un socio válido.'
            );
        }

        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                DATE_FORMAT(t.effective_date, '%d/%m/%Y') AS fecha,
                a.account_number AS cuenta,
                t.type AS operacion,
                t.description AS descripcion,
                t.amount AS importe

             FROM transaction t
             INNER JOIN account a ON a.id = t.account_id
             WHERE a.user_id = :socio
             ORDER BY t.effective_date DESC, t.id DESC",
            ['socio' => $socioId]
        );

        return [
            'titulo' => 'Movimientos financieros del socio',
            'tabla' => $datos
        ];
    }

}
