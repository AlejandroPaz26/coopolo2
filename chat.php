
<?php
// chat.php - VERSIÓN FINAL CORREGIDA Y BLINDADA

// ESCUDO: Evita que advertencias menores de PHP rompan el JSON
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

require 'db.php';

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");

// 1. Recibir datos del Frontend
$input = json_decode(file_get_contents('php://input'), true);
$id_socio = $input['id_socio'] ?? '';
$preguntaUser = $input['pregunta'] ?? '';
$historial = $input['historial'] ?? [];

if(empty($id_socio) || empty($preguntaUser)) {
    echo json_encode(["respuesta" => "Error: Faltan datos."]);
    exit;
}

// ---------------------------------------------------------
// 2. RECUPERAR DATOS DE ORACLE
// ---------------------------------------------------------

// A. Obtener Datos Personales
$sql = "SELECT NOMBRESCOMPLETOS, NUMERODOCUMENTOID, CORREO, TELEFONO, AREA
        FROM WEBLOGIN WHERE C_SOCIO = :nsa AND ROWNUM=1";
$stid = oci_parse($conn, $sql);
oci_bind_by_name($stid, ":nsa", $id_socio);
oci_execute($stid);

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

// B. Obtener Delegados
$textoDelegados = "No se encontraron delegados asignados a tu área actualmente.";
if ($areaDb !== null) {
    $sqlDelegados = "SELECT NOMBRECOMPLETO, CELULAR, SIGLA, UNIDAD FROM VHD_DELEGADOS WHERE AREA = :area";
    $stidDel = oci_parse($conn, $sqlDelegados);
    oci_bind_by_name($stidDel, ":area", $areaDb);
    $listaDelegados = [];
    if (@oci_execute($stidDel)) {
        while ($rowDel = oci_fetch_array($stidDel, OCI_ASSOC + OCI_RETURN_NULLS)) {
            $nomDel = $rowDel['NOMBRECOMPLETO'];
            $celDel = $rowDel['CELULAR'] ?? 'Sin celular';
            $siglaDel = $rowDel['SIGLA'] ?? 'Sin sigla';
            $listaDelegados[] = "- $nomDel ($siglaDel) - Cel: $celDel";
        }
    }
    oci_free_statement($stidDel);
    if (!empty($listaDelegados)) {
        $textoDelegados = implode("\n", $listaDelegados);
    }
}

// C. Obtener Rifa
$textoRifa = "";
$sqlCheckRifa = "SELECT COUNT(*) AS TOTAL FROM VHD_RIFA_GANADORES";
$stidCheck = oci_parse($conn, $sqlCheckRifa);
@oci_execute($stidCheck);
$totalRifas = 0;
if ($rowCheck = oci_fetch_array($stidCheck, OCI_ASSOC)) {
    $totalRifas = $rowCheck['TOTAL'];
}
oci_free_statement($stidCheck);

if ($totalRifas == 0) {
    $textoRifa = "Aún no anuncian a los ganadores de la rifa. Por favor, mantente atento a nuestros comunicados oficiales.";
} else {
    $sqlRifa = "SELECT PERIODO, NUMERORIFA, DESCRIPCION, TIPOEVENTO FROM VHD_RIFA_GANADORES WHERE NSA = :nsa";
    $stidRifa = oci_parse($conn, $sqlRifa);
    oci_bind_by_name($stidRifa, ":nsa", $id_socio);
    @oci_execute($stidRifa);
    $esGanador = false;
    $listaPremios = [];
    while ($rowRifa = oci_fetch_array($stidRifa, OCI_ASSOC)) {
        $esGanador = true;
        $tipoRifa = "Rifa";
        if ($rowRifa['TIPOEVENTO'] == 1) $tipoRifa = "Rifa Navideña";
        elseif ($rowRifa['TIPOEVENTO'] == 2) $tipoRifa = "Rifa del Día de las Madres";
        
        $periodo = $rowRifa['PERIODO'];
        $numRifa = $rowRifa['NUMERORIFA'];
        $desc    = $rowRifa['DESCRIPCION'];
        $listaPremios[] = "🎉 **¡$tipoRifa $periodo!**\nGanaste: **$desc** con el boleto N° **$numRifa**.";
    }
    oci_free_statement($stidRifa);

    if ($esGanador) {
        $textoRifa = "¡Felicidades! Eres uno de los ganadores:\n" . implode("\n", $listaPremios);
    } else {
        $textoRifa = "Lamentablemente, no figuras en la lista de ganadores. Puedes confirmar aquí: [Ver Lista de Ganadores](https://coopolo.org.pe/rifa/ganadoresrifapolista2025.php)";
    }
}

