<?php
// chat.php - VERSIÓN FINAL: REGLAS ESTRICTAS Y ULTRA-VELOCIDAD

error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);
require 'db.php';

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");

$input = json_decode(file_get_contents('php://input'), true);
$id_socio = $input['id_socio'] ?? '';
$preguntaUser = $input['pregunta'] ?? '';
$historial = $input['historial'] ?? [];

if (empty($id_socio) || empty($preguntaUser)) {
    echo json_encode(["respuesta" => "Error: Faltan datos."]);
    exit;
}

// ---------------------------------------------------------
// 1. RECUPERAR DATOS DE ORACLE 
// ---------------------------------------------------------
$sqlSocioInfo = "SELECT 
                    w.NOMBRESCOMPLETOS, w.NUMERODOCUMENTOID, w.CORREO, w.TELEFONO, w.AREA,
                    (SELECT d.UNIDAD FROM SISGODBA.VHD_DELEGADOS d WHERE d.AREA = w.AREA AND ROWNUM = 1) AS UNIDAD_ASIGNADA,
                    NVL(e.C_APORTE, 0) AS APORTE, NVL(e.C_DEUDAAPORTE, 0) AS DEUDA, NVL(e.C_FONDO, 0) AS FONDO
                 FROM WEBLOGIN w
                 LEFT JOIN EC_BASE e ON w.C_SOCIO = e.C_SOCIO
                 WHERE w.C_SOCIO = :nsa AND ROWNUM = 1";

$stidInfo = oci_parse($conn, $sqlSocioInfo);
oci_bind_by_name($stidInfo, ":nsa", $id_socio);
oci_execute($stidInfo);

$nombreSocio = "Socio";
$dniDb = $id_socio;
$correoDb = "No registrado";
$telfDb = "No registrado";
$saldoAportes = "0.00";
$deudaTotal = "0.00";
$fondoRetiro = "0.00";
$unidadDb = 'DESCONOCIDA';

if ($rowInfo = oci_fetch_array($stidInfo, OCI_ASSOC + OCI_RETURN_NULLS)) {
    $nombreSocio = $rowInfo['NOMBRESCOMPLETOS'];
    $dniDb       = $rowInfo['NUMERODOCUMENTOID'] ?? $id_socio;
    $correoDb    = $rowInfo['CORREO'] ?? "No registrado";
    $telfDb      = $rowInfo['TELEFONO'] ?? "No registrado";
    $unidadDb    = $rowInfo['UNIDAD_ASIGNADA'] ?? 'DESCONOCIDA';
    $saldoAportes = number_format((float)$rowInfo['APORTE'], 2, '.', '');
    $deudaTotal  = number_format((float)$rowInfo['DEUDA'], 2, '.', '');
    $fondoRetiro = number_format((float)$rowInfo['FONDO'], 2, '.', '');
}
oci_free_statement($stidInfo);

// ---------------------------------------------------------
// 2. MEMORIA A CORTO PLAZO (LAZY LOADING)
// ---------------------------------------------------------
$textoDelegados = "";
$reglaDelegados = "";
$textoRifa = "";
$reglaRifa = "";
$infoPrestamosDb = "";
$infoBancos = "";
$infoMisPrestamosDb = "";
$reglasBancos = "";
$reglaPrestamos = "";
$reglaPrevision = "";

$preguntaUserMin = strtolower($preguntaUser);
$textosRecientes = [$preguntaUserMin];
$numMensajes = count($historial);
$limite = max(0, $numMensajes - 3);

for ($i = $numMensajes - 1; $i >= $limite; $i--) {
    if (isset($historial[$i]['parts'][0]['text'])) {
        $textosRecientes[] = strtolower($historial[$i]['parts'][0]['text']);
    }
}
$contextoConversacion = implode(" ", $textosRecientes);

