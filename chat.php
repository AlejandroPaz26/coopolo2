
<?php
// chat.php - VERSIÓN FINAL CORREGIDA (PROXY + HISTORIAL + SLOT FILLING)

require 'db.php'; 

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");

// 1. Recibir datos del Frontend
$input = json_decode(file_get_contents('php://input'), true);
$id_socio = $input['id_socio'] ?? ''; 
$preguntaUser = $input['pregunta'] ?? '';
$historial = $input['historial'] ?? []; // Recibimos el historial

// Validar entrada
if(empty($id_socio) || empty($preguntaUser)) {
    echo json_encode(["respuesta" => "Error: Faltan datos."]);
    exit;
}

// ---------------------------------------------------------
// 2. RECUPERAR DATOS DE ORACLE (LECTURA)
// ---------------------------------------------------------

// A. Obtener Nombre
$sql = "SELECT NOMBRESCOMPLETOS FROM WEBLOGIN WHERE C_SOCIO = :nsa";
$stid = oci_parse($conn, $sql);
oci_bind_by_name($stid, ":nsa", $id_socio);
oci_execute($stid);

$nombreSocio = "Socio";
if ($row = oci_fetch_array($stid, OCI_ASSOC)) {
    $nombreSocio = $row['NOMBRESCOMPLETOS']; 
}
oci_free_statement($stid);

// B. Obtener Datos Financieros
$saldoAportes = "0.00";
$deudaTotal   = "0.00";
$fondoRetiro  = "0.00";

$sqlEC = "SELECT C_APORTE, C_DEUDAAPORTE, C_FONDO FROM EC_BASE WHERE C_SOCIO = :nsa";
$stidEC = oci_parse($conn, $sqlEC);
oci_bind_by_name($stidEC, ":nsa", $id_socio);

if (@oci_execute($stidEC)) {
    if ($rowEC = oci_fetch_array($stidEC, OCI_ASSOC)) {
        $saldoAportes = number_format($rowEC['C_APORTE'], 2);
        $deudaTotal   = number_format($rowEC['C_DEUDAAPORTE'], 2);
        $fondoRetiro  = number_format($rowEC['C_FONDO'], 2);
    }
}
oci_free_statement($stidEC);

// NO CERRAMOS LA CONEXIÓN AÚN (Se necesita para guardar al final)

// ---------------------------------------------------------
// 3. PREPARAR INFORMACIÓN DE CONTEXTO
// ---------------------------------------------------------

$linkReporte = "reporte.php?nsa=" . $id_socio;

$archivoConocimiento = 'conocimiento.txt';
$textoPoliticas = file_exists($archivoConocimiento) ? file_get_contents($archivoConocimiento) : "No hay políticas cargadas.";

$infoBancos = "CÓDIGOS BANCOS: BBVA=1, Scotiabank=2, BCP=3, Nación=4, Interbank=9, BanBif=21, Pichincha=25";
$infoPrestamos = "CÓDIGOS PRÉSTAMOS: Mype=17, Vehicular=19, Hipotecario=15, Navideño=995, Auxilio=500. (Si no especifica, asume 17).";


$reglasBancos = "REGLAS DE VALIDACIÓN DE CUENTAS (Dígitos):
- CCI (Cualquier Banco): SIEMPRE son 20 dígitos.
- BCP: Cuenta de Ahorros son 13 o 14 dígitos.
- BBVA: Cuenta es de 18 dígitos.
- Interbank: Cuenta es de 13 dígitos.
- Scotiabank: Cuenta es de 10 dígitos.
- Banco de la Nación: Cuenta es de 10 u 11 dígitos.
NOTA: Ignora guiones (-) o espacios al contar.";

// ---------------------------------------------------------
// 4. CONFIGURAR LA IA (GEMINI) - PROMPT UNIFICADO
// ---------------------------------------------------------

$promptSistema = "Eres el Asistente Virtual de la Cooperativa FAP. 
Atendiendo al socio: $nombreSocio.

DATOS FINANCIEROS (Solo lectura):
- Aportes: S/ $saldoAportes | Deuda: S/ $deudaTotal | Fondo: S/ $fondoRetiro
- PDF: $linkReporte

TU OBJETIVO PRINCIPAL: Registrar una solicitud de préstamo (Slot Filling).
DATOS NECESARIOS (5):
1. Tipo ($infoPrestamos).
2. Monto.
3. Celular.
4. Correo.
5. Banco y Cuenta ($infoBancos).

