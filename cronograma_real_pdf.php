<?php
// cronograma_real_pdf.php - CRONOGRAMA 100% REAL (BLINDADO CONTRA NULOS)
define('FPDF_FONTPATH', 'fpdf186/font/');
require('fpdf186/fpdf.php');
require('db.php');

$nsa = $_GET['nsa'] ?? '';
$nombrePrestamo = $_GET['prestamo'] ?? '';

if (empty($nsa) || empty($nombrePrestamo)) die("Error: Faltan datos.");


// --- INICIO MAGIA DE CACHÉ (24 HORAS) ---
// Limpiamos el nombre del préstamo de espacios o caracteres raros para usarlo como nombre de archivo
$prestamoLimpio = preg_replace('/[^a-zA-Z0-9]/', '', $nombrePrestamo);
$rutaArchivoPdf = __DIR__ . '/pdfs_generados/crono_real_' . $nsa . '_' . $prestamoLimpio . '.pdf';

if (file_exists($rutaArchivoPdf) && (time() - filemtime($rutaArchivoPdf)) < 86400) {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Cronograma_' . $prestamoLimpio . '.pdf"');
        readfile($rutaArchivoPdf);
        exit; // ¡Este exit es el que hace que cargue a la velocidad de la luz!
    }

// =======================================================================
// 1. OBTENER LOS DATOS ORIGINALES DEL DESEMBOLSO (VERSIÓN DEFINITIVA)
// =======================================================================
$sqlPrestamo = "SELECT * FROM (
                    SELECT S.NUMEROCUENTA, S.PERIODO, S.NUMEROSOLICITUD,
                           S.PRESTAMO, S.MONTOSOLICITADO, S.MONTOOTORGADO, S.NUMEROCUOTAS, S.MONTOCUOTA, S.SALDOPRESTAMO,
                           S.CUOTASPAGADAS, 
                           TO_CHAR(NVL(S.FECHAPROGRAMACION, S.FECHASOLICITUD), 'DD/MM/YYYY') AS FECHA_INICIO,
                           SP.TASAINTERES, SP.FORMADEGRAVAMEN, SP.DEGRAVAMEN, 
                           SP.DIASPAGO, SP.PERIODOGRACIA, SP.TIPOCUOTA,
                           PR.CONDICION AS CONDICION_REAL, 
                        -- El dato maestro de la tabla PRESTAMO
                        PR.REAJUSTE AS REAJUSTE_OFICIAL,
                        PR.TOTALREAJUSTE AS TOTALREAJUSTE_OFICIAL,
                        PR.MONTOCUOTA AS CUOTA_OFICIAL,
                           NVL(PD.TIPOINTERES, 2) AS TIPO_INTERES_REAL,
                           (SELECT NOMBRESCOMPLETOS FROM WEBLOGIN WHERE C_SOCIO = S.NSA AND ROWNUM=1) AS NOMBRE,
                           NVL(SY9.TBLDESCRI, '19') AS DIA_BLOQUEO
                    FROM SISGODBA.VHD_SEGUIMIENTOPRESTAMOS S
                    JOIN SISGODBA.SOLICITUDPRESTAMO SP 
                      ON S.NUMEROCUENTA = SP.NUMEROCUENTA 
                     AND S.PERIODO = SP.PERIODO 
                     AND S.NUMEROSOLICITUD = SP.NUMEROSOLICITUD
                    JOIN SISGODBA.PRESTAMO PR -- Unimos la tabla maestra
                      ON S.NUMEROCUENTA = PR.NUMEROCUENTA
                     AND S.PERIODO = PR.PERIODO
                     AND S.NUMEROSOLICITUD = PR.NUMEROSOLICITUD
                    LEFT JOIN SISGODBA.PRESTAMODETALLE PD 
                      ON SP.PERIODO = PD.PERIODOSOLICITUD 
                     AND SP.NUMEROSOLICITUD = PD.NUMEROSOLICITUD
                    LEFT JOIN SISGODBA.DATOSSOCIO DS ON S.CODIGOPERSONA = DS.CODIGOPERSONA
                    LEFT JOIN SISGODBA.SYST900 SY9 ON DS.DESTINOENVIO = SY9.TBLCODARG AND SY9.TBLCODTAB = 94
                    WHERE S.NSA = :nsa 
                      AND UPPER(S.PRESTAMO) LIKE UPPER(:nom) 
                      AND S.ESTPR = 2 
                    ORDER BY S.FECHASOLICITUD DESC
                ) WHERE ROWNUM = 1";

