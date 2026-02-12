<?php
// login.php
require 'db.php'; // Asegúrate de que este archivo tenga la conexión $conn

// Cabeceras para permitir que te consulten desde fuera (CORS) y responder JSON
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");

// 1. LEER DATOS (Modo JSON)
$input = json_decode(file_get_contents('php://input'), true);
$usuario = $input['usuario'] ?? '';   // Usamos el operador ?? para evitar errores si no viene
$password = $input['password'] ?? '';

// 2. VALIDAR QUE LLEGARON DATOS
if (empty($usuario) || empty($password)) {
    echo json_encode(["success" => false, "message" => "Faltan datos (usuario o password)."]);
    exit;
}

// 3. LOGICA DE NEGOCIO (MD5 y Consulta)
// Convertimos la contraseña recibida a MD5 para compararla con la base de datos
$password_md5 = md5($password);

// Preparamos la consulta apuntando a la tabla WEBLOGIN
// Verificamos usuario, clave hash y que esté activo (ESTADO = '1')
$sql = "SELECT C_SOCIO, NOMBRESCOMPLETOS, CORREO 
        FROM WEBLOGIN 
        WHERE C_SOCIO = :nsa 
        AND CLAVE = :clave_md5 
        AND ESTADO = '1'";

$stid = oci_parse($conn, $sql);

// Bindeamos las variables
oci_bind_by_name($stid, ":nsa", $usuario);
oci_bind_by_name($stid, ":clave_md5", $password_md5);

// Ejecutamos
if (!oci_execute($stid)) {
    $e = oci_error($stid);
    echo json_encode(["success" => false, "message" => "Error de BD: " . $e['message']]);
    exit;
}

// 4. RESPUESTA
if ($row = oci_fetch_array($stid, OCI_ASSOC)) {
    // --- LOGIN EXITOSO ---
    // Opcional: Iniciar sesión si lo necesitas para otras llamadas PHP
    // session_start();
    // $_SESSION['usuario'] = $row['C_SOCIO'];

    echo json_encode([
        "success" => true,
        "message" => "Login correcto",
        "data" => [
            "nombre" => $row['NOMBRESCOMPLETOS'], // Ojo: Oracle suele devolver mayúsculas por defecto
            "correo" => $row['CORREO'],
            "nsa"    => $row['C_SOCIO']
        ]
    ]);
} else {
    // --- LOGIN FALLIDO ---
    echo json_encode([
        "success" => false, 
        "message" => "Usuario o contraseña incorrectos, o cuenta inactiva."
    ]);
}

// Liberar recursos
oci_free_statement($stid);
oci_close($conn);
?>