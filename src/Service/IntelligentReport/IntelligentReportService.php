<?php

namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

class IntelligentReportService
{
    public function __construct(
        private Connection $connection,
        private SavingsReportService $ahorros,
        private LoanReportService $cartera
    ) {}

    public function consultar(string $pregunta): array
    {
        $texto = mb_strtolower(trim($pregunta));

        $texto = strtr($texto, [
            'á' => 'a', 'é' => 'e', 'í' => 'i',
            'ó' => 'o', 'ú' => 'u'
        ]);

        if ($texto === '') {
            return [
                'titulo' => 'Consulta vacía',
                'mensaje' => 'Escribe una pregunta para generar un informe.'
            ];
        }

        $inicio = null;
        $fin = null;

        $meses = [
            'enero' => 1, 'febrero' => 2, 'marzo' => 3,
            'abril' => 4, 'mayo' => 5, 'junio' => 6,
            'julio' => 7, 'agosto' => 8, 'septiembre' => 9,
            'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12
        ];

        if (preg_match(
            '/\b(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\s+(?:de\s+)?(\d{4})\b/',
            $texto,
            $coincidencia
        )) {
            $mes = $meses[$coincidencia[1]];
            $anio = (int) $coincidencia[2];

            $inicio = sprintf('%04d-%02d-01', $anio, $mes);
            $fin = date('Y-m-d', strtotime($inicio . ' +1 month'));
        } elseif (str_contains($texto, 'este mes')) {
            $inicio = date('Y-m-01');
            $fin = date('Y-m-d', strtotime($inicio . ' +1 month'));
        } elseif (str_contains($texto, 'este ano')) {
            $inicio = date('Y-01-01');
            $fin = date('Y-01-01', strtotime('+1 year'));
        }

        $filtro = '';
        $parametros = [];

        if ($inicio !== null) {
            $filtro = ' AND effective_date >= :inicio AND effective_date < :fin';
            $parametros = [
                'inicio' => $inicio,
                'fin' => $fin
            ];
        }


        // Consultas que requieren informes especializados.
        // No responder con un saldo general.

        // INICIO INFORMES AHORROS V2

        if (
            str_contains($texto, 'mayores ahorros') ||
            str_contains($texto, 'mas ahorros')
        ) {
            return $this->ahorros->rankingMayores();
        }

        if (
            str_contains($texto, 'menores ahorros') ||
            str_contains($texto, 'menos ahorros')
        ) {
            return $this->ahorros->rankingMenores();
        }

        if (
            str_contains($texto, 'promedio') &&
            (
                str_contains($texto, 'saldo') ||
                str_contains($texto, 'cuenta')
            )
        ) {
            return $this->ahorros->promedio();
        }

        if (
            str_contains($texto, 'saldo cero') ||
            str_contains($texto, 'sin saldo')
        ) {
            return $this->ahorros->cuentasSaldoCero();
        }

        if (
            str_contains($texto, 'cuantas cuentas') ||
            str_contains($texto, 'total de cuentas')
        ) {
            return $this->ahorros->totalCuentas();
        }

        if (
            str_contains($texto, 'total de ahorros') ||
            str_contains($texto, 'dinero tenemos ahorrado') ||
            str_contains($texto, 'saldo acumulado')
        ) {
            return $this->ahorros->totalAhorros();
        }

        // FIN INFORMES AHORROS V2




        // INICIO INDICADORES CARTERA V3

        if (
            str_contains($texto, 'capital programado') ||
            str_contains($texto, 'capital total programado')
        ) {
            return $this->cartera->capitalProgramado();
        }

        if (
            str_contains($texto, 'intereses programados') ||
            str_contains($texto, 'interes programado')
        ) {
            return $this->cartera->interesesProgramados();
        }

        if (
            str_contains($texto, 'saldo pendiente total de cuotas') ||
            str_contains($texto, 'total pendiente de cuotas')
        ) {
            return $this->cartera->saldoPendienteCuotas();
        }

        // FIN INDICADORES CARTERA V3

        // INICIO CARTERA V2

        if (
            str_contains($texto, 'cuantas cuotas estan vencidas') ||
            str_contains($texto, 'cantidad de cuotas vencidas')
        ) {
            return $this->cartera->cantidadVencidas();
        }

        if (
            str_contains($texto, 'valor de las cuotas vencidas') ||
            str_contains($texto, 'valor vencido')
        ) {
            return $this->cartera->valorVencido();
        }

        if (
            str_contains($texto, 'proximos 30 dias') ||
            str_contains($texto, 'proximos vencimientos')
        ) {
            return $this->cartera->proximosVencimientos();
        }

        // FIN CARTERA V2

        // INICIO INFORMES CARTERA V1

        if (
            str_contains($texto, 'resumen general de cuotas') ||
            str_contains($texto, 'resumen de cuotas')
        ) {
            return $this->cartera->resumenVencimientos();
        }

        if (
            str_contains($texto, 'cuotas vencidas') ||
            str_contains($texto, 'cuotas estan vencidas')
        ) {
            return $this->cartera->cuotasVencidas();
        }

        if (
            str_contains($texto, 'cuotas por estado') ||
            str_contains($texto, 'cuotas tenemos') ||
            str_contains($texto, 'cuotas pendientes') ||
            str_contains($texto, 'cuotas pagadas') ||
            str_contains($texto, 'cuotas parciales')
        ) {
            return $this->cartera->cuotasPorEstado();
        }

        if (
            str_contains($texto, 'prestamos por estado') ||
            str_contains($texto, 'prestamos tenemos') ||
            str_contains($texto, 'prestamos aprobados') ||
            str_contains($texto, 'prestamos rechazados')
        ) {
            return $this->cartera->prestamosPorEstado();
        }

        // FIN INFORMES CARTERA V1

        $intencionesEspeciales = [
            'evolucion' => [
                'evolucion',
                'evolucionado',
                'crecimiento',
                'tendencia',
                'historico'
            ],
            'ranking' => [
                'mayores',
                'menores',
                'ranking',
                'clasificacion'
            ],
            'morosidad' => [
                'morosidad',
                'morosos',
                'vencidas',
                'vencidos'
            ],
            'intereses' => [
                'intereses cobrados',
                'intereses pendientes',
                'ganancias por intereses'
            ]
        ];

        foreach ($intencionesEspeciales as $tipo => $palabras) {
            foreach ($palabras as $palabra) {
                if (str_contains($texto, $palabra)) {
                    return [
                        'titulo' => 'Informe especializado pendiente',
                        'mensaje' => 'La consulta requiere el informe '
                            . $tipo
                            . ', que todavia no esta implementado.'
                    ];
                }
            }
        }




        if (str_contains($texto, 'deposit') ||
            str_contains($texto, 'ingreso')) {

            $total = $this->connection->fetchOne(
                "SELECT COALESCE(SUM(amount),0)
                 FROM transaction
                 WHERE type = 'DEPOSIT'" . $filtro,
                $parametros
            );

            return [
                'titulo' => 'Informe de depósitos',
                'valor' => number_format((float)$total, 2, ',', '.'),
                'unidad' => 'USD',
                'periodo' => $inicio
                    ? $inicio . ' hasta ' . $fin . ' (fin exclusivo)'
                    : 'Histórico'
            ];
        }

        if (str_contains($texto, 'retiro') ||
            str_contains($texto, 'egreso')) {

            $total = $this->connection->fetchOne(
                "SELECT COALESCE(SUM(amount),0)
                 FROM transaction
                 WHERE type = 'WITHDRAWAL'" . $filtro,
                $parametros
            );

            return [
                'titulo' => 'Informe de retiros',
                'valor' => number_format((float)$total, 2, ',', '.'),
                'unidad' => 'USD'
            ];
        }

        // Las clasificaciones requieren un informe especifico.
        // Nunca deben responderse con el saldo global.
        if (
            preg_match(
                '/\\b(mayores|menores|mas|menos|ranking|top)\\b/u',
                $texto
            )
            && preg_match(
                '/\\b(socios?|cuentas?|ahorros?|saldos?)\\b/u',
                $texto
            )
        ) {
            return [
                'titulo' => 'Informe pendiente de implementacion',
                'mensaje' => 'Esta clasificacion de socios todavia no esta disponible. Puedes guardar la pregunta en el banco.'
            ];
        }

        if (str_contains($texto, 'saldo') ||
            str_contains($texto, 'ahorro')) {

            $total = $this->connection->fetchOne(
                "SELECT COALESCE(SUM(current_balance),0)
                 FROM account"
            );

            return [
                'titulo' => 'Saldo acumulado de cuentas',
                'valor' => number_format((float)$total, 2, ',', '.'),
                'unidad' => 'USD'
            ];
        }

        if (str_contains($texto, 'cuota')) {

            $datos = $this->connection->fetchAllAssociative(
                "SELECT status, COUNT(*) AS total
                 FROM loan_installment
                 GROUP BY status"
            );

            return [
                'titulo' => 'Estado de cuotas',
                'tabla' => $datos
            ];
        }

        if (str_contains($texto, 'prestamo')) {

            $datos = $this->connection->fetchAllAssociative(
                "SELECT status, COUNT(*) AS total
                 FROM loan
                 GROUP BY status"
            );

            return [
                'titulo' => 'Estado de préstamos',
                'tabla' => $datos
            ];
        }

        return [
            'titulo' => 'Consulta no reconocida',
            'mensaje' => 'Prueba preguntando por depósitos, retiros, saldos, préstamos o cuotas.'
        ];
    }
}
