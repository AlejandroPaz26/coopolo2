<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
// reporte.php - ESTADO DE CUENTA FULL (Réplica Exacta)
define('FPDF_FONTPATH', 'fpdf186/font/');
require('fpdf186/fpdf.php');
require('db.php');

// 1. Recibir NSA
$nsa = $_GET['nsa'] ?? '';
if(empty($nsa)) die("Error: Falta NSA");

$rutaArchivoPdf = __DIR__ . '/pdfs_generados/estadocuenta_' . $nsa . '.pdf';

// ==========================================
// CONSULTA 1: DATOS BASE + GASTOS + MENSAJES
// ==========================================
// Usamos subconsulta para compatibilidad con Oracle antiguo
$sqlBase = "SELECT * FROM (
                SELECT * FROM VHD_EC_BASE 
                WHERE C_SOCIO = :nsa 
                ORDER BY C_FECAPERTURA DESC
            ) WHERE ROWNUM = 1";

$stid = oci_parse($conn, $sqlBase);
oci_bind_by_name($stid, ":nsa", $nsa);
oci_execute($stid);
$base = oci_fetch_array($stid, OCI_ASSOC + OCI_RETURN_NULLS); // RETURN_NULLS evita errores en campos vacíos

if(!$base) die("No se encontró información para el socio $nsa");

$idCuenta = $base['CUENTA'];

// Cálculos de Totales y Sobregiros
$atrasoTotal = ($base['C_DEUDAAPORTE'] ?? 0) + ($base['C_PSOCIAL'] ?? 0) + ($base['C_DEUDACTAM'] ?? 0);

// ==========================================
// CLASE PDF MAESTRA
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
        $this->Cell(0, 7, 'ESTADO DE CUENTA VIRTUAL', 0, 1, 'C', true);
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

$pdf = new PDF();
$pdf->AliasNbPages();
$pdf->AddPage();
$pdf->SetAutoPageBreak(true, 15);

// --------------------------------------------------
// 1. DATOS DEL SOCIO
// --------------------------------------------------
$pdf->SectionTitle('DATOS DEL SOCIO');

$pdf->SetFont('Arial', '', 8);
$pdf->SetTextColor(0);

// Fila 1
$pdf->Cell(25, 5, 'Socio:', 0, 0, 'L');
$socioFull = $base['C_SOCIO'] . ' - ' . ($base['C_GRADO'] ?? '') . ' - ' . $base['C_NOMBRE'];
$pdf->Cell(110, 5, utf8_decode($socioFull), 0, 0);
$pdf->Cell(20, 5, 'Fecha Gen:', 0, 0, 'R');
$pdf->Cell(35, 5, date('d/m/Y H:i'), 0, 1);

// Fila 2
$pdf->Cell(25, 5, 'Unidad:', 0, 0, 'L');
$pdf->Cell(110, 5, utf8_decode($base['C_UNIDAD'] ?? ''), 0, 0);
$pdf->Cell(20, 5, 'Estado:', 0, 0, 'R');

// Lógica de Estado (Reportado o Hábil)
if(!empty($base['INFOCORP']) && $base['ESTADO'] == 1) {
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->SetTextColor(190, 0, 0);
    $pdf->Cell(35, 5, 'REPORTADO INFOCORP', 0, 1);
} else {
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->SetTextColor(0, 128, 0);
    $pdf->Cell(35, 5, 'HABIL', 0, 1);
}

// Fila 3
$pdf->SetFont('Arial', '', 8);
$pdf->SetTextColor(0);
$pdf->Cell(25, 5, 'Fecha Apertura:', 0, 0, 'L');
$pdf->Cell(110, 5, $base['C_FECAPERTURA'] ?? '', 0, 0);
$pdf->Cell(20, 5, utf8_decode('Categoría:'), 0, 0, 'R');
$pdf->Cell(35, 5, utf8_decode($base['C_CATEGORIA'] ?? ''), 0, 1);

$pdf->Ln(3);

// --------------------------------------------------
// 2. RESUMEN FINANCIERO (2 Columnas Exactas)
// --------------------------------------------------
$pdf->SectionTitle('RESUMEN FINANCIERO');

$col1_x = 10;
$col2_x = 110;
$y_start = $pdf->GetY();