$stmt = oci_parse($conn, $sqlPrestamo);
oci_bind_by_name($stmt, ":nsa", $nsa);
$likePrestamo = "%" . $nombrePrestamo . "%";
oci_bind_by_name($stmt, ":nom", $likePrestamo);
oci_execute($stmt);
$prestamo = oci_fetch_assoc($stmt);
oci_free_statement($stmt);

if (!$prestamo) {
    die("No se encontró el préstamo activo '$nombrePrestamo' para este socio.");
}

// === EL BLINDAJE: Si viene nulo, le ponemos el valor por defecto ===
$diaBloqueo     = str_pad(trim($prestamo['DIA_BLOQUEO'] ?? '19'), 2, '0', STR_PAD_LEFT);
$cuotasPagadas  = (int)($prestamo['CUOTASPAGADAS'] ?? 0);
$fechaInicio    = $prestamo['FECHA_INICIO'] ?? date('d/m/Y');

// 1. Datos base del préstamo
$montoSol       = (float)($prestamo['MONTOSOLICITADO'] ?? 0);
$numCuotas      = (int)($prestamo['NUMEROCUOTAS'] ?? 1);
$tasaInteres    = (float)($prestamo['TASAINTERES'] ?? 0);

// Extraemos la cuota y reajustes OFICIALES de la tabla maestra
$cuotaOficial = (float)($prestamo['CUOTA_OFICIAL'] ?? $prestamo['MONTOCUOTA']);
$reajusteOficial = (float)($prestamo['REAJUSTE_OFICIAL'] ?? 0);
$totalReajusteOficial = (float)($prestamo['TOTALREAJUSTE_OFICIAL'] ?? 0);

// Usamos la CONDICION_REAL que viene directo de la tabla maestra PRESTAMO
$condicion      = isset($prestamo['CONDICION_REAL']) && $prestamo['CONDICION_REAL'] !== '' ? (int)$prestamo['CONDICION_REAL'] : 2;
$diasPago       = (int)($prestamo['DIASPAGO'] ?? 30);
$gracia         = (int)($prestamo['PERIODOGRACIA'] ?? 0);
$tipoCuota      = (int)($prestamo['TIPOCUOTA'] ?? 2);
$tipoTarifa     = 2; 
$nCuota         = 1;

// 2. FORZAMOS el Tipo 3 (Sistema Francés / Cuota Constante)
$tipoInteres    = 3; 

// 3. Extraemos la cuota oficial
$montoCuotaReal = (float)($prestamo['MONTOCUOTA'] ?? 0);

// 4. Variables de desgravamen originales
$formaDegra     = (int)($prestamo['FORMADEGRAVAMEN'] ?? 2);
$degra          = (float)($prestamo['DEGRAVAMEN'] ?? 0);
// =======================================================================
// MAGIA FINANCIERA: AUTO-CORRECCIÓN DE DESGRAVAMEN / GASTOS OCULTOS
// =======================================================================
// Ahora sí, PHP ya conoce $montoCuotaReal antes de hacer el cálculo
if ($montoCuotaReal > 0 && $tasaInteres > 0 && $tipoInteres == 3 && $numCuotas > 0) {
    $tasaDecimal = $tasaInteres / 100;
    
    // Ingeniería Inversa: ¿Cuánto capital REAL se necesita para generar la cuota exacta?
    $factor = (1 - pow(1 + $tasaDecimal, -$numCuotas)) / $tasaDecimal;
    $capitalRealNecesario = $montoCuotaReal * $factor;
    
    // Si el capital necesario es mayor al solicitado, la diferencia es el Desgravamen oculto
    if ($capitalRealNecesario > $montoSol && $degra == 0) {
        $degra = round($capitalRealNecesario - $montoSol, 2);
        $formaDegra = 2; // El código 2 obliga a Oracle a sumarle este seguro al capital
    }
}