// --- BLOQUE 1: DELEGADOS ---
function obtenerDelegadoSocio($conn, $nsa)
{
    $sql = "SELECT D.NOMBRES, D.TELEFONO, D.CORREO, D.UNIDADES FROM SISGODBA.WEBLOGIN W JOIN SISGODBA.VHD_DELEGADOS_WEB D ON W.AREA = D.AREA WHERE W.C_SOCIO = :c_socio";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ":c_socio", $nsa);
    oci_execute($stmt);
    $delegados = [];
    while ($row = oci_fetch_assoc($stmt)) {
        $delegados[] = "- Nombre: {$row['NOMBRES']}\n  Representa a: {$row['UNIDADES']}\n  Celular: " . ($row['TELEFONO'] ?? 'No registrado') . "\n  Correo: " . ($row['CORREO'] ?? 'No registrado');
    }
    oci_free_statement($stmt);
    return empty($delegados) ? "Actualmente no tienes un delegado asignado." : "Información de tu Delegado:\n" . implode("\n\n", $delegados);
}

if (preg_match('/delegado|representante|encargado/i', $preguntaUserMin)) {
    $infoDelegado = obtenerDelegadoSocio($conn, $id_socio);
    $reglaDelegados = "MODO 12 (DELEGADOS):\nResponde EXACTAMENTE con esta información:\n" . $infoDelegado;
}

// --- BLOQUE 2: RIFAS ---
if (preg_match('/rifa|sorteo|gane|premio|madre|navidad/i', $contextoConversacion)) {
    $sqlRifa = "SELECT PERIODO, NUMERORIFA, DESCRIPCION, TIPOEVENTO FROM VHD_RIFA_GANADORES WHERE NSA = :nsa";
    $stidRifa = oci_parse($conn, $sqlRifa);
    oci_bind_by_name($stidRifa, ":nsa", $id_socio);
    @oci_execute($stidRifa);
    $listaPremios = [];
    while ($rowRifa = oci_fetch_array($stidRifa, OCI_ASSOC)) {
        $tipoRifa = ($rowRifa['TIPOEVENTO'] == 1) ? "Rifa Navideña" : (($rowRifa['TIPOEVENTO'] == 2) ? "Rifa Día de las Madres" : "Rifa");
        $listaPremios[] = "🎉 **¡{$tipoRifa} {$rowRifa['PERIODO']}!**\nGanaste: **{$rowRifa['DESCRIPCION']}** (Boleto N° **{$rowRifa['NUMERORIFA']}**).";
    }
    oci_free_statement($stidRifa);
    $textoRifa = empty($listaPremios) ? "Lamentablemente, no figuras en la lista de ganadores. Revisa en: https://coopolo.org.pe/rifa/ganadoresrifapolista2025.php" : "¡Felicidades! Eres ganador:\n" . implode("\n", $listaPremios);
    $reglaRifa = "MODO 8: RIFAS\nResponde EXACTO: $textoRifa";
}

