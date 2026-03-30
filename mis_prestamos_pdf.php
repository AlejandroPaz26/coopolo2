<?php
// mis_prestamos_pdf.php - REPORTE DE PRÉSTAMOS REALES ACTIVOS
define('FPDF_FONTPATH', 'fpdf186/font/');
require('fpdf186/fpdf.php');
require('db.php');

// 1. Recibir NSA del socio
$nsa = $_GET['nsa'] ?? '';
if (empty($nsa)) die("Error: Falta el código del socio (NSA).");

// ==========================================
// CONSULTA: DATOS DEL SOCIO Y SUS PRÉSTAMOS
// ==========================================
// Primero, sacamos el nombre del socio para la cabecera
$sqlSocio = "SELECT NOMBRESCOMPLETOS FROM WEBLOGIN WHERE C_SOCIO = :nsa AND ROWNUM = 1";
$stmtSocio = oci_parse($conn, $sqlSocio);
oci_bind_by_name($stmtSocio, ":nsa", $nsa);
oci_execute($stmtSocio);
$rowSocio = oci_fetch_assoc($stmtSocio);
$nombreSocio = $rowSocio ? $rowSocio['NOMBRESCOMPLETOS'] : 'Socio Desconocido';
oci_free_statement($stmtSocio);

// Luego, consultamos la vista y la función F_Bloqueos
$sqlPrestamos = "SELECT 
                    TIPO AS COMITE, 
                    PRESTAMO AS NOMBRE_PRESTAMO, 
                    MONTOSOLICITADO, 
                    NUMEROCUOTAS, 
                    CUOTASPAGADAS, 
                    MONTOCUOTA, 
                    SALDOPRESTAMO,
                    TO_CHAR(LAST_DAY(SYSDATE), 'DD/MM/YYYY') AS FECHA_PAGO_REGULAR,
                    SISGODBA.F_Bloqueos(CODIGOPERSONA) AS FECHA_BLOQUEO
                 FROM SISGODBA.VHD_SEGUIMIENTOPRESTAMOS 
                 WHERE NSA = :nsa 
                   AND ESTPR = 2"; // ESTPR = 2 (Activos)

$stmt = oci_parse($conn, $sqlPrestamos);
oci_bind_by_name($stmt, ":nsa", $nsa);
oci_execute($stmt);

$prestamos = [];
$totalSaldo = 0;
while ($row = oci_fetch_assoc($stmt)) {
    $prestamos[] = $row;
    $totalSaldo += $row['SALDOPRESTAMO'];
}
oci_free_statement($stmt);

// ==========================================
// CLASE PDF MAESTRA
// ==========================================
class PDF extends FPDF {
    function Header() {
        if(file_exists('logo.png')) $this->Image('logo.png', 10, 8, 22);
        
        $this->SetFont('Arial', 'B', 14);
        $this->SetTextColor(33, 64, 154);
        $this->Cell(0, 5, utf8_decode('COOPERATIVA DE SERVICIOS MÚLTIPLES'), 0, 1, 'C');
        $this->Cell(0, 8, utf8_decode('"MANUEL POLO JIMÉNEZ" LTDA N° 70'), 0, 1, 'C');
        
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(100);
        $this->Cell(0, 4, utf8_decode('Jr. Nazca 340 - Jesús María - www.coopolo.org.pe'), 0, 1, 'C');
        $this->Ln(6);
        
        $this->SetFont('Arial', 'B', 11);
        $this->SetFillColor(240); 
        $this->SetTextColor(33, 64, 154);
        $this->Cell(0, 7, utf8_decode('ESTADO DE PRÉSTAMOS ACTIVOS (CRONOGRAMA REAL)'), 0, 1, 'C', true);
        $this->Ln(4);
    }

    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Arial', 'I', 7);
        $this->SetTextColor(128);
        $this->Cell(0, 10, utf8_decode('Documento generado por el Asistente Virtual. Página ').$this->PageNo().'/{nb}', 0, 0, 'C');
    }
    
    function SectionTitle($label) {
        $this->SetFont('Arial', 'B', 9);
        $this->SetFillColor(235, 240, 245);
        $this->SetTextColor(33, 64, 154);
        $this->Cell(0, 6, utf8_decode($label), 0, 1, 'L', true);
        $this->Ln(1);
    }
}

$pdf = new PDF('L', 'mm', 'A4'); // Apaisado (Horizontal) para que quepan las fechas largas
$pdf->AliasNbPages();
$pdf->AddPage();
$pdf->SetAutoPageBreak(true, 15);

// 1. DATOS DEL SOCIO
$pdf->SectionTitle('DATOS DEL SOCIO');
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetTextColor(0);
$pdf->Cell(20, 6, 'Socio:', 0, 0, 'L');
$pdf->SetFont('Arial', '', 9);
$pdf->Cell(150, 6, utf8_decode($nombreSocio . ' (NSA: ' . $nsa . ')'), 0, 0, 'L');
$pdf->Cell(30, 6, 'Fecha de Emision:', 0, 0, 'R');
$pdf->Cell(30, 6, date('d/m/Y'), 0, 1, 'R');
$pdf->Ln(4);

