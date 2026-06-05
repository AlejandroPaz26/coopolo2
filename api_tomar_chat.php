<?php
// api_tomar_chat.php
session_start();
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);
require 'db.php';

$input = json_decode(file_get_contents('php://input'), true);
$id_sesion = $input['id_sesion'];
$nombre_asesor = $_SESSION["nombre"] ?? 'Asesor Desconocido';

if (!$id_sesion) {
    echo json_encode(["success" => false, "message" => "ID de sesión inválido"]);
    exit;
}

// 1. Intentamos firmar el chat SOLO si nadie lo ha firmado, o si ya era nuestro
$sql = "UPDATE SISGODBA.CHAT_SESION 
        SET ASESOR_ASIGNADO = :nombre_asesor 
        WHERE ID_SESION = :id_sesion 
        AND (ASESOR_ASIGNADO IS NULL OR ASESOR_ASIGNADO = :nombre_asesor)";

$stmt = oci_parse($conn, $sql);
oci_bind_by_name($stmt, ":nombre_asesor", $nombre_asesor);
oci_bind_by_name($stmt, ":id_sesion", $id_sesion);

@oci_execute($stmt);
$filas_afectadas = oci_num_rows($stmt);

if ($filas_afectadas > 0) {
    oci_commit($conn);
    echo json_encode(["success" => true, "message" => "Chat reclamado con éxito"]);
} else {
    // 2. SI FALLÓ: Le preguntamos a Oracle el nombre del compañero que nos ganó
    $sql_check = "SELECT ASESOR_ASIGNADO FROM SISGODBA.CHAT_SESION WHERE ID_SESION = :id_sesion";
    $stmt_check = oci_parse($conn, $sql_check);
    oci_bind_by_name($stmt_check, ":id_sesion", $id_sesion);
    @oci_execute($stmt_check);
    
    $quien_lo_tiene = "otro compañero"; // Por si acaso
    if ($row = oci_fetch_assoc($stmt_check)) {
        if (!empty($row['ASESOR_ASIGNADO'])) {
            $quien_lo_tiene = $row['ASESOR_ASIGNADO']; // Rescatamos el nombre real
        }
    }
    oci_free_statement($stmt_check);
    
    // Mandamos el mensaje personalizado al Javascript
    echo json_encode(["success" => false, "message" => "⚠️ Este chat ya está siendo atendido por: " . $quien_lo_tiene]);
}

oci_free_statement($stmt);
oci_close($conn);
?>