// --- BLOQUE 3 Y 4: PRÉSTAMOS, BANCOS Y PREVISIÓN SOCIAL ---
if (preg_match('/prestamo|préstamo|credito|crédito|cronograma|simular|simulacion|amortizacion|reprogramar|auxilio|funerario|falleci|muerto|muerte|prevision|previsión|sepelio|hijo|hijos|padre|padres|conyuge|cónyuge/i', $contextoConversacion)) {

    // Bancos
    $sqlBancos = "SELECT TBLCODARG, TBLDESCRI FROM syst900 WHERE tblcodtab = 39 AND tblcodarg NOT IN (-1, 0) AND tblestado = 1";
    $stidBancos = oci_parse($conn, $sqlBancos);
    $listaSocioB = "BANCOS DISPONIBLES:\n";
    $diccionarioB = "DICCIONARIO BANCOS (SOLO PARA JSON):\n";
    $contadorB = 1;
    if (@oci_execute($stidBancos)) {
        while ($rowB = oci_fetch_array($stidBancos, OCI_ASSOC)) {
            $listaSocioB .= "$contadorB. {$rowB['TBLDESCRI']}\n";
            $diccionarioB .= "Opción $contadorB -> codigo_banco: {$rowB['TBLCODARG']}\n";
            $contadorB++;
        }
    }
    oci_free_statement($stidBancos);

    // Préstamos Activos (¡AHORA SÍ CON EL TOPE MÁXIMO INCLUIDO!)
    $sqlPrestamos = "SELECT TBLCODTAB, TBLCODARG, TBLDESCRI, TBLTARIFA, TBLTOPE FROM VHD_SYST902 WHERE TBLESTADO = 1";
    $stidPrest = oci_parse($conn, $sqlPrestamos);
    $listaSocioP = "OPCIONES DE PRÉSTAMOS:\n";
    $diccionarioP = "DICCIONARIO PRÉSTAMOS (SOLO PARA JSON):\n";
    $contadorP = 1;
    if (@oci_execute($stidPrest)) {
        while ($rowP = oci_fetch_array($stidPrest, OCI_ASSOC)) {
            // El usuario ve el tope
            $listaSocioP .= "$contadorP. {$rowP['TBLDESCRI']} (Tasa: {$rowP['TBLTARIFA']}% | Tope Máx: S/ {$rowP['TBLTOPE']})\n";
            // La IA registra el tope en su diccionario
            $diccionarioP .= "Opción $contadorP -> cod_solicitud: {$rowP['TBLCODTAB']}, tipo_prestamo: {$rowP['TBLCODARG']}, tope: {$rowP['TBLTOPE']}\n";
            $contadorP++;
        }
    }
    oci_free_statement($stidPrest);

    // Mis Préstamos Reales
    $sqlMisPrestamos = "SELECT S.TIPO AS CATEGORIA, S.PRESTAMO AS NOMBRE_PRESTAMO, S.MONTOCUOTA, S.SALDOPRESTAMO, NVL(SY9.TBLDESCRI, '19') AS DIA_BLOQUEO FROM SISGODBA.VHD_SEGUIMIENTOPRESTAMOS S LEFT JOIN SISGODBA.DATOSSOCIO DS ON S.CODIGOPERSONA = DS.CODIGOPERSONA LEFT JOIN SISGODBA.SYST900 SY9 ON DS.DESTINOENVIO = SY9.TBLCODARG AND SY9.TBLCODTAB = 94 WHERE S.NSA = :nsa AND S.ESTPR = 2";
    $stidMis = oci_parse($conn, $sqlMisPrestamos);
    oci_bind_by_name($stidMis, ":nsa", $id_socio);
    $listaMis = [];
    if (@oci_execute($stidMis)) {
        while ($rowMP = oci_fetch_array($stidMis, OCI_ASSOC)) {
            $listaMis[] = "- [{$rowMP['CATEGORIA']}] **{$rowMP['NOMBRE_PRESTAMO']}**: Cuota S/" . number_format($rowMP['MONTOCUOTA'], 2) . " (Saldo: S/" . number_format($rowMP['SALDOPRESTAMO'], 2) . "). Límite pago: Día {$rowMP['DIA_BLOQUEO']}";
        }
    }
    oci_free_statement($stidMis);
    $infoMisPrestamosDb = empty($listaMis) ? "El socio no tiene préstamos activos." : implode("\n", $listaMis);

    $reglaPrestamos = "
    MIS PRÉSTAMOS ACTUALES: $infoMisPrestamosDb
    $listaSocioP
    $listaSocioB
    $diccionarioP
    $diccionarioB

    REGLA UX: Muestra al socio SOLO las opciones enumeradas limpiamente. EL SOCIO DEBE RESPONDER CON EL NÚMERO DE LA OPCIÓN. NUNCA muestres el 'DICCIONARIO INTERNO'. 
    
    REGLAS DE RESTRICCIÓN (¡ESTRICTAS!):
    1. MONTO MÁXIMO: El monto solicitado NO puede superar el 'Tope Máx' indicado en la opción de préstamo. Si el socio pide más, RECHAZA la solicitud amablemente y dile cuál es el tope.
    2. CUENTAS BANCARIAS: Opción BBVA (18 dígitos exactos). Otras opciones (20 dígitos exactos).
    
    MODO 6: SOLICITUD DE PRÉSTAMO
    Pide: 1. Número de Préstamo, 2. Monto, 3. Número de Banco, 4. Cuenta. Al tener los 4, genera EXACTAMENTE:
    { \"accion\": \"REGISTRAR_SOLICITUD\", \"codigo_solicitud\": [ID_DICT], \"tipo_prestamo\": [ID_DICT], \"monto\": 2000, \"codigo_banco\": [ID_DICT], \"cuenta_bancaria\": \"...\" }

    MODO 11: SIMULACIÓN CRONOGRAMA
    Pide Tipo, Monto y Cuotas. Genera: [ACCION:CRONOGRAMA|TIPO:Navideño|MONTO:2000|CUOTAS:12]
    
    MODO 13: CRONOGRAMA REAL (MES A MES)
    PROHIBIDO generar cronogramas para 'Rifa', 'Sorteo' o 'Aporte'. Responde con: [ACCION:VER_CRONOGRAMA_REAL|PRESTAMO:Ordinarios]
    ";

    $reglaPrevision = "
    OPCIONES PREVISIÓN SOCIAL (Muestra limpio al socio): 
    1. Beneficio Socio | 2. Cónyuge | 3. Hijos | 4. Padres
    
    DICCIONARIO PREVISIÓN (Solo para tu JSON):
    Opción 1 -> tipo_prestamo: 1 | Opción 2 -> tipo_prestamo: 2 | Opción 3 -> tipo_prestamo: 3 | Opción 4 -> tipo_prestamo: 4

    MODO 9: SOLICITUD DE PREVISIÓN SOCIAL
    Pide en orden: 1. Número de Beneficio, 2. Nombre del fallecido, 3. DNI fallecido (8 dígitos), 4. Fecha de fallecimiento (Máximo hoy), 5. Número de Banco, 6. Cuenta. Al tener todos, genera EXACTAMENTE:
    { \"accion\": \"REGISTRAR_PREVISION\", \"codigo_solicitud\": 500, \"tipo_prestamo\": [ID_DICT], \"nombre_fallecido\": \"...\", \"dni_fallecido\": \"...\", \"fecha_fallecido\": \"...\", \"codigo_banco\": [ID_DICT], \"cuenta_bancaria\": \"...\" }
    ";
}

// ---------------------------------------------------------
// 3. CONFIGURAR LA IA (INSTRUCCIONES DE SISTEMA)
// ---------------------------------------------------------
$fechaHoy = date('d/m/Y');
$linkReporte = "reporte.php?nsa=" . $id_socio;

// --- CARGAR CONOCIMIENTO INSTITUCIONAL ---
$rutaConocimiento = __DIR__ . '/conocimiento.txt'; // Ruta absoluta
$conocimientoTexto = "";

if (file_exists($rutaConocimiento)) {
    // Leemos el archivo
    $conocimientoTexto = file_get_contents($rutaConocimiento);

    // OPTIMIZACIÓN: Si el archivo es muy grande, extraemos solo lo relevante 
    // o lo enviamos comprimido (quitando saltos de línea dobles)
    $conocimientoTexto = preg_replace("/\n+/", "\n", $conocimientoTexto);
}

$promptSistema = "Eres el Asistente Virtual de la Cooperativa Polo Jimenez. Atendiendo al socio: $nombreSocio (NSA: $id_socio).
FECHA ACTUAL: $fechaHoy
Aportes: S/ $saldoAportes | Deuda: S/ $deudaTotal | Fondo: S/ $fondoRetiro | Estado de cuenta: [Descargar PDF]($linkReporte)

MANUAL DE CONOCIMIENTO (Usa esto para responder dudas institucionales):
$conocimientoTexto

MODO 4: ACTUALIZACIÓN DE DATOS
Si actualiza correo/celular genera: { \"accion\": \"ACTUALIZAR_DATOS\", \"nuevo_correo\": \"...\", \"nuevo_celular\": \"...\" }

MODO 5: CAMBIO DE CONTRASEÑA
PASO 1: Responde: \"Ingresa tu nueva contraseña.\" y añade [ACTIVAR_MODO_SECRETO].
PASO 2: Si Clave_A no tiene 6 caracteres, rechaza y añade [ACTIVAR_MODO_SECRETO]. Si tiene 6, pide confirmar y añade [ACTIVAR_MODO_SECRETO].
PASO 3: Si Clave_B es igual a Clave_A, tu ÚNICA respuesta debe ser:
[DESACTIVAR_MODO_SECRETO]
{ \"accion\": \"CAMBIAR_PASSWORD\", \"nueva_clave\": \"Clave_B\" }

MODO 10: RECLAMOS
Pide el detalle y genera: { \"accion\": \"REGISTRAR_RECLAMO\", \"codigo_solicitud\": 997, \"tipo_prestamo\": 1, \"observacion\": \"...\" }

$reglaDelegados
$reglaRifa
$reglaPrestamos
$reglaPrevision

REGLAS DE VELOCIDAD (¡ESTRICTO!):
1. SE CONCISO. NO uses <pensamiento> NUNCA.
2. Si tienes los datos para un JSON, responde ÚNICA Y EXCLUSIVAMENTE con el JSON. Nada de saludos antes ni después.
";

// ---------------------------------------------------------
// 4. LLAMADA A GEMINI (NUEVA ESTRUCTURA DE ALTA VELOCIDAD)
// ---------------------------------------------------------
$apiKey = 'AIzaSyCd_juKD1zXAO0jUL6F83bgpG7SBVSj2Xw'; // ¡RECUERDA CAMBIARLA LUEGO!
$url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

// Solo cargamos el historial real y la pregunta (El contexto base va por separado)
$contents = [];
if (!empty($historial)) {
    foreach ($historial as $msg) {
        if (isset($msg['role']) && isset($msg['parts'][0]['text'])) {
            $contents[] = ["role" => $msg['role'], "parts" => [["text" => $msg['parts'][0]['text']]]];
        }
    }
}
$contents[] = ["role" => "user", "parts" => [["text" => $preguntaUser]]];

// USAMOS EL PARÁMETRO NATIVO 'systemInstruction' (CamelCase) PARA QUE LA IA NO PIERDA TIEMPO PENSANDO
$data = [
    "systemInstruction" => [
        "parts" => [["text" => $promptSistema]]
    ],
    "contents" => $contents,
    "generationConfig" => [
        "temperature" => 0.1, // Respuesta hiper rápida y directa (cero improvisación)
        "maxOutputTokens" => 800 // Le prohibimos escribir biblias de texto
    ]
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_PROXY, '192.168.10.250:8080'); // Mantengo tu proxy
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode == 429) {
    echo json_encode(["respuesta" => "Haz llegado al límite del plan gratuito de estudiantes, te recomiendo mejorar el plan de Gemini."]);
    exit;
}

$jsonApi = json_decode($response, true);

// ESCUDO DE ERRORES: Si Google falla, ahora sabremos exactamente POR QUÉ
if (isset($jsonApi['candidates'][0]['content']['parts'][0]['text'])) {
    $respuestaFinal = $jsonApi['candidates'][0]['content']['parts'][0]['text'];
} else {
    $errorGoogle = $jsonApi['error']['message'] ?? 'Respuesta vacía o error desconocido';
    echo json_encode(["respuesta" => "❌ Error de la API de Google: " . $errorGoogle]);
    exit;
}

// ---------------------------------------------------------
// 5. INTERCEPTAR JSON Y ACCIONES DE UI
// ---------------------------------------------------------
$uiAction = null;
if (strpos($respuestaFinal, '[ACTIVAR_MODO_SECRETO]') !== false) {
    $uiAction = "ACTIVAR_PASSWORD";
    $respuestaFinal = str_replace('[ACTIVAR_MODO_SECRETO]', '', $respuestaFinal);
}
if (strpos($respuestaFinal, '[DESACTIVAR_MODO_SECRETO]') !== false) {
    $uiAction = "DESACTIVAR_PASSWORD";
    $respuestaFinal = str_replace('[DESACTIVAR_MODO_SECRETO]', '', $respuestaFinal);
}

$respuestaFinal = preg_replace('/<pensamiento>.*?<\/pensamiento>/is', '', $respuestaFinal);
$respuestaFinal = str_replace(['```json', '```'], '', $respuestaFinal);
$respuestaFinal = trim($respuestaFinal);

$jsonDetectado = null;
if (preg_match('/\{[\s\S]*\}/', $respuestaFinal, $matches)) {
    $jsonDetectado = json_decode(trim($matches[0]), true);
    if ($jsonDetectado) {
        $respuestaFinal = str_replace($matches[0], '', $respuestaFinal);
        $respuestaFinal = trim($respuestaFinal);
        if (empty($respuestaFinal)) {
            $respuestaFinal = "Procesando tu solicitud en nuestro sistema...";
        }
    }
}

// ---------------------------------------------------------
// 6. EJECUTAR ACCIONES EN ORACLE
// ---------------------------------------------------------
if ($jsonDetectado) {
    $accionAcc = $jsonDetectado['accion'] ?? '';

    // CASO 1: ACTUALIZAR DATOS
    if ($accionAcc === 'ACTUALIZAR_DATOS') {
        $sqlUpd = "UPDATE WEBLOGIN SET CORREO = :mail, TELEFONO = :telf WHERE C_SOCIO = :id";
        $stmt = oci_parse($conn, $sqlUpd);
        oci_bind_by_name($stmt, ":mail", $jsonDetectado['nuevo_correo']);
        oci_bind_by_name($stmt, ":telf", $jsonDetectado['nuevo_celular']);
        oci_bind_by_name($stmt, ":id", $id_socio);
        $respuestaFinal = @oci_execute($stmt) ? "✅ Datos actualizados correctamente." : "❌ Error actualizando datos.";
        oci_free_statement($stmt);
    }

    // CASO 2: CAMBIAR CONTRASEÑA
    else if ($accionAcc === 'CAMBIAR_PASSWORD') {
        $claveHash = md5($jsonDetectado['nueva_clave']);
        $sqlPass = "UPDATE WEBLOGIN SET CLAVE = :pass WHERE C_SOCIO = :id";
        $stmt = oci_parse($conn, $sqlPass);
        oci_bind_by_name($stmt, ":pass", $claveHash);
        oci_bind_by_name($stmt, ":id", $id_socio);
        if (@oci_execute($stmt)) {
            $respuestaFinal = "🔒 **¡Contraseña Actualizada!**\nYa puedes usar tu nueva clave.";
            $uiAction = "DESACTIVAR_PASSWORD";
        } else {
            $respuestaFinal = "❌ Error al cambiar contraseña.";
        }
        oci_free_statement($stmt);
    }

    // CASO 3, 4 y 5: EL MEGA-INSERT
    else if (strpos($accionAcc, 'REGISTRAR_') !== false) {
        $tipoSolicitud = (int)preg_replace('/[^0-9]/', '', $jsonDetectado['codigo_solicitud'] ?? '0');
        $tipoPrestamo  = (int)preg_replace('/[^0-9]/', '', $jsonDetectado['tipo_prestamo'] ?? $jsonDetectado['tipo_prevision'] ?? '0');
        $monto         = (float)str_replace(['S/', ',', ' '], '', $jsonDetectado['monto'] ?? '0');
        $tipoBanco     = (int)preg_replace('/[^0-9]/', '', $jsonDetectado['codigo_banco'] ?? '0');
        $numCuenta     = substr(preg_replace('/[^0-9]/', '', $jsonDetectado['cuenta_bancaria'] ?? '0'), 0, 21);

        $nomFallecido  = strtoupper($jsonDetectado['nombre_fallecido'] ?? '');
        $dniFallecido  = $jsonDetectado['dni_fallecido'] ?? '';
        $fechaFal      = $jsonDetectado['fecha_fallecido'] ?? '';
        $observacion   = $jsonDetectado['observacion'] ?? '';

        $celular = substr($jsonDetectado['celular'] ?? $telfDb, 0, 18);
        $correo  = substr($jsonDetectado['correo'] ?? $correoDb, 0, 100);

        $sqlInsert = "INSERT INTO SOLICITUDVIRTUAL (
                        ID, CIP, NOMBRECOMPLETO, NUMERODOCUMENTO, 
                        TIPOSOLICITUD, TIPOPRESTAMO, MONTOSOLICITADO, 
                        CORREO, TELEFONO, TIPOBANCO, NUMERODEPOSITO, 
                        ESTADO, FECHASOLICITUD, PERIODO, FECHAUSUARIO, CODIGOUSUARIO,
                        NOMBREFALLECIDO, DNIFALLECIDO, FECHAFALLECIDO, OBSERVACION
                      ) VALUES (
                        (SELECT NVL(MAX(ID),0)+1 FROM SOLICITUDVIRTUAL), 
                        :cip, :nombre, :dni, :tiposol, :tipoprest, :monto,
                        :correo, :telf, :tipobanco, :numcuenta,
                        '1', SYSDATE, TO_CHAR(SYSDATE, 'YYYY'), SYSDATE, 'VIRTUAL',
                        :nomfal, :dnifal, TO_DATE(:fechafal, 'DD/MM/YYYY'), :obs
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
        oci_bind_by_name($stmt, ":nomfal", $nomFallecido);
        oci_bind_by_name($stmt, ":dnifal", $dniFallecido);
        oci_bind_by_name($stmt, ":fechafal", $fechaFal);
        oci_bind_by_name($stmt, ":obs", $observacion);

        if (@oci_execute($stmt)) {
            $respuestaFinal = "✅ **¡Solicitud Registrada con Éxito!**\nUn representante de la cooperativa se comunicará contigo a la brevedad.";
        } else {
            $e = oci_error($stmt);
            $respuestaFinal = "❌ Error en base de datos: " . $e['message'];
        }
        oci_free_statement($stmt);
    }
}
oci_close($conn);

// ---------------------------------------------------------
// 7. INTERCEPTORES DE PDF (Simulador y Real)
// ---------------------------------------------------------
if (preg_match('/\[ACCION:CRONOGRAMA\|TIPO:(.*?)\|MONTO:(.*?)\|CUOTAS:(.*?)\]/', $respuestaFinal, $matches)) {
    $tipoPrestamo = trim($matches[1]);
    $monto = trim($matches[2]);
    $cuotas = trim($matches[3]);
    $urlPdf = "cronograma_pdf.php?tipo=" . urlencode($tipoPrestamo) . "&monto=" . urlencode($monto) . "&cuotas=" . urlencode($cuotas);
    $mensajeAmigable = "¡Listo! Aquí tienes la simulación para **$tipoPrestamo** por **S/ " . number_format((float)$monto, 2) . "** a **$cuotas meses**.\n\n<a href='$urlPdf' target='_blank' style='display: inline-block; background-color: #21409A; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; font-weight: bold; font-family: Arial, sans-serif; margin-top: 10px;'>📄 Ver Cronograma Simulado</a>";
    $respuestaFinal = preg_replace('/\[ACCION:CRONOGRAMA(.*?)\]/', $mensajeAmigable, $respuestaFinal);
}

if (preg_match('/\[ACCION:VER_CRONOGRAMA_REAL\|PRESTAMO:(.*?)\]/', $respuestaFinal, $matches)) {
    $nombrePrestamo = trim($matches[1]);
    $urlCronogramaReal = "cronograma_real_pdf.php?nsa=" . urlencode($id_socio) . "&prestamo=" . urlencode($nombrePrestamo);
    $mensajeReal = "¡Listo! He generado tu Cronograma de Pagos oficial para el préstamo **$nombrePrestamo**.\n\n<a href='$urlCronogramaReal' target='_blank' style='display: inline-block; background-color: #21409A; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; font-weight: bold; font-family: Arial, sans-serif; margin-top: 10px;'>📅 Ver Cronograma Real PDF</a>";
    $respuestaFinal = preg_replace('/\[ACCION:VER_CRONOGRAMA_REAL(.*?)\]/', $mensajeReal, $respuestaFinal);
}

echo json_encode(["respuesta" => $respuestaFinal, "ui_action" => $uiAction]);
