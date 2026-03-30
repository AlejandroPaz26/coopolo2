<?php
// chat_humano.php - Solo para insertar mensajes del usuario cuando habla con un humano

// Evitamos que advertencias rompan el JSON
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

require 'db.php';

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");

// 1. Recibir datos del Frontend
$input = json_decode(file_get_contents('php://input'), true);
$id_socio = $input['id_socio'] ?? '';
$mensajeUsuario = $input['mensaje'] ?? '';

if (empty($id_socio) || empty($mensajeUsuario)) {
    echo json_encode(["success" => false, "error" => "Faltan datos."]);
    exit;
}

// 2. Buscar el ID de la sesión activa de este socio (que esté en ESPERA o ATENDIENDO)
$sqlSesion = "SELECT ID_SESION FROM SISGODBA.CHAT_SESION 
              WHERE NSA = :nsa AND ESTADO IN ('ESPERA', 'ATENDIENDO') 
              ORDER BY ID_SESION DESC";
$stmtSesion = oci_parse($conn, $sqlSesion);
oci_bind_by_name($stmtSesion, ":nsa", $id_socio);
@oci_execute($stmtSesion);

$idSesionActiva = null;
if ($row = oci_fetch_assoc($stmtSesion)) {
    $idSesionActiva = $row['ID_SESION'];
}
oci_free_statement($stmtSesion);

// 3. Si encontramos la sesión, insertamos el mensaje
if ($idSesionActiva) {
    // Usamos 'SOCIO' como remitente para diferenciarlo del asesor
    $sqlInsertMsg = "INSERT INTO SISGODBA.CHAT_MENSAJE (ID_MENSAJE, ID_SESION, REMITENTE, MENSAJE) 
                     VALUES ((SELECT NVL(MAX(ID_MENSAJE), 0) + 1 FROM SISGODBA.CHAT_MENSAJE), :idsesion, 'SOCIO', :mensaje)";
    
    $stmtInsert = oci_parse($conn, $sqlInsertMsg);
    oci_bind_by_name($stmtInsert, ":idsesion", $idSesionActiva);
    oci_bind_by_name($stmtInsert, ":mensaje", $mensajeUsuario);
    
    if (@oci_execute($stmtInsert)) {
        echo json_encode(["success" => true, "mensaje" => "Guardado en Oracle"]);
    } else {
        $e = oci_error($stmtInsert);
        echo json_encode(["success" => false, "error" => "Error de BD: " . $e['message']]);
    }
    oci_free_statement($stmtInsert);
} else {
    // Si por algún motivo la sesión se cerró o no existe
    echo json_encode(["success" => false, "error" => "No tienes una sesión activa con un asesor."]);
}

oci_close($conn);
?>