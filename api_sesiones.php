<?php
// api_sesiones.php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

require 'db.php';
header("Content-Type: application/json; charset=UTF-8");

// Usamos TO_CHAR para evitar el error ORA-01722 (Invalid Number)
$sql = "SELECT S.ID_SESION, S.NSA, W.NOMBRESCOMPLETOS 
        FROM SISGODBA.CHAT_SESION S
        JOIN SISGODBA.WEBLOGIN W ON TO_CHAR(S.NSA) = TO_CHAR(W.C_SOCIO)
        WHERE S.ESTADO = 'ESPERA'
        ORDER BY S.ID_SESION ASC";

$stmt = oci_parse($conn, $sql);

if (!@oci_execute($stmt)) {
    $e = oci_error($stmt);
    echo json_encode(["success" => false, "message" => "Error SQL: " . $e['message']]);
    exit;
}

$sesiones = [];
while ($row = oci_fetch_assoc($stmt)) {
    $sesiones[] = [
        'id_sesion' => $row['ID_SESION'],
        'nsa' => $row['NSA'],
        'nombre' => $row['NOMBRESCOMPLETOS']
    ];
}

oci_free_statement($stmt);
oci_close($conn);

// Imprimimos el JSON limpio
echo json_encode(["success" => true, "data" => $sesiones]);
?>