$diasPago     = (int)($prestamo['DIASPAGO'] ?? 30);
$gracia       = (int)($prestamo['PERIODOGRACIA'] ?? 0);
$tipoCuota    = (int)($prestamo['TIPOCUOTA'] ?? 2);
// Cambiamos el respaldo al Tipo 3 (Interés al Rebatir - Cuota Fija / Francés)
$tipoInteres = 3;// Extraemos la cuota real para tenerla como referencia
$montoCuotaReal = (float)($prestamo['MONTOCUOTA'] ?? 0);
$tipoTarifa   = 2; 
$nCuota       = 1;

// =======================================================================
// 2. EJECUTAR LA CALCULADORA
// =======================================================================

$sqlCalc = "BEGIN IM\$_CRONOGRAMA.TRAMA(P_TipoInteres => :tipo_interes, P_Condicion => :condicion, P_Fecha => TO_DATE(:fecha_prog, 'DD/MM/YYYY'), P_Monto => :monto, P_NumeroCuotas => :cuotas, P_TipoTarifa => :tipo_tarifa, P_Tarifa => :tarifa, P_FormaDegravamen => :forma_degra, P_Degravamen => :degra, P_DiasPago => :dias_pago, P_PeriodoGracia => :gracia, P_TipoCuota => :tipo_cuota, pNCuota => :n_cuota, P_Primero => TO_DATE(:fecha_primera, 'DD/MM/YYYY'), pNumeroCuota => :out_num, pFechaCancelacion => :out_fecha, pInteres => :out_int, pReajuste => :out_reaj, pAmortizacion => :out_amor, pMontoCuota => :out_monto_cuota, pSaldo => :out_saldo); END;";
// 1. Obtenemos la fecha original de la base de datos (Ej: '13/02/2026')
$fechaInicioOriginal = $prestamo['FECHA_INICIO'] ?? date('d/m/Y');

// =======================================================================
// =======================================================================
// REGLA DE NEGOCIO: CIERRE DE PLANILLA Y FECHA DE PRIMERA CUOTA
// =======================================================================
$fechaInicioOriginal = $prestamo['FECHA_INICIO'] ?? date('d/m/Y');
$timestampInicio = strtotime(str_replace('/', '-', $fechaInicioOriginal));

// 1. Enviamos la fecha real exacta para que Oracle calcule los 39 días perfectos (10.83 de reajuste)
$fechaParaOracle = $fechaInicioOriginal;

// PARCHE ANTIFALLOS: Declaramos esta variable para que la línea 153 no tire error
$fechaInicioAjustada = $fechaParaOracle; 

// 2. Aplicamos la regla del "Salto de Mes" (Cierre de Planilla)
$diaDesembolso = (int)date('d', $timestampInicio);
$diaBloqueoBase = (int)($prestamo['DIA_BLOQUEO'] ?? 19);
$diaCorteReal = $diaBloqueoBase + 2; 

if ($condicion == 1 && $diaDesembolso > $diaCorteReal) {
    $mesesASumar = 2;
} else {
    $mesesASumar = 1;
}

$mesObjetivo = (int)date('m', $timestampInicio) + $mesesASumar;
$anioObjetivo = (int)date('Y', $timestampInicio);

if ($mesObjetivo > 12) {
    $mesObjetivo -= 12;
    $anioObjetivo++;
}

