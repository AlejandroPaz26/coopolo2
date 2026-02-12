<?php
// reporte.php - Estado de Cuenta Completo (Oracle)
define('FPDF_FONTPATH', 'fpdf186/font/');
require('fpdf186/fpdf.php');
require('db.php');

// 1. Recibir NSA
$nsa = $_GET['nsa'] ?? '';
if(empty($nsa)) die("Error: Falta NSA");

// ==========================================
// CONSULTA 1: DATOS PRINCIPALES (VHD_EC_BASE)
// ==========================================
// Buscamos la cuenta más reciente del socio
$sqlBase = "SELECT * FROM (
                SELECT * FROM VHD_EC_BASE 
                WHERE C_SOCIO = :nsa 
                ORDER BY C_FECAPERTURA DESC
            ) WHERE ROWNUM = 1";

 $stid = oci_parse($conn, $sqlBase);
oci_bind_by_name($stid, ":nsa", $nsa);

// Ejecutamos y verificamos errores
if (!oci_execute($stid)) {
    $e = oci_error($stid);
    die("Error de Base de Datos: " . $e['message']);
}

$base = oci_fetch_array($stid, OCI_ASSOC);

if(!$base) die("No se encontró información para el socio $nsa");

// Extraemos el ID "CUENTA" que es la llave para las otras tablas
$idCuenta = $base['CUENTA'];

// Calculamos Sobregiro Total (Deuda Aporte + Prev. Social + Gastos Admin)
$sobregiro = $base['C_DEUDAAPORTE'] + $base['C_PSOCIAL'] + $base['C_DEUDACTAM'];


// ==========================================
// CLASE PDF PERSONALIZADA
// ==========================================
class PDF extends FPDF {
    function Header() {
        // Logo
        if(file_exists('logo.png')) $this->Image('logo.png', 10, 8, 25);
        
        // Títulos
        $this->SetFont('Arial', 'B', 14);
        $this->SetTextColor(33, 64, 154); // Azul FAP
        $this->Cell(0, 5, 'COOPERATIVA DE SERVICIOS MULTIPLES', 0, 1, 'C');
        $this->Cell(0, 10, utf8_decode('"MANUEL POLO JIMÉNEZ" LTDA N° 70'), 0, 1, 'C');
        
        $this->SetFont('Arial', '', 9);
        $this->SetTextColor(100);
        $this->Cell(0, 0, utf8_decode('Jr. Nazca 340 - Jesús María - www.coopolo.org.pe'), 0, 1, 'C');
        
        $this->Ln(12);
        
        // Título del Documento
        $this->SetFont('Arial', 'B', 12);
        $this->SetFillColor(240);
        $this->SetTextColor(0);
        $this->Cell(0, 8, 'ESTADO DE CUENTA VIRTUAL', 0, 1, 'C', true);
        $this->Ln(4);
    }

    function Footer() {
        $this->SetY(-15);
        $this->SetFont('Arial', 'I', 8);
        $this->Cell(0, 10, utf8_decode('Página ').$this->PageNo().'/{nb} - Generado el '.date('d/m/Y H:i'), 0, 0, 'C');
    }
    
    // Función auxiliar para tablas bonitas
    function TableHeader($titles, $widths) {
        $this->SetFont('Arial', 'B', 8);
        $this->SetFillColor(33, 64, 154);
        $this->SetTextColor(255);
        foreach($titles as $i => $title) {
            $this->Cell($widths[$i], 6, utf8_decode($title), 1, 0, 'C', true);
        }
        $this->Ln();
    }
}

// Iniciar PDF
$pdf = new PDF();
$pdf->AliasNbPages();
$pdf->AddPage();

// ------------------------------------------
// SECCIÓN 1: DATOS DEL SOCIO
// ------------------------------------------
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetFillColor(230); // Gris muy claro
$pdf->Cell(0, 6, 'DATOS DEL SOCIO', 0, 1, 'L', true);

$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(0);

