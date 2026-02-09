<?php
require 'db.php';

// Configuración de cabeceras
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

// 1. Recibir datos JSON (UNA SOLA VEZ)
$inputJSON = file_get_contents('php://input');
$input = json_decode($inputJSON, true);

$id_socio = $input['id_socio'] ?? null;
$pregunta = trim($input['pregunta'] ?? ''); // Usaremos $pregunta para todo

if (!$id_socio || !$pregunta) {
    echo json_encode(["respuesta" => "Error: Datos incompletos."]);
    exit;
}

// ==========================================
// A. LÓGICA DEL FORMULARIO (INTERROGATORIO)
// ==========================================

// Verificar estado actual
$stmt = $pdo->prepare("SELECT * FROM chat_estado WHERE id_socio = ?");
$stmt->execute([$id_socio]);
$estadoChat = $stmt->fetch();

$pasoActual = $estadoChat['paso'] ?? null;
$datosTemp = json_decode($estadoChat['datos_temporales'] ?? '{}', true);

// SI HAY UN PASO ACTIVO, PROCESAMOS LA RESPUESTA
if ($pasoActual) {
    
    // --- PASO 1: CAPTURAR EL MONTO ---
    if ($pasoActual === 'PIDIENDO_MONTO') {
        if (is_numeric($pregunta)) {
            $datosTemp['monto'] = $pregunta;
            actualizarEstado($pdo, $id_socio, 'PIDIENDO_CUOTAS', $datosTemp);
            echo json_encode(["respuesta" => "Perfecto, anotado S/ $pregunta. 💰\n\n¿En cuántas **cuotas** deseas pagarlo? (Ej: 12, 24, 36)"]);
        } else {
            echo json_encode(["respuesta" => "Por favor, escribe solo el número del monto (Ej: 5000)."]);
        }
        exit; // <--- IMPORTANTE: Cortamos aquí para que NO hable con Gemini
    }

    // --- PASO 2: CAPTURAR LAS CUOTAS ---
    if ($pasoActual === 'PIDIENDO_CUOTAS') {
        if (is_numeric($pregunta)) {
            $datosTemp['cuotas'] = $pregunta;
            actualizarEstado($pdo, $id_socio, 'PIDIENDO_MOTIVO', $datosTemp);
            echo json_encode(["respuesta" => "Entendido, $pregunta cuotas. 📅\n\nPor último, ¿cuál es el **motivo** del préstamo? (Ej: Estudios, Salud, Compra de auto)"]);
        } else {
            echo json_encode(["respuesta" => "Por favor, escribe solo el número de cuotas (Ej: 24)."]);
        }
        exit;
    }

    // --- PASO 3: CAPTURAR MOTIVO Y GUARDAR ---
    if ($pasoActual === 'PIDIENDO_MOTIVO') {
        $datosTemp['motivo'] = $pregunta;
        
        // Guardar en la tabla de solicitudes
        $sqlInsert = "INSERT INTO solicitudes_prestamo (id_socio, monto, cuotas, motivo) VALUES (?, ?, ?, ?)";
        $stmtInsert = $pdo->prepare($sqlInsert);
        $stmtInsert->execute([$id_socio, $datosTemp['monto'], $datosTemp['cuotas'], $datosTemp['motivo']]);

        // Borramos el estado para volver a la normalidad
        borrarEstado($pdo, $id_socio);

        echo json_encode(["respuesta" => "✅ **¡Solicitud Recibida!**\n\nResumen:\n- Monto: S/ {$datosTemp['monto']}\n- Cuotas: {$datosTemp['cuotas']}\n- Motivo: {$pregunta}\n\nUn asesor evaluará tu solicitud en 24 horas."]);
        exit;
    }
}

// ==========================================
// B. DETECTAR SI QUIERE EMPEZAR EL FORMULARIO
// ==========================================
if (preg_match('/(quiero|necesito|solicito).*(prestamo|credito|dinero)/i', $pregunta)) {
    actualizarEstado($pdo, $id_socio, 'PIDIENDO_MONTO', []);
    echo json_encode(["respuesta" => "¡Claro que sí! 🏦 Puedo ayudarte a registrar tu solicitud.\n\nPara empezar, dime: **¿Qué monto necesitas?** (Solo el número)"]);
    exit;
}