$ultimoDiaMes = date('t', strtotime("$anioObjetivo-$mesObjetivo-01"));
$fechaPrimeraCuota = sprintf("%02d/%02d/%04d", $ultimoDiaMes, $mesObjetivo, $anioObjetivo);


// 3. Esta es la variable que ahora debes "bindear" (oci_bind_by_name) al parámetro P_Fecha
$fechaParaOracle = $fechaInicioAjustada;

$stmtC = oci_parse($conn, $sqlCalc);
oci_bind_by_name($stmtC, ":tipo_interes", $tipoInteres);
oci_bind_by_name($stmtC, ":condicion", $condicion);
oci_bind_by_name($stmtC, ":fecha_prog", $fechaParaOracle); 
// VINCULAMOS LA NUEVA FECHA INTELIGENTE
oci_bind_by_name($stmtC, ":fecha_primera", $fechaPrimeraCuota); 
oci_bind_by_name($stmtC, ":monto", $montoSol);
oci_bind_by_name($stmtC, ":cuotas", $numCuotas);
oci_bind_by_name($stmtC, ":tipo_tarifa", $tipoTarifa);
oci_bind_by_name($stmtC, ":tarifa", $tasaInteres);
oci_bind_by_name($stmtC, ":forma_degra", $formaDegra);
oci_bind_by_name($stmtC, ":degra", $degra);
oci_bind_by_name($stmtC, ":dias_pago", $diasPago);
oci_bind_by_name($stmtC, ":gracia", $gracia);
oci_bind_by_name($stmtC, ":tipo_cuota", $tipoCuota);
oci_bind_by_name($stmtC, ":n_cuota", $nCuota);

// Variables OUT de tamaño seguro
oci_bind_by_name($stmtC, ":out_num", $out_num, 8000);
oci_bind_by_name($stmtC, ":out_fecha", $out_fecha, 8000);
oci_bind_by_name($stmtC, ":out_int", $out_int, 8000);
oci_bind_by_name($stmtC, ":out_reaj", $out_reaj, 8000);
oci_bind_by_name($stmtC, ":out_amor", $out_amor, 8000);
oci_bind_by_name($stmtC, ":out_monto_cuota", $out_monto_cuota, 8000);
oci_bind_by_name($stmtC, ":out_saldo", $out_saldo, 8000);

// Forzamos la ejecución para capturar el error si ocurre
if (!oci_execute($stmtC)) {
    $e = oci_error($stmtC);
    die("Error crítico de Oracle al calcular: " . $e['message']);
}

// Limpiamos la salida
$out_num = trim($out_num ?? '');
if (empty($out_num)) {
    die("Error: El paquete matemático devolvió un cronograma vacío. Verifica la información del préstamo.");
}

$arrNum   = explode('@', rtrim($out_num ?? '', '@'));
$arrFec   = explode('@', rtrim($out_fecha ?? '', '@'));
$arrInt   = explode('@', rtrim($out_int ?? '', '@'));
$arrAmo   = explode('@', rtrim($out_amor ?? '', '@'));
$arrMonto = explode('@', rtrim($out_monto_cuota ?? '', '@'));
$arrReaj  = explode('@', rtrim($out_reaj ?? '', '@'));    
$arrSaldo = explode('@', rtrim($out_saldo ?? '', '@'));   

// =======================================================================
// 3. DIBUJAR PDF 
// =======================================================================
class PDF extends FPDF {


    


    function Header() {
        if(file_exists('logo.png')) $this->Image('logo.png', 10, 8, 22);
        $this->SetFont('Arial', 'B', 14); $this->SetTextColor(33, 64, 154);
        $this->Cell(0, 5, utf8_decode('COOPERATIVA DE SERVICIOS MÚLTIPLES "MANUEL POLO JIMÉNEZ"'), 0, 1, 'C');
        $this->SetFont('Arial', 'B', 11); $this->SetFillColor(240); 
        $this->Ln(4);
        $this->Cell(0, 7, 'CRONOGRAMA DE PAGOS OFICIAL', 0, 1, 'C', true);
        $this->Ln(4);
    }
}

