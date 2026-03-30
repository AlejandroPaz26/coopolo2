<?php
// chat_humano_leer.php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

require 'db.php';
header("Content-Type: application/json; charset=UTF-8");

$nsa = $_GET['nsa'] ?? '';
$ultimo_id = $_GET['ultimo_id'] ?? 0; // Para saber qué mensajes ya leyó el frontend

if (empty($nsa)) {
    echo json_encode(["success" => false]);
    exit;
}

// 1. Buscar la ÚLTIMA sesión de este socio (sin importar si acaba de ser CERRADA)
$sqlSesion = "SELECT * FROM (
                SELECT ID_SESION 
                FROM SISGODBA.CHAT_SESION 
                WHERE NSA = :nsa 
                ORDER BY ID_SESION DESC
              ) WHERE ROWNUM = 1";

$stmtS = oci_parse($conn, $sqlSesion);
oci_bind_by_name($stmtS, ":nsa", $nsa);
@oci_execute($stmtS);
$rowS = oci_fetch_assoc($stmtS);

if (!$rowS) {
    echo json_encode(["success" => false, "message" => "No hay sesión activa"]);
    exit;
}
$idSesion = $rowS['ID_SESION'];
oci_free_statement($stmtS);

// 2. Traer los mensajes del ASESOR y del SISTEMA (para atrapar el cierre)
$sqlMsg = "SELECT ID_MENSAJE, MENSAJE FROM SISGODBA.CHAT_MENSAJE 
           WHERE ID_SESION = :idsesion 
           AND REMITENTE IN ('ASESOR', 'SISTEMA') 
           AND ID_MENSAJE > :ultimoid 
           ORDER BY ID_MENSAJE ASC";

$stmtM = oci_parse($conn, $sqlMsg);
oci_bind_by_name($stmtM, ":idsesion", $idSesion);
oci_bind_by_name($stmtM, ":ultimoid", $ultimo_id);
@oci_execute($stmtM);

$mensajes = [];
while ($rowM = oci_fetch_assoc($stmtM)) {
    $mensajes[] = [
        'id' => $rowM['ID_MENSAJE'],
        'texto' => $rowM['MENSAJE']
    ];
}

oci_free_statement($stmtM);
oci_close($conn);

echo json_encode(["success" => true, "data" => $mensajes]);
?>