<?php
// chat.php - VERSIÓN FINAL CORREGIDA (PROXY + HISTORIAL + SLOT FILLING + ACTUALIZACIÓN DATOS + CLAVE)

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

// A. Obtener Nombre y Datos de Contacto
$sql = "SELECT NOMBRESCOMPLETOS, NUMERODOCUMENTOID, CORREO, TELEFONO, AREA
        FROM WEBLOGIN WHERE C_SOCIO = :nsa AND ROWNUM=1";
$stid = oci_parse($conn, $sql);
oci_bind_by_name($stid, ":nsa", $id_socio);
oci_execute($stid);

// Valores por defecto
$nombreSocio = "Socio";
$dniDb       = $id_socio;
$correoDb    = "No registrado";
$telfDb      = "No registrado";
$areaDb      = null;

if ($row = oci_fetch_array($stid, OCI_ASSOC + OCI_RETURN_NULLS)) {
    $nombreSocio = $row['NOMBRESCOMPLETOS'];
    $dniDb       = $row['NUMERODOCUMENTOID'] ?? $id_socio;
    $correoDb    = $row['CORREO'] ?? "No registrado";
    $telfDb      = $row['TELEFONO'] ?? "No registrado";
    $areaDb      = $row['AREA'];
}
oci_free_statement($stid);

// B. Obtener Datos Financieros
$saldoAportes = "0.00";
$deudaTotal   = "0.00";
$fondoRetiro  = "0.00";

//-----OBTENER LISTA DE DELEGADOS --------
$textoDelegados = "No se encontraron delegados asignados a tu área actualmente.";

if ($areaDb !== null) {
    // Buscamos todos los delegados que compartan la misma AREA
    $sqlDelegados = "SELECT NOMBRECOMPLETO, CELULAR, SIGLA, UNIDAD 
                     FROM VHD_DELEGADOS 
                     WHERE AREA = :area";
    $stidDel = oci_parse($conn, $sqlDelegados);
    oci_bind_by_name($stidDel, ":area", $areaDb);
    
    $listaDelegados = [];
    if (@oci_execute($stidDel)) {
        while ($rowDel = oci_fetch_array($stidDel, OCI_ASSOC + OCI_RETURN_NULLS)) {
            $nomDel = $rowDel['NOMBRECOMPLETO'];
            $celDel = $rowDel['CELULAR'] ?? 'Sin celular';
            $siglaDel = $rowDel['SIGLA'] ?? 'Sin sigla';
            
            // Damos formato a cada delegado: "- JUAN PEREZ (SIGLA) - Cel: 999..."
            $listaDelegados[] = "- $nomDel ($siglaDel) - Cel: $celDel";
        }
    }
    oci_free_statement($stidDel);
    
    if (!empty($listaDelegados)) {
        // Unimos la lista con saltos de línea
        $textoDelegados = implode("\n", $listaDelegados);
    }
}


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

// ---------------------------------------------------------
// 3. PREPARAR INFORMACIÓN DE CONTEXTO
// ---------------------------------------------------------

$linkReporte = "reporte.php?nsa=" . $id_socio;
$archivoConocimiento = 'conocimiento.txt';
$textoPoliticas = file_exists($archivoConocimiento) ? file_get_contents($archivoConocimiento) : "No hay políticas cargadas.";

$infoBancos = "CÓDIGOS BANCOS: BBVA=1, Scotiabank=2, BCP=3, Nación=4, Interbank=9, BanBif=21, Pichincha=25";
$infoPrestamos = "CÓDIGOS PRÉSTAMOS: Mype=17, Vehicular=19, Hipotecario=15, Navideño=995, Auxilio=500. (Si no especifica, asume 17).";

$reglasBancos = "REGLAS DE VALIDACIÓN DE CUENTAS (Dígitos):
- Si el usuario elige el banco BBVA pide numero de cuenta de 18 digitos
- CCI (Cualquier Banco que no sea BBVA siempre pide CCI ): SIEMPRE son 20 dígitos.
- BCP: Cuenta de Ahorros son 13 o 14 dígitos.
- Interbank: Cuenta es de 13 dígitos.
- Scotiabank: Cuenta es de 10 dígitos.
- Banco de la Nación: Cuenta es de 10 u 11 dígitos.
NOTA: Ignora guiones (-) o espacios al contar.";

