<?php
// cronograma_pdf.php - SIMULADOR INTELIGENTE (Auto-Aprende de la BD)
define('FPDF_FONTPATH', 'fpdf186/font/');
require('fpdf186/fpdf.php');
require('db.php');

// 1. Recibimos los datos que el bot recolectó
$tipoPrestamo = $_GET['tipo'] ?? '';
$montoSol     = (float)($_GET['monto'] ?? 0);
$numCuotas    = (int)($_GET['cuotas'] ?? 1);

if (empty($tipoPrestamo) || $montoSol <= 0 || $numCuotas <= 0) {
    die("Error: Faltan datos para la simulación.");
}

// =======================================================================
// 2. EL CLONADOR: Buscar el último préstamo real de este tipo para copiar sus reglas
// =======================================================================
$sqlConfig = "SELECT * FROM (
                SELECT SP.TASAINTERES, SP.CONDICION, SP.FORMADEGRAVAMEN, SP.DEGRAVAMEN, 
                       SP.DIASPAGO, SP.PERIODOGRACIA, SP.TIPOCUOTA, 
                       NVL(PD.TIPOINTERES, 3) AS TIPO_INTERES_REAL
                FROM SISGODBA.VHD_SEGUIMIENTOPRESTAMOS S
                JOIN SISGODBA.SOLICITUDPRESTAMO SP 
                  ON S.NUMEROCUENTA = SP.NUMEROCUENTA   
                 AND S.PERIODO = SP.PERIODO 
                 AND S.NUMEROSOLICITUD = SP.NUMEROSOLICITUD
                LEFT JOIN SISGODBA.PRESTAMODETALLE PD 
                  ON SP.PERIODO = PD.PERIODOSOLICITUD 
                 AND SP.NUMEROSOLICITUD = PD.NUMEROSOLICITUD
                WHERE UPPER(S.PRESTAMO) LIKE UPPER(:nom_prestamo)
                  AND S.ESTPR = 2 
                ORDER BY S.FECHASOLICITUD DESC
             ) WHERE ROWNUM = 1";

$stmtConfig = oci_parse($conn, $sqlConfig);
$likeNom = "%" . $tipoPrestamo . "%";
oci_bind_by_name($stmtConfig, ":nom_prestamo", $likeNom);
oci_execute($stmtConfig);
$config = oci_fetch_assoc($stmtConfig);
oci_free_statement($stmtConfig);

// =======================================================================
// 3. ASIGNAR VARIABLES (Si es un préstamo nuevo sin historial, usa valores por defecto)
// =======================================================================
// Usamos el Tipo 3 por defecto (Sistema Francés / Cuota Fija) si no hay historial
$tipoInteres = (int)($config['TIPO_INTERES_REAL'] ?? 3); 
$tasaInteres = (float)($config['TASAINTERES'] ?? 1.5);   
$condicion   = (int)($config['CONDICION'] ?? 1);
$formaDegra  = (int)($config['FORMADEGRAVAMEN'] ?? 2);
$degra       = (float)($config['DEGRAVAMEN'] ?? 0);
$diasPago    = (int)($config['DIASPAGO'] ?? 30);
$gracia      = (int)($config['PERIODOGRACIA'] ?? 0);
$tipoCuota   = (int)($config['TIPOCUOTA'] ?? 2);

$tipoTarifa  = 2; // Siempre Porcentaje
$nCuota      = 1;
$fechaInicio = date('d/m/Y'); // El simulador siempre proyecta desde HOY

// =======================================================================
// 4. EJECUTAR LA CALCULADORA (Todo en 1 línea para evitar error PLS-00103)
// =======================================================================
$sqlCalc = "BEGIN IM\$_CRONOGRAMA.TRAMA(P_TipoInteres => :tipo_interes, P_Condicion => :condicion, P_Fecha => TO_DATE(:fecha_prog, 'DD/MM/YYYY'), P_Monto => :monto, P_NumeroCuotas => :cuotas, P_TipoTarifa => :tipo_tarifa, P_Tarifa => :tarifa, P_FormaDegravamen => :forma_degra, P_Degravamen => :degra, P_DiasPago => :dias_pago, P_PeriodoGracia => :gracia, P_TipoCuota => :tipo_cuota, pNCuota => :n_cuota, P_Primero => LAST_DAY(ADD_MONTHS(TO_DATE(:fecha_prog2, 'DD/MM/YYYY'), 1)), pNumeroCuota => :out_num, pFechaCancelacion => :out_fecha, pInteres => :out_int, pReajuste => :out_reaj, pAmortizacion => :out_amor, pMontoCuota => :out_monto_cuota, pSaldo => :out_saldo); END;";

