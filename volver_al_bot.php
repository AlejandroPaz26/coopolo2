<?php
// volver_al_bot.php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);
require 'db.php';

$input = json_decode(file_get_contents('php://input'), true);
$nsa = $input['nsa'] ?? null;

if (!$nsa) {
    echo json_encode(["success" => false, "message" => "Falta el NSA"]);
    exit;
}

// EL CAMBIO ESTÁ AQUÍ: Lo pasamos a estado ABANDONADO
$sqlUpd = "UPDATE SISGODBA.CHAT_SESION SET ESTADO = 'ABANDONADO' WHERE NSA = :nsa AND ESTADO = 'ESPERA'";
$stmtUpd = oci_parse($conn, $sqlUpd);
oci_bind_by_name($stmtUpd, ":nsa", $nsa);

if (@oci_execute($stmtUpd)) {
    oci_commit($conn); 
    echo json_encode(["success" => true, "message" => "Socio marcado como abandonado"]);
} else {
    $e = oci_error($stmtUpd);
    echo json_encode(["success" => false, "message" => "Error BD: " . $e['message']]);
}

oci_free_statement($stmtUpd);
oci_close($conn);
?>