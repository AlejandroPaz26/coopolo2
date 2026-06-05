<?php
// estado_cuenta_mes_pdf.php - DETALLE COMPARATIVO MENSUAL
ini_set('display_errors', 0);
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

define('FPDF_FONTPATH', 'fpdf186/font/');
require('fpdf186/fpdf.php');
require('db.php');

// 1. Recibir Parámetros
$nsa = $_GET['nsa'] ?? '';
$periodo = $_GET['periodo'] ?? ''; // Formato: MM/YYYY

if (empty($nsa) || empty($periodo)) {
    die("Error: Faltan parámetros de búsqueda.");
}

// ==========================================
// CONSULTAS A BASE DE DATOS
// ==========================================

// A. Datos del Socio (Leemos de WEBLOGIN para armar la cabecera)
$sqlSocio = "SELECT NOMBRESCOMPLETOS, AREA FROM WEBLOGIN WHERE C_SOCIO = :nsa";
$stmtSocio = oci_parse($conn, $sqlSocio);
oci_bind_by_name($stmtSocio, ":nsa", $nsa);
@oci_execute($stmtSocio);
$datosSocio = oci_fetch_assoc($stmtSocio);
$nombreSocio = $datosSocio ? $datosSocio['NOMBRESCOMPLETOS'] : 'SOCIO DESCONOCIDO';
$areaSocio = $datosSocio ? $datosSocio['AREA'] : '';
oci_free_statement($stmtSocio);

// B. Súper Consulta Comparativa Mensual (MODERNIZADA CON VISTA)
$sqlMes = "SELECT * FROM VW_CHATBOT_KARDEX_MENSUAL 
           WHERE NSA = :nsa AND PERIODO = :periodo 
           ORDER BY FECHA_PAGO ASC";

$stmtMes = oci_parse($conn, $sqlMes);
oci_bind_by_name($stmtMes, ":nsa", $nsa);
oci_bind_by_name($stmtMes, ":periodo", $periodo);
@oci_execute($stmtMes);
$datosPlanilla = oci_fetch_assoc($stmtMes);
oci_free_statement($stmtMes);
oci_close($conn);

// ==========================================
// CLASE PDF MAESTRA (Idéntica a reporte.php)
// ==========================================
class PDF extends FPDF {
    public $periodoDoc = '';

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
        $this->Cell(0, 7, 'DETALLE COMPARATIVO MENSUAL - ' . $this->periodoDoc, 0, 1, 'C', true);
        $this->Ln(4);
    }

    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Arial', 'I', 7);
        $this->SetTextColor(128);
        $this->Cell(0, 10, utf8_decode('Página ').$this->PageNo().'/{nb} - Impreso el '.date('d/m/Y H:i:s'), 0, 0, 'C');
    }
    
    function SectionTitle($label) {
        $this->SetFont('Arial', 'B', 9);
        $this->SetFillColor(235, 240, 245); // Azulito muy claro
        $this->SetTextColor(33, 64, 154);
        $this->Cell(0, 6, utf8_decode($label), 0, 1, 'L', true);
        $this->Ln(1);
    }
}

// ==========================================
// CONSTRUCCIÓN DEL DOCUMENTO
// ==========================================
$pdf = new PDF();
$pdf->periodoDoc = $periodo;
$pdf->AliasNbPages();
$pdf->AddPage();
$pdf->SetAutoPageBreak(true, 15);

// --------------------------------------------------
// 1. DATOS DEL SOCIO
// --------------------------------------------------
$pdf->SectionTitle('DATOS DEL SOCIO');

$pdf->SetFont('Arial', '', 8);
$pdf->SetTextColor(0);

$pdf->Cell(25, 5, 'Socio NSA:', 0, 0, 'L');
$pdf->Cell(110, 5, $nsa, 0, 0);
$pdf->Cell(20, 5, 'Periodo:', 0, 0, 'R');
$pdf->Cell(35, 5, $periodo, 0, 1);

$pdf->Cell(25, 5, 'Nombres:', 0, 0, 'L');
$pdf->Cell(110, 5, utf8_decode($nombreSocio), 0, 0);
$pdf->Cell(20, 5, 'Emision:', 0, 0, 'R');
$pdf->Cell(35, 5, date('d/m/Y H:i'), 0, 1);

$pdf->Ln(4);

// --------------------------------------------------
// 2. DETALLE DE DESCUENTOS
// --------------------------------------------------
$pdf->SectionTitle('DESGLOSE DE OPERACIONES POR PLANILLA');

