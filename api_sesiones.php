<?php
// api_sesiones.php
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

require 'db.php';
header("Content-Type: application/json; charset=UTF-8");

// BLINDAJE 1: TO_CHAR en el C_SOCIO y NSA para evitar el Invalid Number
// BLINDAJE 2: Cambiamos el alias de la fecha a FECHA_FORMATO para que no choque
$sql = "
    SELECT 
        ID_SESION, 
        NSA, 
        ESTADO,
        (SELECT NOMBRESCOMPLETOS FROM WEBLOGIN WHERE TO_CHAR(C_SOCIO) = TO_CHAR(CHAT_SESION.NSA) AND ROWNUM = 1) AS NOMBRE,
        (SELECT TELEFONO FROM WEBLOGIN WHERE TO_CHAR(C_SOCIO) = TO_CHAR(CHAT_SESION.NSA) AND ROWNUM = 1) AS TELEFONO,
        TO_CHAR(INICIO_ESPERA, 'YYYY-MM-DD\"T\"HH24:MI:SS') AS FECHA_ISO,
        TO_CHAR(INICIO_ESPERA, 'HH24:MI:SS') AS HORA_SOLO -- <-- NUEVO: Extraemos solo la hora
    FROM 
        SISGODBA.CHAT_SESION 
    WHERE 
        ESTADO IN ('ESPERA', 'ABANDONADO')
    ORDER BY 
        INICIO_ESPERA ASC
";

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
        'estado' => $row['ESTADO'],
        'nombre' => $row['NOMBRE'] ? $row['NOMBRE'] : 'Usuario Anónimo', 
        'telefono' => $row['TELEFONO'] ? $row['TELEFONO'] : 'No registrado',
        'inicio_espera' => $row['FECHA_ISO'],
        'hora_llegada' => $row['HORA_SOLO'] // <-- NUEVO: Lo pasamos al JSON
    ];
}

oci_free_statement($stmt);
oci_close($conn);

// Imprimimos el JSON limpio
echo json_encode(["success" => true, "data" => $sesiones]);
?>