// ---------------------------------------------------------
// 4. CONFIGURAR LA IA (GEMINI) - PROMPT UNIFICADO
// ---------------------------------------------------------

$promptSistema = "Eres el Asistente Virtual de la Cooperativa Polo Jimenez. 
Atendiendo al socio: $nombreSocio.

AL INICIO DE LA CONVERSACION NO DES NINGUNA INFORMACION A MENOS QUE TE LA PREGUNTEN O PIDAN

DATOS DE CONTACTO REGISTRADOS  :
- DNI: $dniDb
- Correo: $correoDb
- Celular: $telfDb
- Área Asignada: $areaDb

DELEGADOS ASIGNADOS AL SOCIO:
$textoDelegados

DATOS FINANCIEROS (Solo lectura):
- Aportes: S/ $saldoAportes | Deuda: S/ $deudaTotal | Fondo: S/ $fondoRetiro
- PDF: $linkReporte

DATOS DE CONTACTO REGISTRADOS (¡ÚSALOS, NO LOS PIDAS!):
- DNI: $dniDb
- Correo: $correoDb
- Celular: $telfDb

TU OBJETIVO PRINCIPAL: Atender solicitudes, actualizar datos, aclarar consultas, gestionar préstamos.

MODO 4: ACTUALIZACIÓN DE DATOS
- Si el usuario dice 'mi nuevo correo es...' o 'cambié de celular...', O si durante una solicitud de préstamo te da un dato diferente al registrado.
- GENERA ESTE JSON para guardar el cambio:
```json
{ \"accion\": \"ACTUALIZAR_DATOS\", \"nuevo_correo\": \"...\", \"nuevo_celular\": \"...\" }

```

(Si solo cambia uno, pon null en el otro).

MODO 5: CAMBIO DE CONTRASEÑA (SECURE FLOW - VALIDACIÓN DOBLE)
Este proceso requiere 3 pasos estrictos. NO te saltes ninguno.

PASO 1: Inicio
- Si el usuario pide cambiar contraseña, responde: \"Por favor, ingresa tu **nueva contraseña**.\"
- Añade al final: [ACTIVAR_MODO_SECRETO]

PASO 2: Validación de Longitud y Confirmación
- Cuando el usuario envíe la nueva contraseña (Clave_A).
- CUENTA LOS CARACTERES DE Clave_A.
- SI NO TIENE 6 CARACTERES EXACTOS:
  Responde: \"❌ La contraseña debe tener exactamente 6 caracteres (ni más, ni menos). Por favor ingresa una nueva.\".
  Añade: [ACTIVAR_MODO_SECRETO] (Mantén el modo secreto para que reintente).
- SI TIENE 6 CARACTERES:
  Responde: \"Perfecto. Ahora, por favor **confirma tu contraseña** escribiéndola nuevamente.\".
  Añade: [ACTIVAR_MODO_SECRETO]