// Fila 1
$pdf->Cell(30, 6, 'Socio:', 0, 0, 'L');
$pdf->Cell(90, 6, utf8_decode($base['C_SOCIO'] . ' - ' . $base['C_GRADO'] . ' - ' . $base['C_NOMBRE']), 0, 0);
$pdf->Cell(25, 6, 'Fecha:', 0, 0, 'R');
$pdf->Cell(45, 6, date('d/m/Y H:i'), 0, 1);

// Fila 2
$pdf->Cell(30, 6, 'Unidad:', 0, 0, 'L');
$pdf->Cell(90, 6, utf8_decode($base['C_UNIDAD']), 0, 0);
$pdf->Cell(25, 6, 'Estado:', 0, 0, 'R');
// Si está reportado en infocorp, ponerlo en rojo
if(!empty($base['INFOCORP']) && $base['ESTADO'] == 1) {
    $pdf->SetTextColor(190, 0, 0);
    $pdf->Cell(45, 6, 'REPORTADO INFOCORP', 0, 1);
} else {
    $pdf->SetTextColor(0, 128, 0);
    $pdf->Cell(45, 6, 'HABIL', 0, 1);
}
$pdf->SetTextColor(0); // Reset color

$pdf->Ln(4);

// ------------------------------------------
// SECCIÓN 2: RESUMEN FINANCIERO (2 Columnas)
// ------------------------------------------
$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(0, 6, 'RESUMEN FINANCIERO', 0, 1, 'L', true);
$pdf->Ln(2);

$yStart = $pdf->GetY();
$colWidth = 90;

// -- Columna Izquierda (Activos) --
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(50, 6, 'Aportes Acumulados:', 0, 0);
$pdf->Cell(30, 6, 'S/ '.number_format($base['C_APORTE'], 2), 0, 1, 'R');

$pdf->Cell(50, 6, 'Cuota Aportes:', 0, 0);
$pdf->Cell(30, 6, 'S/ '.number_format($base['C_CTAAPORTE'], 2), 0, 1, 'R');

$pdf->Cell(50, 6, utf8_decode('Cuota Previsión:'), 0, 0);
$pdf->Cell(30, 6, 'S/ '.number_format($base['C_CTAPSOCIAL'], 2), 0, 1, 'R');

// -- Columna Derecha (Deudas) --
$pdf->SetXY(110, $yStart); // Mover cursor a la derecha
$pdf->Cell(40, 6, 'Deuda Aportes:', 0, 0);
if($base['C_DEUDAAPORTE'] > 0) $pdf->SetTextColor(190,0,0);
$pdf->Cell(30, 6, 'S/ '.number_format($base['C_DEUDAAPORTE'], 2), 0, 1, 'R');
$pdf->SetTextColor(0);

$pdf->SetXY(110, $yStart + 6);
$pdf->Cell(40, 6, utf8_decode('Deuda Previsión:'), 0, 0);
if($base['C_PSOCIAL'] > 0) $pdf->SetTextColor(190,0,0);
$pdf->Cell(30, 6, 'S/ '.number_format($base['C_PSOCIAL'], 2), 0, 1, 'R');
$pdf->SetTextColor(0);

$pdf->SetXY(110, $yStart + 12);
$pdf->Cell(40, 6, 'Deuda Gastos:', 0, 0);
if($base['C_DEUDACTAM'] > 0) $pdf->SetTextColor(190,0,0);
$pdf->Cell(30, 6, 'S/ '.number_format($base['C_DEUDACTAM'], 2), 0, 1, 'R');
$pdf->SetTextColor(0);

// Total Sobregiro
if($sobregiro > 0) {
    $pdf->SetXY(110, $yStart + 20);
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->SetTextColor(255, 0, 0);
    $pdf->Cell(70, 8, 'TOTAL DEUDA VENCIDA: S/ '.number_format($sobregiro, 2), 1, 1, 'C');
}

$pdf->Ln(8); // Bajar cursor para la siguiente sección

// ------------------------------------------
// SECCIÓN 3: DETALLE DE OPERACIONES (EC_DETALLE)
// ------------------------------------------
if($pdf->GetY() > 230) $pdf->AddPage(); // Salto de página si falta espacio