// ==========================================
// C. LÓGICA DE GEMINI (Si no es formulario)
// ==========================================

// 1. Buscar Datos del Socio
$stmt = $pdo->prepare("SELECT nombre_completo, nsa, dni FROM socios WHERE id_socio = ?");
$stmt->execute([$id_socio]);
$socio = $stmt->fetch();

if (!$socio) {
    echo json_encode(["respuesta" => "No encuentro al socio con ID: " . $id_socio]);
    exit;
}

// 2. Buscar Movimientos
$stmt = $pdo->prepare("SELECT tipo_movimiento, monto, descripcion, DATE_FORMAT(fecha, '%d/%m/%Y') as fecha FROM movimientos_cuenta WHERE id_socio = ? ORDER BY fecha DESC LIMIT 5");
$stmt->execute([$id_socio]);
$movimientos = $stmt->fetchAll();

// 3. Cargar CONOCIMIENTO
$archivoTexto = 'conocimiento.txt';
$informacionEmpresa = "No hay información adicional.";

if (file_exists($archivoTexto)) {
    $contenido = file_get_contents($archivoTexto);
    // Fix UTF-8 si es necesario
    if (!mb_detect_encoding($contenido, 'UTF-8', true)) {
        $contenido = utf8_encode($contenido);
    }
    $informacionEmpresa = $contenido;
}

// 4. Preparar el Prompt
$historialJson = json_encode($movimientos);
$protocolo = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]";
$urlPDF = "$protocolo/api-cooperativa/pdf.php?id=$id_socio"; 

$prompt = "ERES UN ASISTENTE DE LA COOPERATIVA FAP.

=== INFORMACIÓN GENERAL ===
$informacionEmpresa
===========================

=== DATOS DEL SOCIO ===
- Nombre: {$socio['nombre_completo']}
- NSA: {$socio['nsa']}
- DNI: {$socio['dni']}
- Historial: $historialJson

=== INSTRUCCIONES ===
1. Responde basándote en la INFORMACIÓN GENERAL y los DATOS DEL SOCIO.
2. Si piden PDF, dales este link: [Descargar PDF]($urlPDF)
3. Sé breve.

PREGUNTA DEL SOCIO: $pregunta";

// 5. LLAMADA A GEMINI
$apiKey = "AIzaSyBndoIjMeTd_1dr5GLMYf99yYY9YkllIS8"; // <--- ⚠️ ¡PEGA TU API KEY AQUÍ! ⚠️
$modelo = "gemini-2.5-flash"; 

$url = "https://generativelanguage.googleapis.com/v1beta/models/$modelo:generateContent?key=$apiKey";

$data = [
    "contents" => [[ "parts" => [[ "text" => $prompt ]]]]
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);    
curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4); 

$response = curl_exec($ch);

if (curl_errno($ch)) {
    echo json_encode(["respuesta" => "🚨 Error de Conexión: " . curl_error($ch)]);
} else {
    $jsonResponse = json_decode($response, true);
    if (isset($jsonResponse['error'])) {
        echo json_encode(["respuesta" => "❌ Error API: " . $jsonResponse['error']['message']]);
    } elseif (isset($jsonResponse['candidates'][0]['content']['parts'][0]['text'])) {
        echo json_encode(["respuesta" => $jsonResponse['candidates'][0]['content']['parts'][0]['text']]);
    } else {
        echo json_encode(["respuesta" => "⚠️ Respuesta extraña de Google."]);
    }
}
curl_close($ch);

// ==========================================
// D. FUNCIONES AUXILIARES (AL FINAL)
// ==========================================
function actualizarEstado($pdo, $id, $paso, $datos) {
    $json = json_encode($datos);
    $sql = "INSERT INTO chat_estado (id_socio, paso, datos_temporales) VALUES (?, ?, ?) 
            ON DUPLICATE KEY UPDATE paso = ?, datos_temporales = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id, $paso, $json, $paso, $json]);
}

function borrarEstado($pdo, $id) {
    $stmt = $pdo->prepare("DELETE FROM chat_estado WHERE id_socio = ?");
    $stmt->execute([$id]);
}
?>