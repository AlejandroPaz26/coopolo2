<?php
// api_guardar_mensaje.php
require 'db.php';
header("Content-Type: application/json; charset=UTF-8");

$input = json_decode(file_get_contents('php://input'), true);
$id_sesion = $input['id_sesion'] ?? '';
$mensaje = $input['mensaje'] ?? '';

if (empty($id_sesion) || empty($mensaje)) {
    echo json_encode(["success" => false, "message" => "Datos incompletos"]);
    exit;
}

// Insertamos el mensaje con remitente 'ASESOR'
$sql = "INSERT INTO SISGODBA.CHAT_MENSAJE (ID_MENSAJE, ID_SESION, REMITENTE, MENSAJE) 
        VALUES ((SELECT NVL(MAX(ID_MENSAJE), 0) + 1 FROM SISGODBA.CHAT_MENSAJE), :idsesion, 'ASESOR', :mensaje)";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ":idsesion", $id_sesion);
oci_bind_by_name($stmt, ":mensaje", $mensaje);

if (@oci_execute($stmt)) {
    echo json_encode(["success" => true]);
} else {
    echo json_encode(["success" => false]);
}

oci_free_statement($stmt);
oci_close($conn);
?>