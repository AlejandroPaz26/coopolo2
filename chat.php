<?php


require 'db.php'; 

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");

// 2. Recibir datos del Frontend
$input = json_decode(file_get_contents('php://input'), true);
$id_socio = $input['id_socio'] ?? ''; 
$preguntaUser = $input['pregunta'] ?? '';

// Validar entrada
if(empty($id_socio) || empty($preguntaUser)) {
    echo json_encode(["respuesta" => "Hubo un error al recibir tu mensaje."]);
    exit;
}

// ---------------------------------------------------------
// 3. RECUPERAR DATOS DE ORACLE 
// ---------------------------------------------------------
$sql = "SELECT NOMBRESCOMPLETOS FROM WEBLOGIN WHERE C_SOCIO = :nsa";
$stid = oci_parse($conn, $sql);
oci_bind_by_name($stid, ":nsa", $id_socio);
oci_execute($stid);

$nombreSocio = "Socio";
if ($row = oci_fetch_array($stid, OCI_ASSOC)) {
    $nombreSocio = $row['NOMBRESCOMPLETOS']; 
}
oci_free_statement($stid);
oci_close($conn); // Cerramos conexión Oracle, ya tenemos el dato.

// ---------------------------------------------------------
// 4. LEER BASE DE CONOCIMIENTO (Ahora leemos el TXT)
// ---------------------------------------------------------
$archivoConocimiento = 'conocimiento.txt';
$textoPoliticas = "";

if (file_exists($archivoConocimiento)) {
    $textoPoliticas = file_get_contents($archivoConocimiento);
} else {
    $textoPoliticas = "No hay políticas cargadas actualmente.";
}

// ---------------------------------------------------------
// 5. CONFIGURAR Y LLAMAR A LA IA
// ---------------------------------------------------------
$apiKey = 'AIzaSyCd_juKD1zXAO0jUL6F83bgpG7SBVSj2Xw'; // <--- PEGA TU API KEY AQUÍ

// Construimos UN SOLO prompt maestro combinando todo
$promptSistema = "Eres el Asistente Virtual de la Cooperativa FAP. 
Estás atendiendo al socio: $nombreSocio.

BASE DE CONOCIMIENTO (POLÍTICAS):
--------------------------------------------------
$textoPoliticas
--------------------------------------------------

INSTRUCCIONES:
1. Responde basándote EXCLUSIVAMENTE en la 'BASE DE CONOCIMIENTO' de arriba.
2. Si el socio pide un trámite y en el texto dice que se requieren documentos, verifica si el socio los mencionó. Si no, PÍDESELOS amablemente.
3. Si la respuesta no está en el texto, di: 'Lo siento, no tengo esa información, por favor llama a plataforma'.
4. Sé breve y cordial.
INSTRUCCIONES:
1. Responde basándote en la BASE DE CONOCIMIENTO.
2. Si proporcionas enlaces o redes sociales, USA SIEMPRE FORMATO MARKDOWN así: [Texto del Link](URL).
   Ejemplo: Visita nuestro [Facebook](https://facebook.com).
3. Usa listas (guiones) para que sea fácil de leer";

// Llamamos a la función
$respuestaFinal = consultarGemini($apiKey, $promptSistema, $preguntaUser);

// 6. Devolver respuesta
echo json_encode([
    "respuesta" => $respuestaFinal
]);


// ---------------------------------------------------------
// FUNCIÓN CURL (CON LA VERSIÓN GEMINI 2.5)
// ---------------------------------------------------------
function consultarGemini($apiKey, $sistema, $usuario) {
    
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

    $data = [
        "contents" => [
            [
                "role" => "user",
                "parts" => [
                    ["text" => $sistema . "\n\nPregunta del usuario: " . $usuario]
                ]
            ]
        ]
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));

    // --- CONFIGURACIÓN DEL PROXY ---
    curl_setopt($ch, CURLOPT_PROXY, '192.168.10.250:8080'); 
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    
    if(curl_errno($ch)){
        return "Error CURL: " . curl_error($ch);
    }
    
    curl_close($ch);

    $json = json_decode($response, true);
    
    if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
        return $json['candidates'][0]['content']['parts'][0]['text'];
    } else {
        return "Error API: " . json_encode($json);
    }
}
?>