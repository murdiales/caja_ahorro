<?php

namespace App\Service\IntelligentReport;

use Doctrine\DBAL\Connection;

class IntelligentReportService
{
    public function __construct(
        private Connection $connection,
        private SavingsReportService $ahorros,
        private LoanReportService $cartera,
        private TransactionReportService $ventanilla,
        private DepositReasonReportService $motivos,
        private ExecutiveFinancialReportService $ejecutivo,
 private FinancialEvolutionReportService $evolucion
    ) {}

    public function consultar(string $pregunta): array
    {
        $texto = $this->normalizarPregunta($pregunta);
 
 // RECONOCIMIENTO FLEXIBLE V2

 // Cartera pendiente por préstamo
 if (
     str_contains($texto, 'cuanto nos deben') ||
     str_contains($texto, 'cuanto deben los socios') ||
     str_contains($texto, 'dinero pendiente de recuperar') ||
     str_contains($texto, 'saldo pendiente de nuestros prestamos')
 ) {
     return $this->cartera->carteraPorPrestamo();
 }

 // Ranking de cartera
 if (
     str_contains($texto, 'prestamos con mayores deudas') ||
     str_contains($texto, 'prestamos con mayor deuda') ||
     str_contains($texto, 'prestamos que mas deben')
 ) {
     return $this->cartera->rankingCartera();
 }

 // Cartera vencida por socio
 if (
     str_contains($texto, 'quienes tienen cuotas atrasadas') ||
     str_contains($texto, 'socios con cuotas atrasadas') ||
     str_contains($texto, 'socios con prestamos vencidos') ||
     str_contains($texto, 'quienes estan en mora')
 ) {
     return $this->cartera->carteraVencidaPorSocio();
 }

 // Cantidad de cuotas vencidas
 if (
     str_contains($texto, 'cuantas cuotas estan atrasadas') ||
     str_contains($texto, 'numero de cuotas vencidas')
 ) {
     return $this->cartera->cantidadVencidas();
 }

 // Resumen ejecutivo de cartera
 if (
     str_contains($texto, 'situacion de nuestra cartera') ||
     str_contains($texto, 'estado general de cartera') ||
     str_contains($texto, 'como esta nuestra cartera')
 ) {
     return $this->cartera->resumenEjecutivoCartera();
 }

 // Total de ahorros
 if (
     str_contains($texto, 'cuanto dinero tenemos ahorrado') ||
     str_contains($texto, 'cuanto tenemos en ahorros') ||
     str_contains($texto, 'total ahorrado por los socios')
 ) {
     return $this->ahorros->totalAhorros();
 }

 // FIN RECONOCIMIENTO FLEXIBLE V2


 
 
 // CORRECCION RANGOS V4.1
 // Procesar fechas desde la pregunta original.

 $preguntaFechas = mb_strtolower(trim($pregunta), 'UTF-8');

 $preguntaFechas = strtr($preguntaFechas, [
     'á'=>'a', 'é'=>'e', 'í'=>'i',
     'ó'=>'o', 'ú'=>'u', 'ñ'=>'n'
 ]);

 $tipoFechas = null;

 if (preg_match(
     '/\b(depositos?|ingresos?|ingreso|ingresaron|recaudamos|recibimos)\b/u',
     $preguntaFechas
 )) {
     $tipoFechas = 'DEPOSIT';
 } elseif (preg_match(
     '/\b(retiros?|egresos?|retiraron|retiramos)\b/u',
     $preguntaFechas
 )) {
     $tipoFechas = 'WITHDRAWAL';
 }

 if (
     $tipoFechas !== null &&
     preg_match(
         '/\b(?:entre|del)\s+(\d{1,2})\/(\d{1,2})\/(\d{4})\s+(?:y|al)\s+(\d{1,2})\/(\d{1,2})\/(\d{4})\b/u',
         $preguntaFechas,
         $rango
     )
 ) {
     $inicioTexto = sprintf(
         '%02d/%02d/%04d',
         $rango[1], $rango[2], $rango[3]
     );

     $finTexto = sprintf(
         '%02d/%02d/%04d',
         $rango[4], $rango[5], $rango[6]
     );

     $fechaInicio = \DateTimeImmutable::createFromFormat(
         '!d/m/Y', $inicioTexto
     );

     $fechaFin = \DateTimeImmutable::createFromFormat(
         '!d/m/Y', $finTexto
     );

     if (
         !$fechaInicio ||
         !$fechaFin ||
         $fechaInicio->format('d/m/Y') !== $inicioTexto ||
         $fechaFin->format('d/m/Y') !== $finTexto ||
         $fechaInicio > $fechaFin
     ) {
         return [
             'titulo' => 'Rango de fechas inválido',
             'mensaje' => 'Verifica las fechas inicial y final.'
         ];
     }

     $total = $this->connection->fetchOne(
         "SELECT COALESCE(SUM(amount), 0)
          FROM transaction
          WHERE type = :tipo
          AND effective_date >= :inicio
          AND effective_date < :fin",
         [
             'tipo' => $tipoFechas,
             'inicio' => $fechaInicio->format('Y-m-d'),
             'fin' => $fechaFin->modify('+1 day')->format('Y-m-d')
         ]
     );

     return [
         'titulo' => $tipoFechas === 'DEPOSIT'
             ? 'Ingresos entre fechas'
             : 'Egresos entre fechas',
         'valor' => number_format((float) $total, 2, ',', '.'),
         'unidad' => 'USD',
         'periodo' => $fechaInicio->format('Y-m-d')
             . ' al ' . $fechaFin->format('Y-m-d')
     ];
 }
 // FIN CORRECCION RANGOS V4.1


 
 
 // EVOLUCION FINANCIERA V7

 if (
     str_contains($texto, 'evolucion financiera') ||
     str_contains($texto, 'evolucion de ingresos y egresos') ||
     str_contains($texto, 'meses con mayores ingresos') ||
     str_contains($texto, 'meses con mayores egresos') ||
     str_contains($texto, 'resumen ejecutivo de evolucion')
 ) {
     $meses = 6;

     if (
         str_contains($texto, '12 meses') ||
         str_contains($texto, 'ultimo ano')
     ) {
         $meses = 12;
     }

     $orden = 'cronologico';

     if (str_contains($texto, 'mayores ingresos')) {
         $orden = 'ingresos';
     } elseif (str_contains($texto, 'mayores egresos')) {
         $orden = 'egresos';
     }

     return $this->evolucion->generar($meses, $orden);
 }
 // FIN EVOLUCION FINANCIERA V7

// COMPARACION MENSUAL V6

 $mesesV6 = [
     'enero'=>1, 'febrero'=>2, 'marzo'=>3,
     'abril'=>4, 'mayo'=>5, 'junio'=>6,
     'julio'=>7, 'agosto'=>8, 'septiembre'=>9,
     'octubre'=>10, 'noviembre'=>11, 'diciembre'=>12
 ];

 $patronV6 = '/\b(' .
     implode('|', array_keys($mesesV6)) .
     ')\s+(?:y|con|versus|vs)\s+(' .
     implode('|', array_keys($mesesV6)) .
     ')\s+de\s+(\d{4})\b/u';

 if (preg_match($patronV6, $texto, $comparacion)) {

     $mes1 = $mesesV6[$comparacion[1]];
     $mes2 = $mesesV6[$comparacion[2]];
     $anio = (int) $comparacion[3];

     $consultarMes = function (int $mes) use ($anio): array {

         $inicio = sprintf('%04d-%02d-01', $anio, $mes);
         $fin = (new \DateTimeImmutable($inicio))
             ->modify('+1 month')
             ->format('Y-m-d');

         $datos = $this->connection->fetchAssociative(
             "SELECT
                 COALESCE(SUM(CASE WHEN type = 'DEPOSIT'
                     THEN amount ELSE 0 END),0) AS ingresos,
                 COALESCE(SUM(CASE WHEN type = 'WITHDRAWAL'
                     THEN amount ELSE 0 END),0) AS egresos
              FROM transaction
              WHERE effective_date >= :inicio
                AND effective_date < :fin",
             [
                 'inicio'=>$inicio,
                 'fin'=>$fin
             ]
         );

         return [
             'ingresos'=>(float)($datos['ingresos'] ?? 0),
             'egresos'=>(float)($datos['egresos'] ?? 0)
         ];
     };

     $a = $consultarMes($mes1);
     $b = $consultarMes($mes2);

     $a['neto'] = $a['ingresos'] - $a['egresos'];
     $b['neto'] = $b['ingresos'] - $b['egresos'];

     $filas = [];

     foreach ([
         'ingresos'=>'Depósitos',
         'egresos'=>'Retiros',
         'neto'=>'Movimiento neto'
     ] as $clave=>$nombre) {

         $anterior = $a[$clave];
         $actual = $b[$clave];

         $variacion = $anterior != 0
             ? (($actual-$anterior)/abs($anterior))*100
             : null;

         $filas[] = [
             'indicador'=>$nombre,
             'mes_1'=>number_format($anterior,2,',','.'),
             'mes_2'=>number_format($actual,2,',','.'),
             'diferencia'=>number_format(
                 $actual-$anterior,2,',','.'
             ),
             'variacion_porcentual'=>$variacion === null
                 ? 'No calculable'
                 : number_format($variacion,2,',','.').' %'
         ];
     }

     return [
         'titulo'=>'Comparación financiera mensual',
         'tabla'=>$filas,
         'periodo'=>$comparacion[1].' vs '.
             $comparacion[2].' de '.$anio
     ];
 }
 // FIN COMPARACION MENSUAL V6

// COMPARATIVO FINANCIERO V5

 $esComparativo = (
     str_contains($texto, 'movimiento financiero de') ||
     str_contains($texto, 'cuanto ingreso y cuanto salio') ||
     str_contains($texto, 'movimiento neto') ||
     str_contains($texto, 'ingresos y egresos')
 );

 if ($esComparativo) {
     $fechaInicio = null;
     $fechaFin = null;

     $hoyComparativo = new \DateTimeImmutable('today');

     $mesesComparativo = [
         'enero'=>1, 'febrero'=>2, 'marzo'=>3,
         'abril'=>4, 'mayo'=>5, 'junio'=>6,
         'julio'=>7, 'agosto'=>8, 'septiembre'=>9,
         'octubre'=>10, 'noviembre'=>11, 'diciembre'=>12
     ];

     if (preg_match(
         '/\b(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\s+(?:de\s+)?(\d{4})\b/',
         $texto,
         $coincidencia
     )) {
         $mes = $mesesComparativo[$coincidencia[1]];
         $anio = (int) $coincidencia[2];

         $fechaInicio = new \DateTimeImmutable(
             sprintf('%04d-%02d-01', $anio, $mes)
         );

         $fechaFin = $fechaInicio->modify('+1 month');

     } elseif (str_contains($texto, 'este mes')) {
         $fechaInicio = $hoyComparativo->modify('first day of this month');
         $fechaFin = $fechaInicio->modify('+1 month');

     } elseif (str_contains($texto, 'este ano')) {
         $fechaInicio = new \DateTimeImmutable(date('Y') . '-01-01');
         $fechaFin = $fechaInicio->modify('+1 year');
     }

     if ($fechaInicio !== null) {
         $datos = $this->connection->fetchAssociative(
             "SELECT
                 COALESCE(SUM(CASE WHEN type = 'DEPOSIT'
                     THEN amount ELSE 0 END), 0) AS ingresos,
                 COALESCE(SUM(CASE WHEN type = 'WITHDRAWAL'
                     THEN amount ELSE 0 END), 0) AS egresos
              FROM transaction
              WHERE effective_date >= :inicio
                AND effective_date < :fin",
             [
                 'inicio' => $fechaInicio->format('Y-m-d'),
                 'fin' => $fechaFin->format('Y-m-d')
             ]
         );

         $ingresos = (float) ($datos['ingresos'] ?? 0);
         $egresos = (float) ($datos['egresos'] ?? 0);

         return [
             'titulo' => 'Comparativo financiero del período',
             'tabla' => [
                 [
                     'concepto' => 'Ingresos por depósitos',
                     'valor' => number_format($ingresos, 2, ',', '.')
                 ],
                 [
                     'concepto' => 'Egresos por retiros',
                     'valor' => number_format($egresos, 2, ',', '.')
                 ],
                 [
                     'concepto' => 'Movimiento neto',
                     'valor' => number_format(
                         $ingresos - $egresos, 2, ',', '.'
                     )
                 ]
             ],
             'periodo' => $fechaInicio->format('Y-m-d')
                 . ' al '
                 . $fechaFin->modify('-1 day')->format('Y-m-d')
         ];
     }
 }
 // FIN COMPARATIVO FINANCIERO V5

// RANGOS PERSONALIZADOS V4
 // Consultas de depósitos y retiros entre fechas.

 $tipoRango = null;

 if (
     preg_match('/\b(depositos?|ingresos?|ingreso|recaudamos|recibimos)\b/u', $texto)
 ) {
     $tipoRango = 'DEPOSIT';
 } elseif (
     preg_match('/\b(retiros?|egresos?|retiraron)\b/u', $texto)
 ) {
     $tipoRango = 'WITHDRAWAL';
 }

 if (
     $tipoRango !== null &&
     preg_match(
         '/\b(?:entre|del)\s+(\d{1,2})\/(\d{1,2})\/(\d{4})\s+(?:y|al)\s+(\d{1,2})\/(\d{1,2})\/(\d{4})\b/u',
         $texto,
         $fechas
     )
 ) {
     $fechaInicio = \DateTimeImmutable::createFromFormat(
         '!d/m/Y',
         sprintf('%02d/%02d/%04d', $fechas[1], $fechas[2], $fechas[3])
     );

     $fechaFin = \DateTimeImmutable::createFromFormat(
         '!d/m/Y',
         sprintf('%02d/%02d/%04d', $fechas[4], $fechas[5], $fechas[6])
     );

     if (!$fechaInicio || !$fechaFin ||
         $fechaInicio->format('d/m/Y') !==
         sprintf('%02d/%02d/%04d', $fechas[1], $fechas[2], $fechas[3]) ||
         $fechaFin->format('d/m/Y') !==
         sprintf('%02d/%02d/%04d', $fechas[4], $fechas[5], $fechas[6]) ||
         $fechaInicio > $fechaFin
     ) {
         return [
             'titulo' => 'Rango de fechas inválido',
             'mensaje' => 'Verifica las fechas inicial y final.'
         ];
     }

     $inicioSQL = $fechaInicio->format('Y-m-d');
     $finSQL = $fechaFin->modify('+1 day')->format('Y-m-d');

     $total = $this->connection->fetchOne(
         "SELECT COALESCE(SUM(amount), 0)
          FROM transaction
          WHERE type = :tipo
          AND effective_date >= :inicio
          AND effective_date < :fin",
         [
             'tipo' => $tipoRango,
             'inicio' => $inicioSQL,
             'fin' => $finSQL
         ]
     );

     return [
         'titulo' => $tipoRango === 'DEPOSIT'
             ? 'Ingresos entre fechas'
             : 'Egresos entre fechas',
         'valor' => number_format((float) $total, 2, ',', '.'),
         'unidad' => 'USD',
         'periodo' => $inicioSQL . ' al ' .
             $fechaFin->format('Y-m-d')
     ];
 }
 // FIN RANGOS PERSONALIZADOS V4

// FILTROS INTELIGENTES V3
 // Aplicables exclusivamente a totales de depósitos y retiros.

 $periodoInicio = null;
 $periodoFin = null;

 $hoy = new \DateTimeImmutable('today');

 if (str_contains($texto, 'hoy')) {
     $periodoInicio = $hoy;
     $periodoFin = $hoy->modify('+1 day');
 } elseif (str_contains($texto, 'ayer')) {
     $periodoInicio = $hoy->modify('-1 day');
     $periodoFin = $hoy;
 } elseif (str_contains($texto, 'esta semana')) {
     $periodoInicio = $hoy->modify('monday this week');
     $periodoFin = $periodoInicio->modify('+7 days');
 } elseif (str_contains($texto, 'este mes')) {
     $periodoInicio = $hoy->modify('first day of this month');
     $periodoFin = $periodoInicio->modify('+1 month');
 } elseif (str_contains($texto, 'este ano')) {
     $periodoInicio = new \DateTimeImmutable(date('Y') . '-01-01');
     $periodoFin = $periodoInicio->modify('+1 year');
 }

 $mesesInteligentes = [
     'enero'=>1, 'febrero'=>2, 'marzo'=>3,
     'abril'=>4, 'mayo'=>5, 'junio'=>6,
     'julio'=>7, 'agosto'=>8, 'septiembre'=>9,
     'octubre'=>10, 'noviembre'=>11, 'diciembre'=>12
 ];

 if (preg_match(
     '/\b(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)\s+(?:de\s+)?(\d{4})\b/',
     $texto,
     $coincidencia
 )) {
     $mes = $mesesInteligentes[$coincidencia[1]];
     $anio = (int) $coincidencia[2];

     $periodoInicio = new \DateTimeImmutable(
         sprintf('%04d-%02d-01', $anio, $mes)
     );

     $periodoFin = $periodoInicio->modify('+1 month');
 }

 $tipoMovimiento = null;

 if (
     str_contains($texto, 'deposito') ||
     str_contains($texto, 'ingreso') ||
     str_contains($texto, 'recaudamos') ||
     str_contains($texto, 'recibimos')
 ) {
     $tipoMovimiento = 'DEPOSIT';
 } elseif (
     str_contains($texto, 'retiro') ||
     str_contains($texto, 'egreso') ||
     str_contains($texto, 'retiraron')
 ) {
     $tipoMovimiento = 'WITHDRAWAL';
 }

 if ($tipoMovimiento !== null && $periodoInicio !== null) {
     $inicioSQL = $periodoInicio->format('Y-m-d');
     $finSQL = $periodoFin->format('Y-m-d');

     $total = $this->connection->fetchOne(
         "SELECT COALESCE(SUM(amount), 0)
          FROM transaction
          WHERE type = :tipo
          AND effective_date >= :inicio
          AND effective_date < :fin",
         [
             'tipo' => $tipoMovimiento,
             'inicio' => $inicioSQL,
             'fin' => $finSQL
         ]
     );

     return [
         'titulo' => $tipoMovimiento === 'DEPOSIT'
             ? 'Ingresos del período'
             : 'Egresos del período',
         'valor' => number_format((float) $total, 2, ',', '.'),
         'unidad' => 'USD',
         'periodo' => $inicioSQL . ' al ' .
             $periodoFin->modify('-1 day')->format('Y-m-d')
     ];
 }
 // FIN FILTROS INTELIGENTES V3

// INICIO INFORMES MORA BC - PRIORIDAD ALTA

        if (
            str_contains($texto, 'antiguedad de mora') ||
            str_contains($texto, 'dias de atraso por prestamo') ||
            str_contains($texto, 'mora por prestamo')
        ) {
            return $this->cartera->antiguedadMora();
        }

        if (
            str_contains($texto, 'cartera vencida por socio') ||
            str_contains($texto, 'socios con mayor cartera vencida')
        ) {
            return $this->cartera->carteraVencidaPorSocio();
        }

        // FIN INFORMES MORA BC - PRIORIDAD ALTA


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

        // INICIO RESUMEN EJECUTIVO V6

        if (
            str_contains($texto, 'resumen ejecutivo de cartera') ||
            str_contains($texto, 'situacion general de cartera')
        ) {
            return $this->cartera->resumenEjecutivoCartera();
        }

        // FIN RESUMEN EJECUTIVO V6

        // INICIO CARTERA V4

        if (
            str_contains($texto, 'cartera pendiente por prestamo') ||
            str_contains($texto, 'saldo pendiente por prestamo')
        ) {
            return $this->cartera->carteraPorPrestamo();
        }

        if (
            str_contains($texto, 'prestamos con mayor saldo pendiente') ||
            str_contains($texto, 'prestamos con mayores saldos pendientes')
        ) {
            return $this->cartera->rankingCartera();
        }

        // FIN CARTERA V4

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







        // INICIO REPORTE EJECUTIVO GENERAL

        if (
            str_contains($texto, 'reporte ejecutivo general') ||
            str_contains($texto, 'balance general de la caja') ||
            str_contains($texto, 'resumen financiero general')
        ) {
            return $this->ejecutivo->generar();
        }

        // FIN REPORTE EJECUTIVO GENERAL

        // INICIO CONCILIACION DEPOSITOS

        if (
            str_contains($texto, 'conciliacion de depositos') ||
            str_contains($texto, 'depositos sin clasificar')
        ) {
            return $this->motivos->conciliacionDepositos();
        }

        // FIN CONCILIACION DEPOSITOS

        // INICIO INFORMES POR MOTIVO

        if (
            str_contains($texto, 'depositos por motivo') ||
            str_contains($texto, 'depositos clasificados por motivo') ||
            str_contains($texto, 'recaudacion por motivo')
        ) {
            return $this->motivos->reportePorMotivo();
        }

        // FIN INFORMES POR MOTIVO

        // INICIO VENTANILLA V3

        if (
            str_contains($texto, 'evolucion mensual') ||
            str_contains($texto, 'evolucionaron los depositos') ||
            str_contains($texto, 'comparacion mensual de movimientos')
        ) {
            $anio = (int) date('Y');

            if (preg_match('/\\b(20[0-9]{2})\\b/', $texto, $coincidencia)) {
                $anio = (int) $coincidencia[1];
            }

            return $this->ventanilla->evolucionMensual($anio);
        }

        // FIN VENTANILLA V3

        // INICIO VENTANILLA V2

        if (
            str_contains($texto, 'mayores depositos') ||
            str_contains($texto, 'depositos mas altos') ||
            str_contains($texto, '10 depositos')
        ) {
            return $this->ventanilla->mayoresMovimientos('DEPOSIT');
        }

        if (
            str_contains($texto, 'mayores retiros') ||
            str_contains($texto, 'retiros mas altos') ||
            str_contains($texto, '10 retiros')
        ) {
            return $this->ventanilla->mayoresMovimientos('WITHDRAWAL');
        }

        // FIN VENTANILLA V2

        // INICIO VENTANILLA V1

        if (
            str_contains($texto, 'resumen mensual de movimientos') ||
            str_contains($texto, 'movimiento financiero del mes')
        ) {
            return $this->ventanilla->resumenMensual();
        }

        if (
            str_contains($texto, 'depositos') ||
            str_contains($texto, 'retiros')
        ) {
            $tipo = str_contains($texto, 'depositos')
                ? 'DEPOSIT'
                : 'WITHDRAWAL';

            if (
                str_contains($texto, 'hoy') ||
                str_contains($texto, 'diarios')
            ) {
                return $this->ventanilla->movimientos(
                    $tipo,
                    'hoy'
                );
            }

            if (
                str_contains($texto, 'este mes') ||
                str_contains($texto, 'del mes') ||
                str_contains($texto, 'mensuales')
            ) {
                return $this->ventanilla->movimientos(
                    $tipo,
                    'mes'
                );
            }

            if (
                str_contains($texto, 'este ano') ||
                str_contains($texto, 'del ano') ||
                str_contains($texto, 'anuales')
            ) {
                return $this->ventanilla->movimientos(
                    $tipo,
                    'anio'
                );
            }
        }

        // FIN VENTANILLA V1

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

 private function normalizarPregunta(string $pregunta): string
 {
     $texto = trim($pregunta);

     // Corregir secuencias UTF-8 mal interpretadas.
     $texto = strtr($texto, [
         'Ã¡' => 'á',
         'Ã©' => 'é',
         'Ã­' => 'í',
         'Ã³' => 'ó',
         'Ãº' => 'ú',
         'Ã±' => 'ñ',
     ]);

     $texto = mb_strtolower($texto, 'UTF-8');

     // Normalizar acentos.
     $texto = strtr($texto, [
         'á' => 'a',
         'é' => 'e',
         'í' => 'i',
         'ó' => 'o',
         'ú' => 'u',
         'ü' => 'u',
         'ñ' => 'n',
     ]);

     // Eliminar signos de puntuación.
     $texto = preg_replace(
         '/[^\p{L}\p{N}\s]/u',
         ' ',
         $texto
     );

     // Normalizar espacios.
     $texto = preg_replace('/\s+/u', ' ', $texto);

     return trim($texto);
 }

}