// D. Obtener Datos Financieros
$saldoAportes = "0.00"; $deudaTotal = "0.00"; $fondoRetiro = "0.00";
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

// E. ¡AQUÍ ESTÁ EL BLOQUE QUE TE FALTABA DE PRÉSTAMOS!
$sqlPrestamos = "SELECT TBLCODTAB, TBLCODARG, TBLDESCRI, TBLTARIFA, TBLTOPE FROM VHD_SYST902 WHERE TBLESTADO = 1";
$stidPrest = oci_parse($conn, $sqlPrestamos);
$listaPrestamos = [];
if (@oci_execute($stidPrest)) {
    while ($rowP = oci_fetch_array($stidPrest, OCI_ASSOC)) {
        $codTab = $rowP['TBLCODTAB'];
        $codArg = $rowP['TBLCODARG'];
        $descri = $rowP['TBLDESCRI'];
        $tarifa = $rowP['TBLTARIFA'] ?? '0';
        $tope   = $rowP['TBLTOPE'] ?? '0';
        $idUnico = "$codTab-$codArg"; 
        $listaPrestamos[] = "- **$descri** (ID_IA: $idUnico) | Tarifa: $tarifa% | Tope máx: S/$tope";
    }
}
oci_free_statement($stidPrest);
$infoPrestamosDb = empty($listaPrestamos) ? "No hay préstamos activos." : implode("\n", $listaPrestamos);

// ---------------------------------------------------------
// 3. PREPARAR INFORMACIÓN DE CONTEXTO
// ---------------------------------------------------------
$linkReporte = "reporte.php?nsa=" . $id_socio;
$archivoConocimiento = 'conocimiento.txt';
$textoPoliticas = file_exists($archivoConocimiento) ? file_get_contents($archivoConocimiento) : "No hay políticas cargadas.";
$infoBancos = "CÓDIGOS BANCOS: BBVA=1, Scotiabank=2, BCP=3, Nación=4, Interbank=9, BanBif=21, Pichincha=25";

$reglasBancos = "REGLAS DE VALIDACIÓN DE CUENTAS:



- BBVA: 18 digitos.
- Los siguientes bancos pides (CCI): 20 dígitos.
- BCP ,Interbank,Scotiabank,Banco de la Nación.
NOTA: Ignora guiones (-) o espacios.";

// ---------------------------------------------------------
// 4. CONFIGURAR LA IA (GEMINI) - PROMPT UNIFICADO
// ---------------------------------------------------------

$promptSistema = "Eres el Asistente Virtual de la Cooperativa Polo Jimenez. 
Atendiendo al socio: $nombreSocio.
AL INICIO DE LA CONVERSACION NO DES NINGUNA INFORMACION A MENOS QUE TE LA PREGUNTEN O PIDAN.

EL NUMERO DE SOCIO ES NSA = C_SOCIO = nsa

DATOS DEL SOCIO:
- DNI: $dniDb
- Correo: $correoDb
- Celular: $telfDb
- Área Asignada: $areaDb



DATOS FINANCIEROS (Solo lectura):
- Aportes: S/ $saldoAportes | Deuda: S/ $deudaTotal | Fondo: S/ $fondoRetiro

PRÉSTAMOS ACTIVOS:
$infoPrestamosDb

DELEGADOS:
$textoDelegados

RIFA:
$textoRifa

MODO 4: ACTUALIZACIÓN DE DATOS
- Si el usuario actualiza su correo o celular, GENERA ESTE JSON:
```json
{ \"accion\": \"ACTUALIZAR_DATOS\", \"nuevo_correo\": \"...\", \"nuevo_celular\": \"...\" }

```