REGLAS DE VALIDACIÓN BANCARIA (CRÍTICO):
$reglasBancos

INSTRUCCIONES DE FLUJO:
1. Revisa el historial.
2. Si faltan datos, pídelos uno por uno.
3. CUANDO EL USUARIO TE DE SU CUENTA:
   - Verifica si cumple la longitud según el Banco elegido (Reglas de arriba).
   - Si la longitud es INCORRECTA, responde: 'El número de cuenta para [Banco] debe tener [X] dígitos. Por favor verifícalo'.
   - NO GENERES EL JSON si la cuenta no es válida.

INSTRUCCIONES DE MEMORIA Y FLUJO:
1. Revisa el historial de la conversación.
2. NO pidas datos que el usuario ya te dio.
3. SI FALTAN DATOS: Pide SOLO EL SIGUIENTE dato que falte. ¡Pregunta UNO por UNO!
4. Si el usuario te da varios datos a la vez, procésalos y pide solo lo que falte.

MODOS DE RESPUESTA:

MODO 1: CONSULTAS GENERALES
- Si piden saldo, da los datos financieros.
- Si piden reporte, da el link: [Descargar PDF]($linkReporte).
- Dudas generales: Usa $textoPoliticas.

MODO 2: SOLICITUD DE PRÉSTAMO
- Usa las listas: $infoPrestamos y $infoBancos.
- Cuando (Y SOLO CUANDO) tengas LOS 5 DATOS COMPLETOS, genera SOLO este JSON:
```json
{
  \"accion\": \"REGISTRAR_SOLICITUD\",
  \"codigo_solicitud\": 17,
  \"monto\": 1000.00,
  \"celular\": \"999...\",
  \"correo\": \"abc@mail.com\",
  \"codigo_banco\": 4,
  \"nombre_banco\": \"Nacion\",
  \"cuenta_bancaria\": \"...\"
}

```

REGLAS:

* Si faltan datos, pídelos amablemente.
* NO inventes datos.
* NO des datos de otros socios.";

// ---------------------------------------------------------
// 5. LLAMADA A GEMINI
// ---------------------------------------------------------
$apiKey = 'AIzaSyCXGWtd4_z10v4k6t7GiHuP_D96PZlBq9w'; // <--- ¡TU API KEY!

// Solo UNA llamada, pasando el historial
$respuestaFinal = consultarGemini($apiKey, $promptSistema, $preguntaUser, $historial);

// ---------------------------------------------------------
// 6. INTERCEPTAR JSON Y GUARDAR (SLOT FILLING)
// ---------------------------------------------------------

// Buscamos si la IA nos mandó el JSON oculto (usando triple comilla invertida)
preg_match('/`json\s*(\{.*?\})\s*`/s', $respuestaFinal, $matches);
$jsonDetectado = null;

if (!empty($matches[1])) {
$jsonDetectado = json_decode($matches[1], true);
} else {
// Intento secundario por si la IA olvidó el markdown
$jsonDetectado = json_decode($respuestaFinal, true);
}

