<?php
// login.php
require 'db.php';

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

$input = json_decode(file_get_contents('php://input'), true);
$usuario = $input['usuario'] ?? '';
$password = $input['password'] ?? '';

if (!$usuario || !$password) {
    echo json_encode(["success" => false, "mensaje" => "Faltan datos."]);
    exit;
}

// BUSCAR SOCIO
// Esta consulta permite entrar con el NSA **O** con el Nombre Completo
// Y verifica que la contraseña coincida
$sql = "SELECT id_socio, nombre_completo 
        FROM socios 
        WHERE (nsa = ? OR nombre_completo = ?) 
        AND password = ?";

$stmt = $pdo->prepare($sql);
$stmt->execute([$usuario, $usuario, $password]);
$socio = $stmt->fetch();

if ($socio) {
    echo json_encode([
        "success" => true,
        "id_socio" => $socio['id_socio'],
        "nombre" => $socio['nombre_completo']
    ]);
} else {
    echo json_encode([
        "success" => false, 
        "mensaje" => "Usuario o contraseña incorrectos."
    ]);
}
?>