$pdf = new PDF();
$pdf->AddPage();
// ... (tu código donde configuras FPDF, AddPage, Título, etc.) ...

// Dibujamos los datos del socio
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(35, 6, 'Socio:', 0, 0, 'L');
$pdf->SetFont('Arial', '', 10);
// Usamos utf8_decode para que las Ñ y tildes del nombre salgan perfectas
$pdf->Cell(0, 6, utf8_decode($prestamo['NOMBRE'] ?? 'SOCIO NO REGISTRADO'), 0, 1, 'L');

$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(35, 6, 'Nro. Serie (NSA):', 0, 0, 'L');
$pdf->SetFont('Arial', '', 10);
$pdf->Cell(0, 6, $nsa, 0, 1, 'L');

// Agregamos un salto de línea pequeño antes de seguir con los datos del préstamo
$pdf->Ln(4);

$pdf->SetFont('Arial', 'B', 9);
$pdf->SetFillColor(235, 240, 245);
$pdf->Cell(0, 6, ' DETALLES DEL PRESTAMO', 0, 1, 'L', true);
$pdf->Ln(2);

$pdf->SetFont('Arial', '', 9);
$pdf->Cell(35, 6, utf8_decode('Tipo de Préstamo:'), 0, 0); $pdf->SetFont('Arial', 'B', 9); $pdf->Cell(65, 6, utf8_decode($prestamo['PRESTAMO']), 0, 0);
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(40, 6, 'Tasa Efectiva Mensual:', 0, 0); $pdf->Cell(40, 6, $tasaInteres.' %', 0, 1);

$pdf->Cell(35, 6, 'Monto Otorgado:', 0, 0);; $pdf->SetTextColor(0, 128, 0); $pdf->SetFont('Arial', 'B', 9); $pdf->Cell(65, 6, 'S/ '.number_format($montoSol, 2), 0, 0);
$pdf->SetTextColor(0); $pdf->SetFont('Arial', '', 9);
$pdf->Cell(40, 6, 'Nro. de Cuotas:', 0, 0); $pdf->Cell(40, 6, $numCuotas.' Meses', 0, 1);
$pdf->Cell(35, 6, 'Cuota Mensual:', 0, 0); $pdf->SetFont('Arial', 'B', 9); $pdf->Cell(65, 6, 'S/ '.number_format($montoCuotaReal, 2), 0, 1);
$pdf->SetFont('Arial', '', 9);
$pdf->Ln(4);

// Cabecera de Tabla
$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(0, 6, ' TABLA DE AMORTIZACION', 0, 1, 'L', true);
$pdf->Ln(1);

$header = ['Cuota', 'Vencimiento', 'Amortizacion', 'Interes', 'Reajuste', 'Cuota Total', 'Saldo', 'Estado / Limite'];
$w = [10, 22, 23, 20, 20, 25, 25, 45]; // Total: 180mm. Entra perfecto en la página.
$pdf->SetFont('Arial', 'B', 8); $pdf->SetFillColor(33, 64, 154); $pdf->SetTextColor(255);
for($i=0; $i<count($header); $i++) $pdf->Cell($w[$i], 7, utf8_decode($header[$i]), 1, 0, 'C', true);
$pdf->Ln();

$pdf->SetFont('Arial', '', 8); $pdf->SetTextColor(0);
$fill = false;
$totalMonto = 0;
$saldoDeudorActual = $montoSol;

