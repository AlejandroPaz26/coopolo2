<?php
// chat.php - VERSIÓN DEBUG COMPLETA
require 'db.php'; // Tu conexión a base de datos

// Configuración de cabeceras
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

// 1. Recibir datos JSON
$inputJSON = file_get_contents('php://input');
$input = json_decode($inputJSON, true);

$id_socio = $input['id_socio'] ?? null;
$pregunta = $input['pregunta'] ?? null;

if (!$id_socio || !$pregunta) {
    echo json_encode(["respuesta" => "Error interno: Faltan datos (id_socio o pregunta)."]);
    exit;
}

// 2. Buscar Datos del Socio
$stmt = $pdo->prepare("SELECT nombre_completo, nsa, dni FROM socios WHERE id_socio = ?");
$stmt->execute([$id_socio]);
$socio = $stmt->fetch();

if (!$socio) {
    echo json_encode(["respuesta" => "No encuentro al socio con ID: " . $id_socio]);
    exit;
}

// 3. Buscar Movimientos
$stmt = $pdo->prepare("SELECT tipo_movimiento, monto, descripcion, DATE_FORMAT(fecha, '%d/%m/%Y') as fecha FROM movimientos_cuenta WHERE id_socio = ? ORDER BY fecha DESC LIMIT 5");
$stmt->execute([$id_socio]);
$movimientos = $stmt->fetchAll();

// 4. Cargar CONOCIMIENTO DE LA EMPRESA (Políticas, etc.)
$archivoTexto = 'conocimiento.txt';
$informacionEmpresa = "No hay información adicional.";

if (file_exists($archivoTexto)) {
    $informacionEmpresa = file_get_contents($archivoTexto);
} else {
    // Si no existe, avisamos en el debug (pero no rompemos el chat)
    $informacionEmpresa = "(Nota: El archivo conocimiento.txt no fue encontrado)";
}

// 5. Preparar el Prompt
$historialJson = json_encode($movimientos);
$protocolo = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]";
// Ajusta '/api-cooperativa' si tu carpeta se llama distinto
$urlPDF = "$protocolo/api-cooperativa/pdf.php?id=$id_socio"; 

$prompt = "ERES UN ASISTENTE DE LA COOPERATIVA FAP.

=== INFORMACIÓN GENERAL (POLÍTICAS Y CONVENIOS) ===
$informacionEmpresa
===================================================

=== DATOS DEL SOCIO ===
- Nombre: {$socio['nombre_completo']}
- NSA: {$socio['nsa']}
- DNI: {$socio['dni']}
- Historial: $historialJson

=== INSTRUCCIONES ===
1. Responde basándote en la INFORMACIÓN GENERAL y los DATOS DEL SOCIO.
2. Si piden PDF/Recibo/Estado de Cuenta, dales este link exacto: [Descargar PDF]($urlPDF)
3. Sé breve.

PREGUNTA DEL SOCIO: $pregunta";

// 6. LLAMADA A GEMINI (Con Debug y Fix SSL)
$apiKey = "AIzaSyBndoIjMeTd_1dr5GLMYf99yYY9YkllIS8"; // <--- ⚠️ ¡PEGA TU API KEY AQUÍ! ⚠️
$modelo = "gemini-2.5-flash"; // Tu modelo funcional

$url = "https://generativelanguage.googleapis.com/v1beta/models/$modelo:generateContent?key=$apiKey";

$data = [
    "contents" => [
        [
            "parts" => [
                ["text" => $prompt]
            ]
        ]
    ]
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

// --- FIX PARA XAMPP (Evita error de certificado SSL) ---
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); 
// -------------------------------------------------------

$response = curl_exec($ch);

// --- ZONA DE DEBUG ---
if (curl_errno($ch)) {
    // Error de conexión (Internet, DNS, etc.)
    echo json_encode(["respuesta" => "🚨 Error de Conexión (cURL): " . curl_error($ch)]);
} else {
    $jsonResponse = json_decode($response, true);

    // Caso A: Google devuelve un error (API Key mal, Texto roto, etc.)
    if (isset($jsonResponse['error'])) {
        $msg = $jsonResponse['error']['message'];
        echo json_encode(["respuesta" => "❌ Error de Google API: " . $msg]);
    } 
    // Caso B: Éxito
    elseif (isset($jsonResponse['candidates'][0]['content']['parts'][0]['text'])) {
        $texto = $jsonResponse['candidates'][0]['content']['parts'][0]['text'];
        echo json_encode(["respuesta" => $texto]);
    } 
    // Caso C: Respuesta rara
    else {
        echo json_encode(["respuesta" => "⚠️ Respuesta desconocida: " . $response]);
    }
}
// --- FIN ZONA DEBUG ---

curl_close($ch);
?>