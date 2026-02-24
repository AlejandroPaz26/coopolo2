<?php
// cronograma_pdf.php - CRONOGRAMA DE PAGOS SIMULADO
define('FPDF_FONTPATH', 'fpdf186/font/');
require('fpdf186/fpdf.php');
require('db.php');
// 1. Recibir Parámetros de Simulación (Vienen de Gemini o de un formulario)
$tipoPrestamo = $_GET['tipo'] ?? 'ORDINARIO';
$montoSolicitado = $_GET['monto'] ?? 2000;
$numeroCuotas = $_GET['cuotas'] ?? 12;

if(empty($montoSolicitado) || empty($numeroCuotas)) {
    die("Error: Faltan datos para el cronograma (Monto o Cuotas).");
}

// ==========================================
// EJECUTAR CÁLCULO EN ORACLE (Paquete IM$_CRONOGRAMA)
// ==========================================
// Parámetros por defecto para la simulación
$tipoTarifa = 2; $tarifa = 1.5; $formaDegravamen = 2; $degravamen = 0;
$diasPago = 30; $periodoGracia = 0; $tipoInteres = 1; $condicion = 1; 
$tipoCuota = 2; $nCuota = 1;

$sql = "BEGIN IM\$_CRONOGRAMA.TRAMA(P_TipoInteres => :tipo_interes, P_Condicion => :condicion, P_Fecha => SYSDATE, P_Monto => :monto, P_NumeroCuotas => :cuotas, P_TipoTarifa => :tipo_tarifa, P_Tarifa => :tarifa, P_FormaDegravamen => :forma_degra, P_Degravamen => :degra, P_DiasPago => :dias_pago, P_PeriodoGracia => :gracia, P_TipoCuota => :tipo_cuota, pNCuota => :n_cuota, P_Primero => ADD_MONTHS(SYSDATE, 1), pNumeroCuota => :out_num, pFechaCancelacion => :out_fecha, pInteres => :out_int, pReajuste => :out_reaj, pAmortizacion => :out_amor, pMontoCuota => :out_monto_cuota, pSaldo => :out_saldo); END;";

$stmt = oci_parse($conn, $sql);

oci_bind_by_name($stmt, ":tipo_interes", $tipoInteres);
oci_bind_by_name($stmt, ":condicion", $condicion);
oci_bind_by_name($stmt, ":monto", $montoSolicitado);
oci_bind_by_name($stmt, ":cuotas", $numeroCuotas);
oci_bind_by_name($stmt, ":tipo_tarifa", $tipoTarifa);
oci_bind_by_name($stmt, ":tarifa", $tarifa);
oci_bind_by_name($stmt, ":forma_degra", $formaDegravamen);
oci_bind_by_name($stmt, ":degra", $degravamen);
oci_bind_by_name($stmt, ":dias_pago", $diasPago);
oci_bind_by_name($stmt, ":gracia", $periodoGracia);
oci_bind_by_name($stmt, ":tipo_cuota", $tipoCuota);
oci_bind_by_name($stmt, ":n_cuota", $nCuota);

// Variables de salida (tamaño 4000)
oci_bind_by_name($stmt, ":out_num", $out_num, 4000);
oci_bind_by_name($stmt, ":out_fecha", $out_fecha, 4000);
oci_bind_by_name($stmt, ":out_int", $out_int, 4000);
oci_bind_by_name($stmt, ":out_reaj", $out_reaj, 4000);
oci_bind_by_name($stmt, ":out_amor", $out_amor, 4000);
oci_bind_by_name($stmt, ":out_monto_cuota", $out_monto_cuota, 4000);
oci_bind_by_name($stmt, ":out_saldo", $out_saldo, 4000);

oci_execute($stmt);

// Convertir textos de Oracle a Arrays
$arrNum = explode('@', rtrim($out_num, '@'));
$arrFec = explode('@', rtrim($out_fecha, '@'));
$arrInt = explode('@', rtrim($out_int, '@'));
$arrAmo = explode('@', rtrim($out_amor, '@'));
$arrMonto = explode('@', rtrim($out_monto_cuota, '@'));
$arrSaldo = explode('@', rtrim($out_saldo, '@'));

// ==========================================
// CLASE PDF MAESTRA (Idéntica a tu modelo)
// ==========================================
class PDF extends FPDF {
    function Header() {
        if(file_exists('logo.png')) $this->Image('logo.png', 10, 8, 22);
        
        $this->SetFont('Arial', 'B', 14);
        $this->SetTextColor(33, 64, 154); // Azul Corporativo
        $this->Cell(0, 5, utf8_decode('COOPERATIVA DE SERVICIOS MÚLTIPLES'), 0, 1, 'C');
        $this->Cell(0, 8, utf8_decode('"MANUEL POLO JIMÉNEZ" LTDA N° 70'), 0, 1, 'C');
        
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(100);
        $this->Cell(0, 4, utf8_decode('Jr. Nazca 340 - Jesús María - www.coopolo.org.pe'), 0, 1, 'C');
        
        $this->Ln(8);
        
        $this->SetFont('Arial', 'B', 11);
        $this->SetFillColor(240); 
        $this->SetTextColor(33, 64, 154);
        $this->Cell(0, 7, 'CRONOGRAMA DE PAGOS SIMULADO', 0, 1, 'C', true);
        $this->Ln(4);
    }

    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Arial', 'I', 7);
        $this->SetTextColor(128);
        $this->Cell(0, 10, utf8_decode('Documento referencial generado por el Asistente Virtual. Página ').$this->PageNo().'/{nb}', 0, 0, 'C');
    }
    
    function SectionTitle($label) {
        $this->SetFont('Arial', 'B', 9);
        $this->SetFillColor(235, 240, 245); // Azulito claro
        $this->SetTextColor(33, 64, 154);
        $this->Cell(0, 6, utf8_decode($label), 0, 1, 'L', true);
        $this->Ln(1);
    }
}