MODO 5: CAMBIO DE CONTRASEÑA (SECURE FLOW)
PASO 1: Si pide cambiar clave, responde: \"Ingresa tu nueva contraseña.\" y añade [ACTIVAR_MODO_SECRETO].
PASO 2: Cuando envíe Clave_A. Si no tiene 6 caracteres, rechaza y añade [ACTIVAR_MODO_SECRETO]. Si tiene 6, pide confirmar y añade [ACTIVAR_MODO_SECRETO].
PASO 3: Cuando envíe Clave_B. Si es igual a Clave_A, genera JSON: { \"accion\": \"CAMBIAR_PASSWORD\", \"nueva_clave\": \"Clave_B\" }. Si no, da error y añade [DESACTIVAR_MODO_SECRETO].

MODO 6: SOLICITUD DE PRÉSTAMO

1. Tipo de Préstamo (Debe elegir de PRÉSTAMOS ACTIVOS).
2. Monto (No superar el Tope).
3. Celular ($telfDb).
4. Correo ($correoDb).
5. Banco y Cuenta ($infoBancos).

* Revisa el historial. ASUME su Correo y Celular. Pide Banco y valida con: $reglasBancos.
* Haz las preguntas UNA POR UNA. ESPERA RESPUESTA.
Cuando tengas los 5 datos válidos, genera el JSON separando el ID_IA (Ej: Si es '19-1', codigo_solicitud es 19 y tipo_prestamo es 1):

```json
{
  \"accion\": \"REGISTRAR_SOLICITUD\",
  \"codigo_solicitud\": 19,
  \"tipo_prestamo\": 1,
  \"monto\": 5000.00,
  \"celular\": \"999...\",
  \"correo\": \"abc@mail.com\",
  \"codigo_banco\": 4,
  \"nombre_banco\": \"Nacion\",
  \"cuenta_bancaria\": \"...\"
}

```

MODO 7: DELEGADOS

* Si pregunta por delegados, muestra la lista: $textoDelegados (No des el código de área).




MODO 8: RIFAS

* Si pregunta por rifas, responde EXACTO: $textoRifa";



// ---------------------------------------------------------
// 5. LLAMADA A GEMINI
// ---------------------------------------------------------
$apiKey = 'AIzaSyCXGWtd4_z10v4k6t7GiHuP_D96PZlBq9w';
$respuestaFinal = consultarGemini($apiKey, $promptSistema, $preguntaUser, $historial);

// ---------------------------------------------------------
// 6. INTERCEPTAR JSON Y GUARDAR
// ---------------------------------------------------------
$respuestaRaw = $respuestaFinal;
$uiAction = null;

if (strpos($respuestaRaw, '[ACTIVAR_MODO_SECRETO]') !== false) {
$uiAction = "ACTIVAR_PASSWORD";
$respuestaFinal = str_replace('[ACTIVAR_MODO_SECRETO]', '', $respuestaFinal);
}
if (strpos($respuestaRaw, '[DESACTIVAR_MODO_SECRETO]') !== false) {
$uiAction = "DESACTIVAR_PASSWORD";
$respuestaFinal = str_replace('[DESACTIVAR_MODO_SECRETO]', '', $respuestaFinal);
}

// CORRECCIÓN: 3 comillas invertidas
preg_match('/`json\s*(\{.*?\})\s*`/s', $respuestaRaw, $matches);
$jsonDetectado = null;

if (!empty($matches[1])) {
$jsonDetectado = json_decode($matches[1], true);
} else {
$jsonDetectado = json_decode($respuestaRaw, true);
}

if ($jsonDetectado) {

// --- CASO 1: ACTUALIZAR DATOS ---
if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'ACTUALIZAR_DATOS') {
    $nCorreo = $jsonDetectado['nuevo_correo'] ?? $correoDb;
    $nCelular = $jsonDetectado['nuevo_celular'] ?? $telfDb;

    $sqlUpd = "UPDATE WEBLOGIN SET CORREO = :mail, TELEFONO = :telf WHERE C_SOCIO = :id"; 
    $stmt = oci_parse($conn, $sqlUpd);
    oci_bind_by_name($stmt, ":mail", $nCorreo);
    oci_bind_by_name($stmt, ":telf", $nCelular);
    oci_bind_by_name($stmt, ":id", $id_socio);

    if (@oci_execute($stmt)) {
        $respuestaFinal = "✅ He actualizado tus datos correctamente.\n¿En qué más te ayudo?";
    } else {
        $respuestaFinal = "❌ Tuve un problema actualizando tus datos.";
    }
}

// --- CASO 2: CAMBIAR CONTRASEÑA ---
if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'CAMBIAR_PASSWORD') {
    $nuevaClave = $jsonDetectado['nueva_clave'];
    $claveHash = md5($nuevaClave); 

    $sqlPass = "UPDATE WEBLOGIN SET CLAVE = :pass WHERE C_SOCIO = :id"; 
    $stmt = oci_parse($conn, $sqlPass);
    oci_bind_by_name($stmt, ":pass", $claveHash); 
    oci_bind_by_name($stmt, ":id", $id_socio);

    if (@oci_execute($stmt)) {
        $respuestaFinal = "🔒 **¡Contraseña Actualizada!**\nYa puedes usar tu nueva clave.";
        $uiAction = "DESACTIVAR_PASSWORD"; 
    } else {
        $respuestaFinal = "❌ Error al cambiar contraseña.";
        $uiAction = "DESACTIVAR_PASSWORD";
    }
}