// 2. TABLA DE PRÉSTAMOS
$pdf->SectionTitle('DETALLE DE PRÉSTAMOS Y VENCIMIENTOS');

if (empty($prestamos)) {
    $pdf->SetFont('Arial', 'I', 10);
    $pdf->Cell(0, 10, utf8_decode('No registras préstamos activos en este momento.'), 0, 1, 'C');
} else {
    // Cabeceras de la tabla
    $header = ['Préstamo / Tipo', 'Cuotas', 'Cuota Mes', 'Saldo Pend.', 'Fecha Fin de Mes', 'Límite Bloqueo / Sobregiro'];
    $w = [65, 20, 25, 30, 35, 100]; // Ajustado para A4 Horizontal
    
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->SetFillColor(33, 64, 154);
    $pdf->SetTextColor(255);
    
    for($i=0; $i<count($header); $i++) {
        $pdf->Cell($w[$i], 7, utf8_decode($header[$i]), 1, 0, 'C', true);
    }
    $pdf->Ln();
    
    $pdf->SetFont('Arial', '', 8);
    $pdf->SetTextColor(0);
    $fill = false;
    
    foreach ($prestamos as $p) {
        $pdf->SetFillColor(245);
        
        // Nombre compuesto (Ej: Ordinario - Comite Creditos)
        $nombreCompuesto = utf8_decode($p['NOMBRE_PRESTAMO'] . "\n(" . $p['COMITE'] . ")");
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->MultiCell($w[0], 5, $nombreCompuesto, 1, 'L', $fill);
        $altoCelda = $pdf->GetY() - $y;
        $pdf->SetXY($x + $w[0], $y);
        
        $cuotasTxt = $p['CUOTASPAGADAS'] . ' / ' . $p['NUMEROCUOTAS'];
        $pdf->Cell($w[1], $altoCelda, $cuotasTxt, 1, 0, 'C', $fill);
        $pdf->Cell($w[2], $altoCelda, 'S/ ' . number_format($p['MONTOCUOTA'], 2), 1, 0, 'R', $fill);
        
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->Cell($w[3], $altoCelda, 'S/ ' . number_format($p['SALDOPRESTAMO'], 2), 1, 0, 'R', $fill);
        $pdf->SetFont('Arial', '', 8);
        
        $pdf->Cell($w[4], $altoCelda, $p['FECHA_PAGO_REGULAR'], 1, 0, 'C', $fill);
        
        // Limpiar el texto de la función para que no quede gigante
        $textoBloqueo = str_replace('FECHA DE BLOQUEO HASTA EL : ', '', $p['FECHA_BLOQUEO'] ?? 'No definida');
        
        // Si es de Comité Educación (inbloqueable), lo marcamos en rojo
        if (strtoupper($p['COMITE']) == 'COMITE EDUCACION') {
            $pdf->SetTextColor(190, 0, 0);
            $textoFinal = "AUTOMÁTICO - NO CANCELABLE";
        } else {
            $pdf->SetTextColor(0, 128, 0);
            $textoFinal = "Hasta el " . $textoBloqueo;
        }
        
        $pdf->Cell($w[5], $altoCelda, utf8_decode($textoFinal), 1, 1, 'C', $fill);
        $pdf->SetTextColor(0); // Reset color
        
        $fill = !$fill;
    }
    
    $pdf->Ln(2);
    $pdf->SetFont('Arial', 'B', 9);
    $pdf->Cell(140, 6, 'SALDO TOTAL DE DEUDA EN PRÉSTAMOS:', 0, 0, 'R');
    $pdf->SetTextColor(190, 0, 0);
    $pdf->Cell(30, 6, 'S/ ' . number_format($totalSaldo, 2), 0, 1, 'R');
    $pdf->SetTextColor(0);
}

// 3. NOTAS LEGALES Y REGLAS
$pdf->Ln(5);
$pdf->SectionTitle('REGLAS DE BLOQUEO Y CANCELACIÓN DE DESCUENTOS');
$pdf->SetFont('Arial', '', 8);
$pdf->MultiCell(0, 5, utf8_decode("1. Préstamos del COMITÉ DE EDUCACIÓN (Ej. Rifas Polistas): Son cargos automáticos institucionales y NO pueden ser bloqueados ni cancelados bajo ninguna circunstancia.\n2. Préstamos de COMITÉ CRÉDITOS u OTROS: Podrán ser bloqueados a solicitud del socio ÚNICAMENTE si se solicita antes de la fecha indicada en la columna 'Límite Bloqueo / Sobregiro'.\n3. La fecha fin de mes corresponde al último día hábil para considerar el pago en la cuota regular sin caer en morosidad."), 0, 'L');

oci_close($conn);
$pdf->Output('I', 'Mis_Prestamos_'.$nsa.'.pdf');
?>