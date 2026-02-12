<?php

// reporte.php

define('FPDF_FONTPATH', 'fpdf186/font/');

require_once __DIR__ . '/fpdf186/fpdf.php';
require_once __DIR__ . '/db.php';


// 1. Recibir el ID del socio
$nsa = $_GET['nsa'] ?? '';

if(empty($nsa)) {
    die("Error: No se especificó un número de socio.");
}

// 2. Consultar la tabla EC_BASE (Datos financieros)
$sql = "SELECT C_NOMBRE, C_APORTE, C_DEUDAAPORTE, C_FONDO, C_DEUDAFONDO, C_PSOCIAL 
        FROM EC_BASE 
        WHERE C_SOCIO = :nsa";

$stid = oci_parse($conn, $sql);
oci_bind_by_name($stid, ":nsa", $nsa);
oci_execute($stid);

$datos = oci_fetch_array($stid, OCI_ASSOC);

if(!$datos) {
    die("Error: No se encontraron registros financieros para el socio $nsa.");
}

// 3. Crear el PDF con FPDF
class PDF extends FPDF {
    // Cabecera de página
    function Header() {
        $this->SetFont('Arial','B',15);
        $this->Cell(80);
        $this->Cell(30,10,'COOPERATIVA FAP',0,0,'C');
        $this->Ln(20);
        $this->SetFont('Arial','B',12);
        $this->Cell(0,10,'ESTADO DE CUENTA DETALLADO',0,1,'C');
        $this->Ln(10);
    }

    // Pie de página
    function Footer() {
        $this->SetY(-15);
        $this->SetFont('Arial','I',8);
        $this->Cell(0,10,'Pagina '.$this->PageNo().'/{nb}',0,0,'C');
    }
}

$pdf = new PDF();
$pdf->AliasNbPages();
$pdf->AddPage();
$pdf->SetFont('Arial','',12);

// --- DATOS DEL SOCIO ---
$pdf->SetFont('Arial','B',12);
$pdf->Cell(40,10,'Socio:',0,0);
$pdf->SetFont('Arial','',12);
$pdf->Cell(0,10, $datos['C_NOMBRE'], 0, 1);

$pdf->SetFont('Arial','B',12);
$pdf->Cell(40,10,'Codigo NSA:',0,0);
$pdf->SetFont('Arial','',12);
$pdf->Cell(0,10, $nsa, 0, 1);

$pdf->Ln(10); // Salto de línea

// --- TABLA DE SALDOS ---
// Encabezados
$pdf->SetFillColor(200,220,255);
$pdf->SetFont('Arial','B',11);
$pdf->Cell(80, 10, 'CONCEPTO', 1, 0, 'C', true);
$pdf->Cell(50, 10, 'MONTO (S/.)', 1, 1, 'C', true);

// Filas
$pdf->SetFont('Arial','',11);

// Función auxiliar para filas
function fila($pdf, $concepto, $monto) {
    $pdf->Cell(80, 10, utf8_decode($concepto), 1, 0);
    $pdf->Cell(50, 10, 'S/ ' . number_format($monto, 2), 1, 1, 'R');
}

fila($pdf, 'Aportes Acumulados', $datos['C_APORTE']);
fila($pdf, 'Deuda en Aportes', $datos['C_DEUDAAPORTE']);
fila($pdf, 'Fondo de Retiro', $datos['C_FONDO']);
fila($pdf, 'Deuda en Fondo', $datos['C_DEUDAFONDO']);
fila($pdf, 'Previsión Social', $datos['C_PSOCIAL']);

// Calculamos un total simple (Opcional)
$totalNeto = $datos['C_APORTE'] + $datos['C_FONDO'] - $datos['C_DEUDAAPORTE'] - $datos['C_DEUDAFONDO'];
$pdf->SetFont('Arial','B',12);
$pdf->Ln(5);
$pdf->Cell(80, 10, 'SALDO NETO ESTIMADO:', 0, 0, 'R');
$pdf->Cell(50, 10, 'S/ ' . number_format($totalNeto, 2), 0, 1, 'R');

// 4. Salida del PDF (D = Download, I = Inline browser)
$pdf->Output('I', 'EstadoCuenta_'.$nsa.'.pdf');

oci_close($conn);
?>