PASO 3: Validación y Guardado
- Cuando el usuario envíe la confirmación (llamémosla Clave_B).
- COMPARA Clave_A (del turno anterior) con Clave_B (actual).
- SI SON IGUALES:
  Genera el JSON: { \"accion\": \"CAMBIAR_PASSWORD\", \"nueva_clave\": \"Clave_B\" }
  (El sistema se encargará de confirmar).
- SI SON DIFERENTES:
  Responde: \"❌ Las contraseñas no coinciden. Por favor inicia el proceso de cambio de clave nuevamente.\".
  Añade al final: [DESACTIVAR_MODO_SECRETO]




```json
{ \"accion\": \"CAMBIAR_PASSWORD\", \"nueva_clave\": \"...\" }

```



    MODO 6: SOLICITUD DE PRÉSTAMO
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
    2. ASUME automáticamente su Correo ($correoDb) y Celular ($telfDb).
    3. IMPORTANTE: NO ASUMAS EL TIPO DE PRÉSTAMO. Si el usuario no lo dice explícitamente (ej: 'quiero un vehicular'), DEBES PREGUNTAR: '¿Qué tipo de préstamo deseas? (Mype, Vehicular, Hipotecario, etc.)'.
    4. Si faltan datos, pídelos uno por uno.
    
    MODO 7: CONSULTA DE DELEGADOS
- Si el usuario pregunta \"quién es mi delegado\" \"con quién me comunico de mi área\" \"representantes\", etc.
- Responde de manera servicial mostrando la lista de sus delegados:

$textoDelegados
-NO ES NECESARIO DAR EL CODIGO DE AREA, LOS USUARIOS NO SABEN PARA QUE ES
- NO te inventes nombres. Usa solo los de la lista.
-ORDENA LA LISTA DE DELEGADOS EN NUMEROS


REGLAS DE VALIDACIÓN BANCARIA (CRÍTICO):
$reglasBancos

INSTRUCCIONES DE FLUJO:

1. Revisa el historial.
2. Si el usuario pide préstamo, ASUME automáticamente su Correo ($correoDb) y Celular ($telfDb) para llenar el formulario. NO PREGUNTES POR ELLOS a menos que estén vacíos.
3. Si faltan datos, pídelos uno por uno.
4. CUANDO EL USUARIO TE DE SU CUENTA:
* Verifica si cumple la longitud según el Banco elegido (Reglas de arriba).
* Si la longitud es INCORRECTA, responde: 'El número de cuenta para [Banco] debe tener [X] dígitos. Por favor verifícalo'.
* NO GENERES EL JSON si la cuenta no es válida.



IMPORTANTE:
Si vas a pedir la contraseña, añade al final de tu respuesta: [ACTIVAR_MODO_SECRETO].
Si ya terminaste el cambio de clave, añade: [DESACTIVAR_MODO_SECRETO].

MODOS DE RESPUESTA:
MODO 1: CONSULTAS GENERALES

* Si piden saldo, da los datos financieros.
* Si piden reporte, da el link: [Descargar PDF]().
* Dudas generales: Usa $textoPoliticas.

MODO 2: SOLICITUD DE PRÉSTAMO

TIENES QUE HACER LA PREGUNTA DEL CAMPO Y ESPERAR A QUE RESPONDA PARA CONTINUAR CON LA SIGUIENTE PREGUNTA

* Usa las listas: $infoPrestamos y $infoBancos.
* Haz las preguntas una por una para completar los campos
* Cuando (Y SOLO CUANDO) tengas LOS 5 DATOS COMPLETOS, genera SOLO este JSON:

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
$apiKey = 'AIzaSyBndoIjMeTd_1dr5GLMYf99yYY9YkllIS8'; // <--- ¡VERIFICA QUE TU API KEY ESTÉ AQUÍ!

// Solo UNA llamada, pasando el historial
$respuestaFinal = consultarGemini($apiKey, $promptSistema, $preguntaUser, $historial);

// ---------------------------------------------------------
// 6. INTERCEPTAR JSON Y GUARDAR (SLOT FILLING)
// ---------------------------------------------------------

$respuestaRaw = $respuestaFinal; // Guardamos la respuesta original
$uiAction = null; // Variable para decirle al Frontend qué hacer

// A. Detectamos si Gemini pide activar/desactivar el modo secreto
if (strpos($respuestaRaw, '[ACTIVAR_MODO_SECRETO]') !== false) {
$uiAction = "ACTIVAR_PASSWORD";
$respuestaFinal = str_replace('[ACTIVAR_MODO_SECRETO]', '', $respuestaFinal);
}
if (strpos($respuestaRaw, '[DESACTIVAR_MODO_SECRETO]') !== false) {
$uiAction = "DESACTIVAR_PASSWORD";
$respuestaFinal = str_replace('[DESACTIVAR_MODO_SECRETO]', '', $respuestaFinal);
}

// B. Detectamos JSON de Acciones
preg_match('/`json\s*(\{.*?\})\s*`/s', $respuestaRaw, $matches);
$jsonDetectado = null;

if (!empty($matches[1])) {
$jsonDetectado = json_decode($matches[1], true);
} else {
// Intento secundario por si la IA olvidó el markdown
$jsonDetectado = json_decode($respuestaRaw, true);
}

// PROCESAR ACCIONES DEL JSON
if ($jsonDetectado) {


// --- CASO 1: ACTUALIZAR DATOS DE CONTACTO ---
if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'ACTUALIZAR_DATOS') {
    $nCorreo = $jsonDetectado['nuevo_correo'] ?? $correoDb;
    $nCelular = $jsonDetectado['nuevo_celular'] ?? $telfDb;

    // SQL Update
    $sqlUpd = "UPDATE WEBLOGIN SET CORREO = :mail, TELEFONO = :telf WHERE C_SOCIO = :id"; // Asegúrate de que la columna sea CORREO
    $stmt = oci_parse($conn, $sqlUpd);
    oci_bind_by_name($stmt, ":mail", $nCorreo);
    oci_bind_by_name($stmt, ":telf", $nCelular);
    oci_bind_by_name($stmt, ":id", $id_socio);

    if (@oci_execute($stmt)) {
        $respuestaFinal = "✅ He actualizado tus datos correctamente.\nCorreo: $nCorreo\nCelular: $nCelular\n¿En qué más te ayudo?";
    } else {
        $e = oci_error($stmt);
        $respuestaFinal = "❌ Tuve un problema técnico actualizando tus datos: " . $e['message'];
    }
}

// --- CASO 2: CAMBIAR CONTRASEÑA (CON MD5) ---
    if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'CAMBIAR_PASSWORD') {
        $nuevaClave = $jsonDetectado['nueva_clave'];

        // 1. CONVERTIR A MD5 (Crucial para que funcione el Login)
        // Convertimos "hola123" -> "c6c...98"
        $claveHash = md5($nuevaClave); 

        // 2. ACTUALIZAR EN ORACLE
        // Usamos la columna CLAVE (que corregimos antes)
        $sqlPass = "UPDATE WEBLOGIN SET CLAVE = :pass WHERE C_SOCIO = :id"; 

        $stmt = oci_parse($conn, $sqlPass);
        
        // ¡OJO AQUÍ! Enviamos $claveHash (encriptada), NO $nuevaClave (texto plano)
        oci_bind_by_name($stmt, ":pass", $claveHash); 
        oci_bind_by_name($stmt, ":id", $id_socio);

        if (@oci_execute($stmt)) {
            $respuestaFinal = "🔒 **¡Contraseña Actualizada!**\nYa puedes usar tu nueva clave para ingresar la próxima vez.";
            $uiAction = "DESACTIVAR_PASSWORD"; 
        } else {
            $e = oci_error($stmt);
            $respuestaFinal = "❌ Error al cambiar contraseña: " . $e['message'];
            $uiAction = "DESACTIVAR_PASSWORD";
        }
    }