$stmtC = oci_parse($conn, $sqlCalc);
oci_bind_by_name($stmtC, ":tipo_interes", $tipoInteres);
oci_bind_by_name($stmtC, ":condicion", $condicion);
oci_bind_by_name($stmtC, ":fecha_prog", $fechaInicio); 
oci_bind_by_name($stmtC, ":fecha_prog2", $fechaInicio);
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

// Variables OUT preparadas para recibir la respuesta de Oracle
oci_bind_by_name($stmtC, ":out_num", $out_num, 8000);
oci_bind_by_name($stmtC, ":out_fecha", $out_fecha, 8000);
oci_bind_by_name($stmtC, ":out_int", $out_int, 8000);
oci_bind_by_name($stmtC, ":out_reaj", $out_reaj, 8000);
oci_bind_by_name($stmtC, ":out_amor", $out_amor, 8000);
oci_bind_by_name($stmtC, ":out_monto_cuota", $out_monto_cuota, 8000);
oci_bind_by_name($stmtC, ":out_saldo", $out_saldo, 8000);

if (!oci_execute($stmtC)) {
    $e = oci_error($stmtC);
    die("Error crítico al simular: " . $e['message']);
}

// Convertimos las respuestas con separador '@' en arreglos de PHP
$arrNum   = explode('@', rtrim($out_num ?? '', '@'));
$arrFec   = explode('@', rtrim($out_fecha ?? '', '@'));
$arrInt   = explode('@', rtrim($out_int ?? '', '@'));
$arrAmo   = explode('@', rtrim($out_amor ?? '', '@'));
$arrMonto = explode('@', rtrim($out_monto_cuota ?? '', '@'));
$arrReaj  = explode('@', rtrim($out_reaj ?? '', '@'));   // NUEVO: Reajuste
$arrSaldo = explode('@', rtrim($out_saldo ?? '', '@'));  // NUEVO: Saldo Restante

// =======================================================================
// 5. DIBUJAR PDF 
// =======================================================================
class PDF extends FPDF {
    function Header() {
        if(file_exists('logo.png')) $this->Image('logo.png', 10, 8, 22);
        $this->SetFont('Arial', 'B', 14); $this->SetTextColor(33, 64, 154);
        $this->Cell(0, 5, utf8_decode('COOPERATIVA DE SERVICIOS MÚLTIPLES "MANUEL POLO JIMÉNEZ"'), 0, 1, 'C');
        $this->SetFont('Arial', 'B', 11); $this->SetFillColor(240); 
        $this->Ln(4);
        $this->Cell(0, 7, 'SIMULACION DE CRONOGRAMA DE PAGOS', 0, 1, 'C', true);
        $this->Ln(4);
    }
}

$pdf = new PDF();
$pdf->AddPage();
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetFillColor(235, 240, 245);
$pdf->Cell(0, 6, ' DETALLES DE LA SIMULACION', 0, 1, 'L', true);
$pdf->Ln(2);

// Cabecera de datos
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(35, 6, utf8_decode('Tipo de Préstamo:'), 0, 0); 
$pdf->SetFont('Arial', 'B', 9); 
$pdf->Cell(65, 6, utf8_decode($tipoPrestamo), 0, 0);
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(40, 6, 'Tasa Efectiva Mensual:', 0, 0); 
$pdf->Cell(40, 6, $tasaInteres.' %', 0, 1);

$pdf->Cell(35, 6, 'Monto Solicitado:', 0, 0); 
$pdf->SetTextColor(0, 128, 0); $pdf->SetFont('Arial', 'B', 9); 
$pdf->Cell(65, 6, 'S/ '.number_format($montoSol, 2), 0, 0);
$pdf->SetTextColor(0); $pdf->SetFont('Arial', '', 9);
$pdf->Cell(40, 6, 'Nro. de Cuotas:', 0, 0); 
$pdf->Cell(40, 6, $numCuotas.' Meses', 0, 1);
$pdf->Ln(4);

