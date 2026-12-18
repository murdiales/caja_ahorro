<?php
namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

class FinancialEvolutionReportService
{
    public function __construct(
        private Connection $connection
    ) {}

    public function generar(int $meses = 6, string $orden = 'cronologico'): array
    {
        $meses = max(1, min(12, $meses));

        $inicio = (new \DateTimeImmutable('first day of this month'))
            ->modify('-' . ($meses - 1) . ' months');

        $fin = (new \DateTimeImmutable('first day of next month'));

        $datos = $this->connection->fetchAllAssociative(
            "SELECT
                DATE_FORMAT(effective_date, '%Y-%m') AS periodo,
                COALESCE(SUM(CASE WHEN type = 'DEPOSIT'
                    THEN amount ELSE 0 END), 0) AS ingresos,
                COALESCE(SUM(CASE WHEN type = 'WITHDRAWAL'
                    THEN amount ELSE 0 END), 0) AS egresos
             FROM transaction
             WHERE effective_date >= :inicio
               AND effective_date < :fin
             GROUP BY DATE_FORMAT(effective_date, '%Y-%m')
             ORDER BY periodo",
            [
                'inicio' => $inicio->format('Y-m-d'),
                'fin' => $fin->format('Y-m-d')
            ]
        );

        $indice = [];

        foreach ($datos as $fila) {
            $indice[$fila['periodo']] = $fila;
        }

        $filas = [];
        $totalIngresos = 0;
        $totalEgresos = 0;

        for ($i = 0; $i < $meses; $i++) {
            $fecha = $inicio->modify('+' . $i . ' months');
            $periodo = $fecha->format('Y-m');

            $ingresos = (float) ($indice[$periodo]['ingresos'] ?? 0);
            $egresos = (float) ($indice[$periodo]['egresos'] ?? 0);

            $totalIngresos += $ingresos;
            $totalEgresos += $egresos;

            $filas[] = [
                'periodo' => $periodo,
                'ingresos' => $ingresos,
                'egresos' => $egresos,
                'neto' => $ingresos - $egresos
            ];
        }

        if ($orden === 'ingresos') {
            usort($filas, fn($a, $b) => $b['ingresos'] <=> $a['ingresos']);
        } elseif ($orden === 'egresos') {
            usort($filas, fn($a, $b) => $b['egresos'] <=> $a['egresos']);
        }

        $tabla = [];

        foreach ($filas as $fila) {
            // VALORES NUMERICOS V2
        $tabla[] = [
                'mes' => $fila['periodo'],
                'ingresos' => (float) $fila['ingresos'],
                'egresos' => (float) $fila['egresos'],
                'movimiento_neto' => (float) $fila['neto']
            ];
        }

        return [
            'titulo' => 'Evolución financiera de ' . $meses . ' meses',
            'tabla' => $tabla,
            'periodo' => $inicio->format('Y-m-d') . ' al ' .
                $fin->modify('-1 day')->format('Y-m-d'),
            'resumen' => [
                'total_ingresos' => number_format($totalIngresos, 2, ',', '.'),
                'total_egresos' => number_format($totalEgresos, 2, ',', '.'),
                'movimiento_neto' => number_format(
                    $totalIngresos - $totalEgresos, 2, ',', '.'
                )
            ]
        ];
    }
}