// --- COLUMNA IZQUIERDA (Aportes y Cuotas) ---
$pdf->SetXY($col1_x, $y_start);
$pdf->Cell(50, 5, 'Aportes Acumulados:', 0, 0);
$pdf->Cell(30, 5, 'S/ '.number_format($base['C_APORTE'], 2), 0, 1, 'R');

$pdf->Cell(50, 5, 'Cuota Aportes:', 0, 0);
$pdf->Cell(30, 5, 'S/ '.number_format($base['C_CTAAPORTE'], 2), 0, 1, 'R');

$pdf->Cell(50, 5, utf8_decode('Cuota Previsión:'), 0, 0);
$pdf->Cell(30, 5, 'S/ '.number_format($base['C_CTAPSOCIAL'], 2), 0, 1, 'R');

$pdf->Cell(50, 5, 'Cuota Gastos Proc.:', 0, 0);
$pdf->Cell(30, 5, 'S/ '.number_format($base['C_CTAMCUENTA'], 2), 0, 1, 'R');

// --- COLUMNA DERECHA (Deudas) ---
$pdf->SetXY($col2_x, $y_start);
$pdf->SetFont('Arial', 'B', 8);
$pdf->Cell(80, 5, 'Deudas Pendientes:', 0, 1);
$pdf->SetFont('Arial', '', 8);

$pdf->SetX($col2_x);
$pdf->Cell(40, 5, 'Deuda Aportes:', 0, 0);
if($base['C_DEUDAAPORTE'] > 0) $pdf->SetTextColor(190,0,0);
$pdf->Cell(30, 5, 'S/ '.number_format($base['C_DEUDAAPORTE'], 2), 0, 1, 'R');
$pdf->SetTextColor(0);

$pdf->SetX($col2_x);
$pdf->Cell(40, 5, utf8_decode('Deuda Previsión:'), 0, 0);
if($base['C_PSOCIAL'] > 0) $pdf->SetTextColor(190,0,0);
$pdf->Cell(30, 5, 'S/ '.number_format($base['C_PSOCIAL'], 2), 0, 1, 'R');
$pdf->SetTextColor(0);

$pdf->SetX($col2_x);
$pdf->Cell(40, 5, 'Deuda Gastos Proc.:', 0, 0);
if($base['C_DEUDACTAM'] > 0) $pdf->SetTextColor(190,0,0);
$pdf->Cell(30, 5, 'S/ '.number_format($base['C_DEUDACTAM'], 2), 0, 1, 'R');
$pdf->SetTextColor(0);

$pdf->Ln(8);

// --------------------------------------------------
// 3. DETALLE DE OPERACIONES (Tabla Completa)
// --------------------------------------------------
$pdf->SectionTitle('DETALLE DE OPERACIONES');

// Cabeceras exactas a la foto
$header = ['Fecha', 'Concepto', 'Tasa%', 'Monto', 'CP/Cta', 'Cuota', 'Saldo Total', 'CV', 'Sobregiro'];
$w = [18, 57, 12, 18, 15, 18, 20, 10, 18]; // Anchos ajustados

$pdf->SetFont('Arial', 'B', 7);
$pdf->SetFillColor(33, 64, 154);
$pdf->SetTextColor(255);

// Dibujar Cabecera
for($i=0; $i<count($header); $i++) {
    $pdf->Cell($w[$i], 6, utf8_decode($header[$i]), 1, 0, 'C', true);
}
$pdf->Ln();

// Filas
$pdf->SetFont('Arial', '', 7);
$pdf->SetTextColor(0);

$sqlDetalle = "SELECT TO_CHAR(FECHA, 'DD/MM/YYYY') AS FECHA_F, 
               CONCEPTO, TASA, MONTO, 
               CTA_PENDIENTE, CTA_TOTAL, VALOR_CTA, 
               SALDOTOTAL, CTA_VENCIDA, ATRASO 
               FROM EC_DETALLE 
               WHERE CUENTA = :cuenta 
               ORDER BY FECHA ASC";

$stidD = oci_parse($conn, $sqlDetalle);
oci_bind_by_name($stidD, ":cuenta", $idCuenta);
oci_execute($stidD);

$fill = false;
$atrasoAcumulado = 0;