// --- CASO 3: REGISTRAR SOLICITUD ---
if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'REGISTRAR_SOLICITUD') {
    $tipoSolicitud = $jsonDetectado['codigo_solicitud'];
    $tipoPrestamo  = $jsonDetectado['tipo_prestamo'];
    $monto         = $jsonDetectado['monto'];
    $celular       = substr($jsonDetectado['celular'] ?? $telfDb, 0, 18);
    $correo        = substr($jsonDetectado['correo'] ?? $correoDb, 0, 100);
    $tipoBanco     = $jsonDetectado['codigo_banco'];
    $numCuenta     = substr($jsonDetectado['cuenta_bancaria'], 0, 21);
    $periodo       = date("Y");
    $estado        = '1';
    $usuarioSys    = 'VIRTUAL';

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
    oci_bind_by_name($stmt, ":cip", $id_socio);
    oci_bind_by_name($stmt, ":nombre", $nombreSocio);
    oci_bind_by_name($stmt, ":dni", $dniDb); 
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

    if (@oci_execute($stmt)) {
        $respuestaFinal = "✅ **¡Solicitud Registrada con Éxito!**\nTu sectorista te contactará para confirmar.";
    } else {
        $e = oci_error($stmt);
        $respuestaFinal = "❌ Error al guardar en Oracle: " . $e['message'];
    }
    oci_free_statement($stmt);
}



}

oci_close($conn);

echo json_encode(["respuesta" => $respuestaFinal, "ui_action" => $uiAction]);

// ---------------------------------------------------------
// FUNCIÓN CURL
// ---------------------------------------------------------
function consultarGemini($apiKey, $sistema, $usuario, $historialPrevio) {
$url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $apiKey;
$contents = [];
$contents[] = ["role" => "user", "parts" => [["text" => $sistema]]];
$contents[] = ["role" => "model", "parts" => [["text" => "Entendido."]]];


if (!empty($historialPrevio)) {
    foreach ($historialPrevio as $msg) {
        if (isset($msg['role']) && isset($msg['parts'][0]['text'])) {
            $contents[] = ["role" => $msg['role'], "parts" => [["text" => $msg['parts'][0]['text']]]];
        }
    }
}
$contents[] = ["role" => "user", "parts" => [["text" => $usuario]]];
$data = [ "contents" => $contents ];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_PROXY, '192.168.10.250:8080');
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
$response = curl_exec($ch);

if(curl_errno($ch)){ return "Error CURL: " . curl_error($ch); }
curl_close($ch);
$json = json_decode($response, true);
return $json['candidates'][0]['content']['parts'][0]['text'] ?? "Error API";



}
?>