// Cabecera de Tabla
$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(0, 6, ' TABLA DE AMORTIZACION PROYECTADA', 0, 1, 'L', true);
$pdf->Ln(1);

// ELIMINAMOS REAJUSTE Y REDISTRIBUIMOS LOS 180mm DE ANCHO
$header = ['Cuota', 'Vencimiento', 'Amortizacion', 'Interes', 'Cuota Total', 'Saldo'];
$w = [15, 30, 35, 30, 35, 35]; // Suma exacta de 180mm
$pdf->SetFont('Arial', 'B', 8); 
$pdf->SetFillColor(33, 64, 154); 
$pdf->SetTextColor(255);

for($i=0; $i<count($header); $i++) {
    $pdf->Cell($w[$i], 7, utf8_decode($header[$i]), 1, 0, 'C', true);
}
$pdf->Ln();

// Dibujar las filas de la tabla
$pdf->SetFont('Arial', '', 8); 
$pdf->SetTextColor(0);
$fill = false;

// Acumuladores para los totales inferiores (Ya no sumamos reajuste)
$totalMonto = 0;
$totalInteres = 0;
$totalAmort = 0;

for ($i = 0; $i < count($arrNum); $i++) {
    if (empty($arrNum[$i])) continue; // Prevención de líneas vacías

    $fechaReg = substr($arrFec[$i], 0, 2) . '/' . substr($arrFec[$i], 2, 2) . '/' . substr($arrFec[$i], 4, 4);
    
    $amort = (float)$arrAmo[$i];
    $interes = (float)$arrInt[$i];

    // REGLA FINANCIERA CORREGIDA: Cuota = Amortización + Interés
    $cuotaPura = $amort + $interes;

    // Sumamos a los acumuladores
    $totalAmort += $amort;
    $totalInteres += $interes;
    $totalMonto += $cuotaPura;

    $pdf->SetFillColor(245);
    $pdf->Cell($w[0], 6, $arrNum[$i], 'LR', 0, 'C', $fill);
    $pdf->Cell($w[1], 6, $fechaReg, 'LR', 0, 'C', $fill);
    $pdf->Cell($w[2], 6, number_format($amort, 2), 'LR', 0, 'R', $fill);
    $pdf->Cell($w[3], 6, number_format($interes, 2), 'LR', 0, 'R', $fill);

    // Cuota Total
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->Cell($w[4], 6, number_format($cuotaPura, 2), 'LR', 0, 'R', $fill); 
    $pdf->SetFont('Arial', '', 8);

    // Saldo deudor
    $pdf->SetTextColor(80, 80, 80); 
    $pdf->Cell($w[5], 6, number_format((float)$arrSaldo[$i], 2), 'LR', 0, 'R', $fill);
    $pdf->SetTextColor(0); 
    
    $pdf->Ln();
    $fill = !$fill;
}

// =======================================================================
// FILA DE TOTALES (Alineada perfectamente a las 5 columnas)
// =======================================================================
$pdf->SetFont('Arial', 'B', 8);
$pdf->SetFillColor(235, 240, 245); // Fondo azul claro
$pdf->Cell($w[0] + $w[1], 7, 'TOTALES:', 1, 0, 'R', true);
$pdf->Cell($w[2], 7, number_format($totalAmort, 2), 1, 0, 'R', true);
$pdf->Cell($w[3], 7, number_format($totalInteres, 2), 1, 0, 'R', true);
$pdf->Cell($w[4], 7, number_format($totalMonto, 2), 1, 0, 'R', true);
$pdf->Cell($w[5], 7, '', 1, 1, 'C', true); // Casillero de saldo vacío

$pdf->Ln(4);

// Resumen Grande Inferior
$pdf->SetFont('Arial', 'B', 10);
$pdf->Cell(130, 6, 'TOTAL PROYECTADO A PAGAR:', 0, 0, 'R');
$pdf->Cell(40, 6, 'S/ ' . number_format($totalMonto, 2), 0, 1, 'R');

oci_close($conn);
$pdf->Output('I', 'Simulacion_Cronograma.pdf');
?>