while ($row = oci_fetch_assoc($stidD)) {
    // Calculo del Atraso (Sobregiro en tabla)
    $atrasoFila = ($row['ATRASO'] > 0) ? $row['ATRASO'] : 0;
    $atrasoAcumulado += $atrasoFila;
    
    $pdf->SetFillColor(245);
    
    $pdf->Cell($w[0], 5, $row['FECHA_F'], 'LR', 0, 'C', $fill);
    $pdf->Cell($w[1], 5, utf8_decode(substr($row['CONCEPTO'],0,35)), 'LR', 0, 'L', $fill);
    $pdf->Cell($w[2], 5, number_format($row['TASA'], 2), 'LR', 0, 'C', $fill);
    $pdf->Cell($w[3], 5, number_format($row['MONTO'], 2), 'LR', 0, 'R', $fill);
    
    // CP/Cta (Ej: 001/012)
    $cpCta = $row['CTA_PENDIENTE'] . '/' . $row['CTA_TOTAL'];
    $pdf->Cell($w[4], 5, $cpCta, 'LR', 0, 'C', $fill);
    
    $pdf->Cell($w[5], 5, number_format($row['VALOR_CTA'], 2), 'LR', 0, 'R', $fill);
    $pdf->Cell($w[6], 5, number_format($row['SALDOTOTAL'], 2), 'LR', 0, 'R', $fill);
    $pdf->Cell($w[7], 5, $row['CTA_VENCIDA'], 'LR', 0, 'C', $fill);
    
    // Sobregiro en Rojo
    if($atrasoFila > 0) {
        $pdf->SetTextColor(190,0,0);
        $pdf->SetFont('Arial', 'B', 7);
    }
    $txtSobregiro = ($atrasoFila > 0) ? number_format($atrasoFila, 2) : '-';
    $pdf->Cell($w[8], 5, $txtSobregiro, 'LR', 0, 'R', $fill);
    
    // Reset estilos
    $pdf->SetTextColor(0);
    $pdf->SetFont('Arial', '', 7);
    $pdf->Ln();
    
    $fill = !$fill;
}
$pdf->Cell(array_sum($w), 0, '', 'T'); // Línea final
$pdf->Ln(2);

// Totales al pie de la tabla
$pdf->SetFont('Arial', '', 8);

// Descuento Garante Total (Consulta extra)
$sqlDcto = "SELECT NVL(SUM(monto),0) AS DCTO FROM ec_dsctogarante WHERE cuenta = :cuenta";
$stDcto = oci_parse($conn, $sqlDcto);
oci_bind_by_name($stDcto, ":cuenta", $idCuenta);
oci_execute($stDcto);
$rowDcto = oci_fetch_assoc($stDcto);
$dctoGaranteTotal = $rowDcto['DCTO'];

// Pie derecho alineado
$pdf->Cell(130); // Espacio
$pdf->Cell(55, 5, 'Descuento por Garantes: S/ '.number_format($dctoGaranteTotal, 2), 0, 1, 'R');

$montoEnvio = $base['P_MONTOENVIO'] ?? 0;
$mesEnvio = isset($base['P_MESENVIO']) ? $base['P_MESENVIO'] : '';
$pdf->Cell(130);
$pdf->Cell(55, 5, utf8_decode("Envío por planilla $mesEnvio: S/ ").number_format($montoEnvio, 2), 0, 1, 'R');

// SOBREGIRO GRANDE
if($atrasoTotal > 0) {
    $pdf->Ln(2);
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->SetTextColor(255, 0, 0);
    $pdf->Cell(0, 6, 'SOBREGIRO TOTAL: S/ '.number_format($atrasoTotal, 2), 0, 1, 'R');
    $pdf->SetTextColor(0);
}

$pdf->Ln(4);

// --------------------------------------------------
// 4. GARANTÍAS ACTIVAS
// --------------------------------------------------
$sqlGarante = "SELECT SOCIO, NOMBRE, MONTO, TO_CHAR(FEC_PLLA, 'DD/MM/YYYY') AS FEC_F 
               FROM EC_DSCTOGARANTE WHERE CUENTA = :cuenta";
$stidG = oci_parse($conn, $sqlGarante);
oci_bind_by_name($stidG, ":cuenta", $idCuenta);
oci_execute($stidG);