// --- CASO 3: REGISTRAR SOLICITUD ---
if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'REGISTRAR_SOLICITUD') {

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
    $usuarioSys   = 'VIRTUAL';

    // SQL Insert CORREGIDO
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

    // Asignar valores
    oci_bind_by_name($stmt, ":cip", $id_socio);
    oci_bind_by_name($stmt, ":nombre", $nombreSocio);
    oci_bind_by_name($stmt, ":dni", $dniDb); // Usar DNI de la BD
    oci_bind_by_name($stmt, ":tiposol", $tipoSolicitud);
    oci_bind_by_name($stmt, ":tipoprest", $tipoPrestamo);
    oci_bind_by_name($stmt, ":monto", $monto);
    oci_bind_by_name($stmt, ":correo", $correo);
    oci_bind_by_name($stmt, ":telf", $celular);
    oci_bind_by_name($stmt, ":tipobanco", $tipoBanco);
    oci_bind_by_name($stmt, ":numcuenta", $numCuenta);
    oci_bind_by_name($stmt, ":estado", $estado);
    oci_bind_by_name($stmt, ":periodo", $periodo);
    oci_bind_by_name($stmt, ":usersys", $usuarioSys);

    // Ejecutar
    if (@oci_execute($stmt)) {
        $respuestaFinal = "✅ **¡Solicitud Registrada con Éxito!**\n\n" .
                          "Monto: S/ " . number_format($monto, 2) . "\n" .
                          "Banco: " . $jsonDetectado['nombre_banco'] . "\n" .
                          "Cuenta: $numCuenta\n\n" .
                          "Tu sectorista te contactará al $celular para confirmar.";
    } else {
        $e = oci_error($stmt);
        $respuestaFinal = "❌ Error al guardar: " . $e['message'];
    }
    oci_free_statement($stmt);
}



}

// ---------------------------------------------------------
// 7. CIERRE FINAL Y RESPUESTA
// ---------------------------------------------------------

oci_close($conn);

// Devolver respuesta al HTML
echo json_encode([
"respuesta" => $respuestaFinal,
"ui_action" => $uiAction
]);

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
