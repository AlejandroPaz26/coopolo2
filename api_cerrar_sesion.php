<?php
// api_cerrar_sesion.php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

require 'db.php';
header("Content-Type: application/json; charset=UTF-8");

$input = json_decode(file_get_contents('php://input'), true);
$id_sesion = $input['id_sesion'] ?? '';

if (empty($id_sesion)) {
    echo json_encode(["success" => false, "message" => "Falta ID de sesión"]);
    exit;
}

// 1. Cambiar el estado del ticket a CERRADO
$sqlUpd = "UPDATE SISGODBA.CHAT_SESION SET ESTADO = 'CERRADO' WHERE ID_SESION = :id";
$stmtU = oci_parse($conn, $sqlUpd);
oci_bind_by_name($stmtU, ":id", $id_sesion);
@oci_execute($stmtU);
oci_free_statement($stmtU);

// 2. Insertar el mensaje del sistema con la etiqueta oculta
$mensajeSistema = "[FIN_CHAT_HUMANO] El asesor ha finalizado la atención. Tu caso ha sido registrado. Serás transferido de nuevo al Asistente Virtual en este momento.";
$sqlMsg = "INSERT INTO SISGODBA.CHAT_MENSAJE (ID_MENSAJE, ID_SESION, REMITENTE, MENSAJE) 
           VALUES ((SELECT NVL(MAX(ID_MENSAJE), 0) + 1 FROM SISGODBA.CHAT_MENSAJE), :id, 'SISTEMA', :mensaje)";
$stmtM = oci_parse($conn, $sqlMsg);
oci_bind_by_name($stmtM, ":id", $id_sesion);
oci_bind_by_name($stmtM, ":mensaje", $mensajeSistema);
@oci_execute($stmtM);
oci_free_statement($stmtM);

oci_close($conn);

echo json_encode(["success" => true]);
?>