$garantes = [];
while ($g = oci_fetch_assoc($stidG)) $garantes[] = $g;

if(count($garantes) > 0) {
    if($pdf->GetY() > 240) $pdf->AddPage();
    $pdf->SectionTitle('GARANTÍAS ACTIVAS');
    
    $headG = ['NSA', 'Garantiza a:', 'Abono Últ. Plla.', 'Fecha Descuento'];
    $wG = [25, 100, 30, 30];
    
    $pdf->SetFont('Arial', 'B', 7);
    $pdf->SetFillColor(33, 64, 154);
    $pdf->SetTextColor(255);
    for($i=0; $i<count($headG); $i++) $pdf->Cell($wG[$i], 6, utf8_decode($headG[$i]), 1, 0, 'C', true);
    $pdf->Ln();
    
    $pdf->SetFont('Arial', '', 7);
    $pdf->SetTextColor(0);
    foreach($garantes as $gar) {
        $pdf->Cell($wG[0], 5, $gar['SOCIO'], 1, 0, 'C');
        $pdf->Cell($wG[1], 5, utf8_decode(substr($gar['NOMBRE'],0,50)), 1, 0, 'L');
        $pdf->Cell($wG[2], 5, 'S/ '.number_format($gar['MONTO'], 2), 1, 0, 'R');
        $pdf->Cell($wG[3], 5, $gar['FEC_F'], 1, 0, 'C');
        $pdf->Ln();
    }
    $pdf->Ln(5);
}

// --------------------------------------------------
// 5. OBSERVACIONES Y CONTACTO (NUEVO)
// --------------------------------------------------
if($pdf->GetY() > 220) $pdf->AddPage();
$pdf->SectionTitle('OBSERVACIONES Y CONTACTO');

$pdf->SetFont('Arial', '', 8);
$pdf->MultiCell(0, 5, utf8_decode($base['P_MSJCARTA'] ?? ''), 0, 'L');

if(!empty($base['P_MSJDETALLE'])) {
    $pdf->SetTextColor(190, 0, 0);
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->MultiCell(0, 5, utf8_decode($base['P_MSJDETALLE']), 0, 'L');
    $pdf->SetTextColor(0);
}

$pdf->SetFont('Arial', '', 8);
if(!empty($base['HABILIDAD_PAVOS'])) $pdf->MultiCell(0, 5, utf8_decode($base['HABILIDAD_PAVOS']), 0, 'L');
if(!empty($base['HABILIDAD_RIFA']))  $pdf->MultiCell(0, 5, utf8_decode($base['HABILIDAD_RIFA']), 0, 'L');

$pdf->Ln(4);

// Historial Cuentas
$pdf->SetFont('Arial', 'B', 8);
$pdf->Cell(0, 5, 'Historial de Cuentas Activas:', 0, 1);
$pdf->SetFont('Arial', '', 8);

$sqlHist = "SELECT CUENTA_H, TO_CHAR(FEC_RENUNCIA, 'DD/MM/YYYY') AS RENUNCIA 
            FROM EC_CTAHISTORICO WHERE CUENTA = :cuenta";
$stHist = oci_parse($conn, $sqlHist);
oci_bind_by_name($stHist, ":cuenta", $idCuenta);
oci_execute($stHist);

while($h = oci_fetch_assoc($stHist)) {
    $pdf->Cell(5, 5, '-', 0, 0);
    $pdf->Cell(0, 5, "Cuenta: {$h['CUENTA_H']} - Renuncia: {$h['RENUNCIA']}", 0, 1);
}

$pdf->Ln(4);
$pdf->SetFont('Arial', 'B', 8);
$pdf->Cell(0, 5, utf8_decode('Teléfonos de Contacto:'), 0, 1);
$pdf->SetFont('Arial', '', 8);
$pdf->Cell(0, 5, utf8_decode('Cel. Créditos: 976114928 / 959432507 / 959035042'), 0, 1);
$pdf->Cell(0, 5, utf8_decode('Cel. Previsión Social: 966543747'), 0, 1);

// Final
oci_close($conn);
// Guardamos la copia física y mostramos en pantalla
$pdf->Output('F', $rutaArchivoPdf);
$pdf->Output('I', 'EstadoCuenta_' . $nsa . '.pdf');
?>