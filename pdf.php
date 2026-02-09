<?php
require('fpdf186/fpdf.php'); // Asegúrate que este archivo esté en la carpeta
// OJO: En este archivo NO incluimos db.php al inicio para no enviar JSON headers
// Copiamos la conexión manual para evitar conflictos de headers con el PDF

$host = "bkkq5hbjuskmh4xtriql-mysql.services.clever-cloud.com";
$db   = "bkkq5hbjuskmh4xtriql";
$user = "ufkgdtgiclbnpxyo";
$pass = "xhE1GEv4kk7607We2LwZ";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
} catch (PDOException $e) { die("Error DB"); }

$id_socio = $_GET['id'] ?? 0;

// Consultas
$stmt = $pdo->prepare("SELECT * FROM socios WHERE id_socio = ?");
$stmt->execute([$id_socio]);
$socio = $stmt->fetch();

if(!$socio) die("Socio no encontrado");

$stmt = $pdo->prepare("SELECT *, DATE_FORMAT(fecha, '%d/%m/%Y') as fecha_fmt FROM movimientos_cuenta WHERE id_socio = ? ORDER BY fecha DESC");
$stmt->execute([$id_socio]);
$movimientos = $stmt->fetchAll();

// CREACIÓN DEL PDF
$pdf = new FPDF();
$pdf->AddPage();
$pdf->SetFont('Arial','B',16);

// Título
$pdf->Cell(0,10,'COOPERATIVA FAP',0,1,'C');
$pdf->SetFont('Arial','',12);
$pdf->Cell(0,10,'Estado de Cuenta',0,1,'C');
$pdf->Ln(10);

// Datos
$pdf->SetFont('Arial','B',10);
$pdf->Cell(40,10,'Nombre: ' . utf8_decode($socio['nombre_completo']));
$pdf->Ln(6);
$pdf->Cell(40,10,'NSA: ' . $socio['nsa']);
$pdf->Ln(10);
$pdf->Cell(190,0,'','T'); // Línea divisoria
$pdf->Ln(5);

// Tabla
$pdf->SetFont('Arial','B',11);
$pdf->Cell(30,10,'Fecha',1);
$pdf->Cell(120,10,utf8_decode('Descripción'),1);
$pdf->Cell(40,10,'Monto',1);
$pdf->Ln();

$pdf->SetFont('Arial','',10);
foreach($movimientos as $mov) {
    $pdf->Cell(30,10,$mov['fecha_fmt'],1);
    $pdf->Cell(120,10,utf8_decode($mov['descripcion']),1);
    $pdf->Cell(40,10,'S/. ' . number_format($mov['monto'], 2),1);
    $pdf->Ln();
}

$pdf->Output('D', 'EstadoCuenta.pdf'); // 'D' fuerza la descarga
?>