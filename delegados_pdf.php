<?php
// delegados_pdf.php
require 'db.php';
// Asegúrate de que la ruta a FPDF sea la correcta según tu proyecto
require('fpdf186/fpdf.php');

$nsa = $_GET['nsa'] ?? '';

if (empty($nsa)) {
    die("Error: No se proporcionó el ID del socio.");
}

// 1. DEFINIR LA RUTA DEL CACHÉ
$rutaArchivoPdf = __DIR__ . '/pdfs_generados/delegados_' . $nsa . '.pdf';

// 2. MAGIA DE CACHÉ: Si el archivo ya existe y fue creado hace menos de 7 días, lo mostramos directo
if (file_exists($rutaArchivoPdf) && (time() - filemtime($rutaArchivoPdf)) < 604800) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Delegados_PoloJimenez_' . $nsa . '.pdf"');
    readfile($rutaArchivoPdf);
    exit; // Cortamos la ejecución aquí, ¡Velocidad extrema!
}

// 1. Consultar los delegados y el nombre del socio en Oracle
$sql = "SELECT D.NOMBRES, D.TELEFONO, D.CORREO, D.UNIDADES, W.NOMBRESCOMPLETOS AS NOMBRE_SOCIO, W.AREA
        FROM SISGODBA.WEBLOGIN W
        JOIN SISGODBA.VHD_DELEGADOS_WEB D ON W.AREA = D.AREA
        WHERE W.C_SOCIO = :nsa";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ":nsa", $nsa);
oci_execute($stmt);

$delegados = [];
$nombreSocio = "Socio";
$areaSocio = "";

while ($row = oci_fetch_assoc($stmt)) {
    $nombreSocio = $row['NOMBRE_SOCIO'];
    $areaSocio = $row['AREA'];
    $delegados[] = [
        'nombre'   => $row['NOMBRES'],
        'telefono' => $row['TELEFONO'],
        'correo'   => $row['CORREO'],
        'unidades' => $row['UNIDADES']
    ];
}
oci_free_statement($stmt);
oci_close($conn);

// 2. Iniciar el PDF
$pdf = new FPDF();
$pdf->AddPage();

// Colores corporativos (Asumiendo el azul de tu cooperativa #21409A -> RGB: 33, 64, 154)
$r = 33;
$g = 64;
$b = 154;

// Título del Documento
$pdf->SetFont('Arial', 'B', 16);
$pdf->SetTextColor($r, $g, $b);
$pdf->Cell(0, 10, utf8_decode('COOPERATIVA POLO JIMENEZ'), 0, 1, 'C');
$pdf->SetFont('Arial', 'B', 14);
$pdf->Cell(0, 10, utf8_decode('DIRECTORIO DE DELEGADOS'), 0, 1, 'C');
$pdf->Ln(5);

// Datos del Socio
$pdf->SetFont('Arial', 'B', 11);
$pdf->SetTextColor(0, 0, 0); // Negro
$pdf->Cell(35, 8, 'Socio:', 0, 0);
$pdf->SetFont('Arial', '', 11);
$pdf->Cell(0, 8, utf8_decode($nombreSocio) . ' (NSA: ' . $nsa . ')', 0, 1);

$pdf->SetFont('Arial', 'B', 11);
$pdf->Cell(35, 8, utf8_decode('Área Asignada:'), 0, 0);
$pdf->SetFont('Arial', '', 11);
$pdf->Cell(0, 8, utf8_decode($areaSocio), 0, 1);
$pdf->Ln(10);

if (empty($delegados)) {
    $pdf->SetFont('Arial', 'I', 12);
    $pdf->SetTextColor(255, 0, 0); // Rojo
    $pdf->Cell(0, 10, utf8_decode('Actualmente no tienes un delegado registrado para tu área.'), 0, 1, 'C');
} else {
    // Imprimir las tarjetas de cada delegado
    foreach ($delegados as $index => $del) {
        // Cabecera del Delegado
        $pdf->SetFillColor($r, $g, $b);
        $pdf->SetTextColor(255, 255, 255); // Blanco
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 8, utf8_decode(' Delegado ' . ($index + 1) . ' - ' . $del['unidades']), 0, 1, 'L', true);

        // Cuerpo de la tarjeta
        $pdf->SetTextColor(0, 0, 0); // Negro
        $pdf->SetFont('Arial', '', 11);

        // Fila Nombre
        $pdf->Cell(30, 8, 'Nombre:', 'L', 0);
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 8, utf8_decode($del['nombre']), 'R', 1);

        // Fila Teléfono
        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell(30, 8, utf8_decode('Teléfono:'), 'L', 0);
        $pdf->Cell(0, 8, utf8_decode($del['telefono'] ?? 'No registrado'), 'R', 1);

        // Fila Correo
        $pdf->Cell(30, 8, 'Correo:', 'LB', 0);
        $pdf->Cell(0, 8, utf8_decode($del['correo'] ?? 'No registrado'), 'RB', 1);

        $pdf->Ln(5); // Espacio entre delegados
    }
}

// Pie de página
$pdf->SetY(-30);
$pdf->SetFont('Arial', 'I', 9);
$pdf->SetTextColor(128, 128, 128);
$pdf->Cell(0, 10, utf8_decode('Documento generado automáticamente por el Asistente Virtual el ' . date('d/m/Y H:i')), 0, 0, 'C');

// Salida del PDF
// 3. GUARDAMOS EL PDF EN EL SERVIDOR PARA LA PRÓXIMA VEZ (Letra 'F')
// Nota: Debes crear una carpeta llamada "pdfs_generados" y darle permisos
$pdf->Output('I', $rutaArchivoPdf);

// 4. LUEGO SE LO MOSTRAMOS AL USUARIO EN PANTALLA (Letra 'I')
$pdf->Output('I', 'Delegados_PoloJimenez_' . $nsa . '.pdf');