// SI ENCUENTRA EL JSON DE REGISTRO, GUARDAMOS EN ORACLE
// SI ENCUENTRA EL JSON DE REGISTRO, GUARDAMOS EN ORACLE
if ($jsonDetectado && isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'REGISTRAR_SOLICITUD') {

    // Preparar variables
    $tipoSolicitud = $jsonDetectado['codigo_solicitud'];
    $monto         = $jsonDetectado['monto'];
    $celular       = substr($jsonDetectado['celular'], 0, 18);
    $correo        = substr($jsonDetectado['correo'], 0, 100);
    $tipoBanco     = $jsonDetectado['codigo_banco'];
    $numCuenta     = substr($jsonDetectado['cuenta_bancaria'], 0, 21);
    
    // Variables por defecto
    $tipoPrestamo = 1; 
    $periodo      = date("Y");
    $estado       = '1'; 
    $usuarioSys   = 'VIRTUAL'; // Usuario que registra (Hardcodeado)

    // SQL Insert CORREGIDO: Cambiamos USUARIO por CODIGOUSUARIO
    $sqlInsert = "INSERT INTO SOLICITUDVIRTUAL (
                    ID, CIP, NOMBRECOMPLETO, NUMERODOCUMENTO, 
                    TIPOSOLICITUD, TIPOPRESTAMO, MONTOSOLICITADO, 
                    CORREO, TELEFONO, TIPOBANCO, NUMERODEPOSITO, 
                    ESTADO, FECHASOLICITUD, PERIODO, FECHAUSUARIO, CODIGOUSUARIO
                  ) VALUES (
                    (SELECT NVL(MAX(ID),0)+1 FROM SOLICITUDVIRTUAL), 
                    :cip, :nombre, :dni,
                    :tiposol, :tipoprest, :monto,
                    :correo, :telf, :tipobanco, :numcuenta,
                    :estado, SYSDATE, :periodo, SYSDATE, :usersys
                  )";

    $stmt = oci_parse($conn, $sqlInsert);

    // Asignar valores (Bindings)
    oci_bind_by_name($stmt, ":cip", $id_socio);
    oci_bind_by_name($stmt, ":nombre", $nombreSocio);
    oci_bind_by_name($stmt, ":dni", $id_socio); 
    oci_bind_by_name($stmt, ":tiposol", $tipoSolicitud);
    oci_bind_by_name($stmt, ":tipoprest", $tipoPrestamo);
    oci_bind_by_name($stmt, ":monto", $monto);
    oci_bind_by_name($stmt, ":correo", $correo);
    oci_bind_by_name($stmt, ":telf", $celular);
    oci_bind_by_name($stmt, ":tipobanco", $tipoBanco);
    oci_bind_by_name($stmt, ":numcuenta", $numCuenta);
    oci_bind_by_name($stmt, ":estado", $estado);
    oci_bind_by_name($stmt, ":periodo", $periodo);
    oci_bind_by_name($stmt, ":usersys", $usuarioSys); // Ahora va a CODIGOUSUARIO

    // Ejecutar
    if (@oci_execute($stmt)) {
        // ÉXITO
        $respuestaFinal = "✅ **¡Solicitud Registrada con Éxito!**\n\n" .
                          "Monto: S/ " . number_format($monto, 2) . "\n" .
                          "Banco: " . $jsonDetectado['nombre_banco'] . "\n" .
                          "Cuenta: $numCuenta\n\n" .
                          "Tu sectorista te contactará al $celular para confirmar.";
    } else {
        // ERROR
        $e = oci_error($stmt);
        $respuestaFinal = "❌ Error al guardar: " . $e['message'];
    }
    oci_free_statement($stmt);
}

// ---------------------------------------------------------
// 7. CIERRE FINAL Y RESPUESTA
// ---------------------------------------------------------

oci_close($conn);

// Devolver respuesta al HTML
echo json_encode(["respuesta" => $respuestaFinal]);

// ---------------------------------------------------------
// FUNCIÓN CURL (CON SOPORTE DE HISTORIAL + PROXY)
// ---------------------------------------------------------
function consultarGemini($apiKey, $sistema, $usuario, $historialPrevio) {
$url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $apiKey;


$contents = [];

// 1. Inyectamos instrucciones del sistema (Fake User)
$contents[] = [
    "role" => "user",
    "parts" => [["text" => $sistema]]
];

// 2. Inyectamos confirmación del modelo (Fake Model)
$contents[] = [
    "role" => "model",
    "parts" => [["text" => "Entendido. Procesaré la solicitud."]]
];

// 3. Añadimos historial previo (Memoria)
if (!empty($historialPrevio)) {
    foreach ($historialPrevio as $msg) {
        if (isset($msg['role']) && isset($msg['parts'][0]['text'])) {
            $contents[] = [
                "role" => $msg['role'], 
                "parts" => [["text" => $msg['parts'][0]['text']]]
            ];
        }
    }
}

// 4. Añadimos la pregunta ACTUAL
$contents[] = [
    "role" => "user",
    "parts" => [["text" => $usuario]]
];

$data = [ "contents" => $contents ];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));

// PROXY (ACTIVO PARA LA FAP)
curl_setopt($ch, CURLOPT_PROXY, '192.168.10.250:8080'); 
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$response = curl_exec($ch);

if(curl_errno($ch)){
    return "Error CURL: " . curl_error($ch);
}

curl_close($ch);

$json = json_decode($response, true);
return $json['candidates'][0]['content']['parts'][0]['text'] ?? "Error API: " . json_encode($json);



}
?>

