<?php
// chat.php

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
// 3. RECUPERAR DATOS DE ORACLE (CONSULTAS)
// ---------------------------------------------------------

// A. Obtener Nombre (Tabla WEBLOGIN)
$sql = "SELECT NOMBRESCOMPLETOS FROM WEBLOGIN WHERE C_SOCIO = :nsa";
$stid = oci_parse($conn, $sql);
oci_bind_by_name($stid, ":nsa", $id_socio);
oci_execute($stid);

$nombreSocio = "Socio";
if ($row = oci_fetch_array($stid, OCI_ASSOC)) {
    $nombreSocio = $row['NOMBRESCOMPLETOS']; 
}
oci_free_statement($stid);

// --- ¡NO CERRAMOS LA CONEXIÓN TODAVÍA! LA NECESITAMOS PARA LA SIGUIENTE TABLA ---

// B. Obtener Datos Financieros (Tabla EC_BASE)
$saldoAportes = "0.00";
$deudaTotal = "0.00";
$fondoRetiro = "0.00";

$sqlEC = "SELECT C_APORTE, C_DEUDAAPORTE, C_FONDO FROM EC_BASE WHERE C_SOCIO = :nsa";
$stidEC = oci_parse($conn, $sqlEC);
oci_bind_by_name($stidEC, ":nsa", $id_socio);

// Usamos @ para evitar errores si el socio no tiene registros en esta tabla
if (@oci_execute($stidEC)) {
    if ($rowEC = oci_fetch_array($stidEC, OCI_ASSOC)) {
        $saldoAportes = number_format($rowEC['C_APORTE'], 2);
        $deudaTotal   = number_format($rowEC['C_DEUDAAPORTE'], 2);
        $fondoRetiro  = number_format($rowEC['C_FONDO'], 2);
    }
}
oci_free_statement($stidEC);

// AHORA SÍ, CERRAMOS LA CONEXIÓN
oci_close($conn); 

// ---------------------------------------------------------
// 4. PREPARAR LINK Y CONOCIMIENTO
// ---------------------------------------------------------

// Link al PDF (Asegúrate de haber creado el archivo reporte.php)
$linkReporte = "reporte.php?nsa=" . $id_socio;

// Leer Base de Conocimiento
$archivoConocimiento = 'conocimiento.txt';
$textoPoliticas = "";
if (file_exists($archivoConocimiento)) {
    $textoPoliticas = file_get_contents($archivoConocimiento);
} else {
    $textoPoliticas = "No hay políticas cargadas actualmente.";
}

// ---------------------------------------------------------
// 5. CONFIGURAR LA IA (GEMINI)
// ---------------------------------------------------------
$apiKey = 'AIzaSyBndoIjMeTd_1dr5GLMYf99yYY9YkllIS8'; // 

// UNIFICAMOS EL PROMPT PARA QUE NO SE CONTRADIGA
$promptSistema = "Eres el Asistente Virtual de la Cooperativa FAP. 
Estás atendiendo al socio: $nombreSocio.

DATOS FINANCIEROS DEL SOCIO (Tabla EC_BASE):
- Aportes Acumulados: S/ $saldoAportes
- Deuda Actual: S/ $deudaTotal
- Fondo de Retiro: S/ $fondoRetiro

ENLACE DE DESCARGA (PDF):
- $linkReporte

BASE DE CONOCIMIENTO (POLÍTICAS):
--------------------------------------------------
$textoPoliticas
--------------------------------------------------

INSTRUCCIONES DE RESPUESTA:
1. Si el usuario pregunta por saldos o deudas, USA LOS DATOS FINANCIEROS de arriba.
2. Si el usuario pide un 'reporte', 'estado de cuenta' o 'pdf', entrégale este enlace en formato Markdown: [Descargar Estado de Cuenta]($linkReporte).
3. Si el usuario pregunta por trámites generales, usa la BASE DE CONOCIMIENTO.
4. Si falta información para un trámite (según la base de conocimiento), pide los requisitos amablemente.
5. Usa formato Markdown para los enlaces.";

// Llamada a la IA
$respuestaFinal = consultarGemini($apiKey, $promptSistema, $preguntaUser);

// Devolver respuesta
echo json_encode([
    "respuesta" => $respuestaFinal
]);


// ---------------------------------------------------------
// FUNCIÓN CURL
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
    
    curl_close($ch); // Aquí sí cerramos CURL, está bien

    $json = json_decode($response, true);
    
    if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
        return $json['candidates'][0]['content']['parts'][0]['text'];
    } else {
        return "Error API: " . json_encode($json);
    }
}
?>