for ($i = 0; $i < count($arrNum); $i++) {
    // Protección estricta
    if (empty($arrNum[$i]) || !isset($arrFec[$i]) || !isset($arrInt[$i])) continue;

    $fechaReg = substr($arrFec[$i], 0, 2) . '/' . substr($arrFec[$i], 2, 2) . '/' . substr($arrFec[$i], 4, 4);
    $mesAnio = substr($arrFec[$i], 2, 6); 
    $fechaBloqueo = $diaBloqueo . '/' . substr($mesAnio, 0, 2) . '/' . substr($mesAnio, 2, 4);
    
    // -------------------------------------------------------------
    // LA MAGIA DE LA VERDAD ABSOLUTA
    // -------------------------------------------------------------
    $interesFila = (float)$arrInt[$i]; // Tomamos el interés exacto de la calculadora
    $reajusteFila = $reajusteOficial;  // Imponemos el reajuste oficial de la BD
    
    // Ajuste de los céntimos en la última cuota (Ej: 2.15 * 24 = 51.60, falta 0.01 para 51.61)
    if ($i == count($arrNum) - 1) {
        $reajusteFila = $totalReajusteOficial - ($reajusteOficial * ($numCuotas - 1));
    }
    
    $cuotaFila = $cuotaOficial; // Imponemos la cuota exacta de la BD
    
    // Matemática pura: Despejamos la amortización para que la suma sea perfecta
    $amortizacionFila = $cuotaFila - $interesFila - $reajusteFila;
    
    $saldoDeudorActual -= $amortizacionFila; // Descontamos del saldo maestro
    $totalMonto += $cuotaFila;
    
    // Evitamos que por redondeo de céntimos el saldo final quede en -0.01 o 0.01
    if ($i == count($arrNum) - 1 && abs($saldoDeudorActual) < 0.5) {
        $saldoDeudorActual = 0;
    }
    // -------------------------------------------------------------

    // Colores de pagado o no pagado
    if ((int)$arrNum[$i] <= $cuotasPagadas) {
        $pdf->SetTextColor(150, 150, 150);
    } else {
        $pdf->SetTextColor(0);
    }

    $pdf->SetFillColor(245);
    $pdf->Cell($w[0], 6, $arrNum[$i], 'LR', 0, 'C', $fill);
    $pdf->Cell($w[1], 6, $fechaReg, 'LR', 0, 'C', $fill);
    
    // Imprimimos nuestras variables perfectas
    $pdf->Cell($w[2], 6, number_format($amortizacionFila, 2), 'LR', 0, 'R', $fill);
    $pdf->Cell($w[3], 6, number_format($interesFila, 2), 'LR', 0, 'R', $fill);
    $pdf->Cell($w[4], 6, number_format($reajusteFila, 2), 'LR', 0, 'R', $fill); 
    
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->Cell($w[5], 6, number_format($cuotaFila, 2), 'LR', 0, 'R', $fill);
    $pdf->SetFont('Arial', '', 8);

    // Saldo del deudor
    $pdf->SetTextColor(80, 80, 80); 
    $pdf->Cell($w[6], 6, number_format($saldoDeudorActual, 2), 'LR', 0, 'R', $fill);
    
    // El límite de bloqueo
    if ((int)$arrNum[$i] <= $cuotasPagadas) {
        $pdf->SetTextColor(150, 150, 150);
        $pdf->Cell($w[7], 6, 'PAGADO', 'LR', 0, 'C', $fill);
    } else {
        $pdf->SetTextColor(190, 0, 0);
        $pdf->Cell($w[7], 6, 'Hasta el ' . $fechaBloqueo, 'LR', 0, 'C', $fill);
    }
    
    $pdf->SetTextColor(0);
    $pdf->Ln();
    $fill = !$fill;
}

$pdf->Cell(array_sum($w), 0, '', 'T');
$pdf->Ln(2);

$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(100, 6, 'TOTALES ESTIMADOS:', 0, 0, 'R');
$pdf->Cell(30, 6, 'S/ ' . number_format($totalMonto, 2), 0, 1, 'R');

oci_close($conn);
// Guardamos la copia física y mostramos en pantalla
$pdf->Output('F', $rutaArchivoPdf);
$pdf->Output('I', 'Cronograma_' . $prestamoLimpio . '.pdf');
?>