if (!$datosPlanilla) {
    $pdf->SetFont('Arial', 'I', 9);
    $pdf->SetTextColor(100);
    $pdf->Cell(0, 10, 'No existen registros de descuentos por planilla para el periodo seleccionado.', 1, 1, 'C');
} else {
    // Cabecera de la Tabla
    $w = [90, 50, 50]; // Anchos: Concepto, Enviado, Descontado
    
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->SetFillColor(33, 64, 154); // Azul oscuro
    $pdf->SetTextColor(255);
    
    $pdf->Cell($w[0], 7, 'Concepto de Pago', 1, 0, 'C', true);
    $pdf->Cell($w[1], 7, 'Monto Enviado a Cobro (S/)', 1, 0, 'C', true);
    $pdf->Cell($w[2], 7, 'Monto Real Descontado (S/)', 1, 1, 'C', true);

    // Filas de la tabla
    $pdf->SetFont('Arial', '', 8);
    $pdf->SetTextColor(0);
    $fill = false; // Alternador de color de fondo

    function ImprimirFila($pdf, $w, $concepto, $env, $pag, &$fill) {
        if ($env > 0 || $pag > 0) {
            $pdf->SetFillColor(245); // Gris muy claro para filas pares
            $pdf->Cell($w[0], 6, utf8_decode('  ' . $concepto), 'LR', 0, 'L', $fill);
            $pdf->Cell($w[1], 6, number_format((float)$env, 2), 'LR', 0, 'R', $fill);
            
            // Si el pagado es menor, lo ponemos en rojo
            if($pag < $env) $pdf->SetTextColor(190, 0, 0);
            $pdf->Cell($w[2], 6, number_format((float)$pag, 2), 'LR', 1, 'R', $fill);
            $pdf->SetTextColor(0); // Restauramos color
            
            $fill = !$fill; // Invertimos alternador
        }
    }

    ImprimirFila($pdf, $w, 'Aportes Ordinarios', $datosPlanilla['APORTES_ENV'], $datosPlanilla['APORTES_PAG'], $fill);
    ImprimirFila($pdf, $w, 'Previsión Social', $datosPlanilla['PREVISION_ENV'], $datosPlanilla['PREVISION_PAG'], $fill);
    ImprimirFila($pdf, $w, 'Gastos de Procesamiento', $datosPlanilla['GASTOS_ENV'], $datosPlanilla['GASTOS_PAG'], $fill);
    ImprimirFila($pdf, $w, 'Préstamo (Amortización de Capital)', $datosPlanilla['PRESTAMO_ENV'], $datosPlanilla['PRESTAMO_PAG'], $fill);
    ImprimirFila($pdf, $w, 'Interés de Préstamo', $datosPlanilla['INTERES_ENV'], $datosPlanilla['INTERES_PAG'], $fill);
    ImprimirFila($pdf, $w, 'Reajuste / Interés Moratorio', $datosPlanilla['REAJUSTE_ENV'], $datosPlanilla['REAJUSTE_PAG'], $fill);
    ImprimirFila($pdf, $w, 'Interés por Sobregiro', $datosPlanilla['SOBREGIRO_ENV'], $datosPlanilla['SOBREGIRO_PAG'], $fill);
    ImprimirFila($pdf, $w, 'Campañas / Educación / Consumo', $datosPlanilla['CAMPANAS_ENV'], $datosPlanilla['CAMPANAS_PAG'], $fill);
    ImprimirFila($pdf, $w, 'Descuento por Aval / Garante', $datosPlanilla['GARANTES_ENV'], $datosPlanilla['GARANTES_PAG'], $fill);

    $pdf->Cell(array_sum($w), 0, '', 'T', 1); // Cierra la tabla abajo

    // Totales
    $pdf->Ln(2);
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell($w[0], 7, 'TOTAL GENERAL DEL MES:', 0, 0, 'R');
    $pdf->Cell($w[1], 7, 'S/ ' . number_format((float)$datosPlanilla['TOTAL_ENV'], 2), 0, 0, 'R');
    
    if ($datosPlanilla['TOTAL_ENV'] > $datosPlanilla['TOTAL_PAG']) {
        $pdf->SetTextColor(190, 0, 0); // Total real en rojo si hay deuda
    }
    $pdf->Cell($w[2], 7, 'S/ ' . number_format((float)$datosPlanilla['TOTAL_PAG'], 2), 0, 1, 'R');
    $pdf->SetTextColor(0);

    // --------------------------------------------------
    // 3. ALERTA DE LIQUIDEZ (Solo si aplica)
    // --------------------------------------------------
    if ($datosPlanilla['TOTAL_ENV'] > $datosPlanilla['TOTAL_PAG']) {
        $pdf->Ln(5);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetTextColor(190, 0, 0);
        $pdf->Cell(0, 5, utf8_decode('OBSERVACIÓN IMPORTANTE SOBRE SUS DESCUENTOS:'), 0, 1, 'L');
        $pdf->SetFont('Arial', '', 8);
        $pdf->MultiCell(0, 5, utf8_decode('Se ha detectado una diferencia entre el Monto Enviado a Cobro y el Monto Real Descontado. Esto sucede cuando la disponibilidad líquida (Capacidad de Endeudamiento) en su boleta de pago institucional no fue suficiente para cubrir la totalidad de la cuota enviada por la Cooperativa. La diferencia no cubierta pasará a figurar como deuda pendiente para el próximo periodo.'), 0, 'J');
        $pdf->SetTextColor(0);
    }
}

// 4. Salida del Archivo
$nombreArchivo = 'Detalle_Mes_' . str_replace('/', '_', $periodo) . '_' . $nsa . '.pdf';
$pdf->Output('I', $nombreArchivo);
?>