$pdf = new PDF();
$pdf->AliasNbPages();
$pdf->AddPage();
$pdf->SetAutoPageBreak(true, 15);

// --------------------------------------------------
// 1. DATOS DE LA SIMULACIÓN
// --------------------------------------------------
$pdf->SectionTitle('DETALLES DEL PRÉSTAMO SOLICITADO');

$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(0);

// Fila 1
$pdf->Cell(30, 6, utf8_decode('Tipo de Préstamo:'), 0, 0, 'L');
$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(65, 6, strtoupper(utf8_decode($tipoPrestamo)), 0, 0, 'L');
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(30, 6, 'Tasa Efectiva Mensual:', 0, 0, 'L');
$pdf->Cell(40, 6, $tarifa . ' %', 0, 1, 'L');

// Fila 2
$pdf->Cell(30, 6, 'Monto Solicitado:', 0, 0, 'L');
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetTextColor(0, 128, 0); // Verde
$pdf->Cell(65, 6, 'S/ ' . number_format($montoSolicitado, 2), 0, 0, 'L');
$pdf->SetTextColor(0);
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(30, 6, 'Nro. de Cuotas:', 0, 0, 'L');
$pdf->Cell(40, 6, $numeroCuotas . ' Meses', 0, 1, 'L');

$pdf->Ln(4);

// --------------------------------------------------
// 2. DETALLE DE CUOTAS (Tabla Financiera)
// --------------------------------------------------
$pdf->SectionTitle('TABLA DE AMORTIZACIÓN');

// Cabeceras de la tabla
$header = ['Nro. Cuota', 'Fecha Venc.', 'Amortización', 'Interés', 'Cuota Total', 'Saldo Restante'];
$w = [20, 30, 35, 30, 35, 40]; // Total = 190 (Ancho A4)

$pdf->SetFont('Arial', 'B', 8);
$pdf->SetFillColor(33, 64, 154);
$pdf->SetTextColor(255);

// Dibujar Cabecera
for($i=0; $i<count($header); $i++) {
    $pdf->Cell($w[$i], 7, utf8_decode($header[$i]), 1, 0, 'C', true);
}
$pdf->Ln();

// Filas del Cronograma
$pdf->SetFont('Arial', '', 8);
$pdf->SetTextColor(0);

$fill = false;
$totalInteres = 0;
$totalPagado = 0;

for ($i = 0; $i < count($arrNum); $i++) {
    // Formatear Fecha (de DDMMAAAA a DD/MM/AAAA)
    $fechaLimpia = substr($arrFec[$i], 0, 2) . '/' . substr($arrFec[$i], 2, 2) . '/' . substr($arrFec[$i], 4, 4);
    
    // Sumar totales
    $totalInteres += (float)$arrInt[$i];
    $totalPagado += (float)$arrMonto[$i];

    $pdf->SetFillColor(245);
    
    $pdf->Cell($w[0], 6, $arrNum[$i], 'LR', 0, 'C', $fill);
    $pdf->Cell($w[1], 6, $fechaLimpia, 'LR', 0, 'C', $fill);
    $pdf->Cell($w[2], 6, number_format((float)$arrAmo[$i], 2), 'LR', 0, 'R', $fill);
    $pdf->Cell($w[3], 6, number_format((float)$arrInt[$i], 2), 'LR', 0, 'R', $fill);
    
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->Cell($w[4], 6, number_format((float)$arrMonto[$i], 2), 'LR', 0, 'R', $fill);
    $pdf->SetFont('Arial', '', 8);
    
    $pdf->Cell($w[5], 6, number_format((float)$arrSaldo[$i], 2), 'LR', 0, 'R', $fill);
    $pdf->Ln();
    
    $fill = !$fill;
}
$pdf->Cell(array_sum($w), 0, '', 'T'); // Línea de cierre inferior
$pdf->Ln(2);

// --------------------------------------------------
// 3. TOTALES AL PIE
// --------------------------------------------------
$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(115, 6, 'TOTALES ESTIMADOS:', 0, 0, 'R');
$pdf->Cell(35, 6, 'S/ ' . number_format($totalPagado, 2), 0, 1, 'R');
$pdf->Ln(5);

// --------------------------------------------------
// 4. NOTAS LEGALES
// --------------------------------------------------
$pdf->SectionTitle('OBSERVACIONES IMPORTANTES');
$pdf->SetFont('Arial', '', 8);
$pdf->MultiCell(0, 5, utf8_decode("1. El presente cronograma es estrictamente REFERENCIAL y ha sido generado a través de una simulación.\n2. La Tasa de Interés y los montos exactos están sujetos a evaluación crediticia y a la fecha real de desembolso.\n3. El otorgamiento del préstamo dependerá de la capacidad de pago y las políticas vigentes de la Cooperativa Polo Jiménez."), 0, 'L');

// Salida del PDF
oci_close($conn);

// 'I' para mostrar en el navegador. Cambiar a 'F' para guardar en carpeta y enviarle el link al bot.
$pdf->Output('I', 'Simulacion_Prestamo.pdf');
?>