$pdf->SetTextColor(0);
$pdf->SetFont('Arial', 'B', 9);
$pdf->Cell(0, 6, 'DETALLE DE MOVIMIENTOS', 0, 1, 'L', true);

// Cabecera Tabla
$header = array('Fecha', 'Concepto', 'Tasa %', 'Monto', 'Saldo Total', 'Sobregiro');
$w = array(25, 75, 15, 25, 25, 25);
$pdf->TableHeader($header, $w);

// Datos Tabla
$pdf->SetFont('Arial', '', 8);

$sqlDetalle = "SELECT TO_CHAR(FECHA, 'DD/MM/YYYY') AS FECHA_F, CONCEPTO, TASA, MONTO, SALDOTOTAL, ATRASO 
               FROM EC_DETALLE 
               WHERE CUENTA = :cuenta 
               ORDER BY FECHA ASC";
$stidD = oci_parse($conn, $sqlDetalle);
oci_bind_by_name($stidD, ":cuenta", $idCuenta);
oci_execute($stidD);

$fill = false; // Alternar color filas
while ($row = oci_fetch_assoc($stidD)) {
    $pdf->SetFillColor(245); // Color alterno gris muy suave
    
    $pdf->Cell($w[0], 6, $row['FECHA_F'], 'LR', 0, 'C', $fill);
    $pdf->Cell($w[1], 6, utf8_decode(substr($row['CONCEPTO'], 0, 45)), 'LR', 0, 'L', $fill);
    $pdf->Cell($w[2], 6, number_format($row['TASA'], 2), 'LR', 0, 'C', $fill);
    $pdf->Cell($w[3], 6, number_format($row['MONTO'], 2), 'LR', 0, 'R', $fill);
    $pdf->Cell($w[4], 6, number_format($row['SALDOTOTAL'], 2), 'LR', 0, 'R', $fill);
    
    // Sobregiro en rojo si existe
    if($row['ATRASO'] > 0) $pdf->SetTextColor(190,0,0);
    $valorAtraso = ($row['ATRASO'] > 0) ? number_format($row['ATRASO'], 2) : '-';
    $pdf->Cell($w[5], 6, $valorAtraso, 'LR', 0, 'R', $fill);
    $pdf->SetTextColor(0);
    
    $pdf->Ln();
    $fill = !$fill;
}
$pdf->Cell(array_sum($w), 0, '', 'T'); // Línea final tabla
$pdf->Ln(8);

// ------------------------------------------
// SECCIÓN 4: GARANTÍAS (Si es aval)
// ------------------------------------------
$sqlGarante = "SELECT SOCIO, NOMBRE, MONTO FROM EC_DSCTOGARANTE WHERE CUENTA = :cuenta";
$stidG = oci_parse($conn, $sqlGarante);
oci_bind_by_name($stidG, ":cuenta", $idCuenta);
oci_execute($stidG);

// Verificamos si hay filas antes de dibujar la tabla
$garantes = [];
while ($g = oci_fetch_assoc($stidG)) {
    $garantes[] = $g;
}

if (count($garantes) > 0) {
    if($pdf->GetY() > 240) $pdf->AddPage();
    
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(0, 6, utf8_decode('GARANTÍAS ACTIVAS (Eres aval de:)'), 0, 1, 'L', true);
    
    $headerG = array('NSA', 'Nombre del Socio Avalado', 'Monto Garantizado');
    $wG = array(30, 120, 40);
    $pdf->TableHeader($headerG, $wG);
    
    $pdf->SetFont('Arial', '', 8);
    foreach($garantes as $gar) {
        $pdf->Cell($wG[0], 6, $gar['SOCIO'], 1, 0, 'C');
        $pdf->Cell($wG[1], 6, utf8_decode($gar['NOMBRE']), 1, 0, 'L');
        $pdf->Cell($wG[2], 6, 'S/ '.number_format($gar['MONTO'], 2), 1, 0, 'R');
        $pdf->Ln();
    }
}

// Salida PDF
oci_close($conn);
$pdf->Output('I', 'EstadoCuenta_FAP.pdf');
?>