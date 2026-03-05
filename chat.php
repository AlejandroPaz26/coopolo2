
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

if (empty($id_socio) || empty($preguntaUser)) {
    echo json_encode(["respuesta" => "Error: Faltan datos."]);
    exit;
}

// ---------------------------------------------------------
// 2. RECUPERAR DATOS DE ORACLE (OPTIMIZADO - 1 SOLA CONSULTA MÁSTER)
// ---------------------------------------------------------

$sqlSocioInfo = "SELECT 
                    w.NOMBRESCOMPLETOS, 
                    w.NUMERODOCUMENTOID, 
                    w.CORREO, 
                    w.TELEFONO, 
                    w.AREA,
                    (SELECT d.UNIDAD FROM SISGODBA.VHD_DELEGADOS d WHERE d.AREA = w.AREA AND ROWNUM = 1) AS UNIDAD_ASIGNADA,
                    NVL(e.C_APORTE, 0) AS APORTE, 
                    NVL(e.C_DEUDAAPORTE, 0) AS DEUDA, 
                    NVL(e.C_FONDO, 0) AS FONDO
                 FROM WEBLOGIN w
                 LEFT JOIN EC_BASE e ON w.C_SOCIO = e.C_SOCIO
                 WHERE w.C_SOCIO = :nsa AND ROWNUM = 1";

$stidInfo = oci_parse($conn, $sqlSocioInfo);
oci_bind_by_name($stidInfo, ":nsa", $id_socio);
oci_execute($stidInfo);

// Valores por defecto por si el socio es nuevo o le faltan datos
$nombreSocio = "Socio";
$dniDb       = $id_socio;
$correoDb    = "No registrado";
$telfDb      = "No registrado";
$areaDb      = null;
$unidadDb    = 'DESCONOCIDA';
$saldoAportes = "0.00";
$deudaTotal  = "0.00";
$fondoRetiro = "0.00";

if ($rowInfo = oci_fetch_array($stidInfo, OCI_ASSOC + OCI_RETURN_NULLS)) {
    $nombreSocio = $rowInfo['NOMBRESCOMPLETOS'];
    $dniDb       = $rowInfo['NUMERODOCUMENTOID'] ?? $id_socio;
    $correoDb    = $rowInfo['CORREO'] ?? "No registrado";
    $telfDb      = $rowInfo['TELEFONO'] ?? "No registrado";
    $areaDb      = $rowInfo['AREA'];
    $unidadDb    = $rowInfo['UNIDAD_ASIGNADA'] ?? 'DESCONOCIDA';

    // Formateamos los montos financieros directamente
    $saldoAportes = number_format((float)$rowInfo['APORTE'], 2, '.', '');
    $deudaTotal  = number_format((float)$rowInfo['DEUDA'], 2, '.', '');
    $fondoRetiro = number_format((float)$rowInfo['FONDO'], 2, '.', '');
}
oci_free_statement($stidInfo);

// (Aquí debajo ya debería empezar tu bloque "// 3. CARGA PEREZOSA...")

// ---------------------------------------------------------
// 3. CARGA PEREZOSA (LAZY LOADING) DE SQL Y REGLAS
// ---------------------------------------------------------
// Inicializamos variables vacías para que el prompt no falle si no se llenan
$textoDelegados = "";
$reglaDelegados = "";
$textoRifa = "";
$reglaRifa = "";
$infoPrestamosDb = "";
$infoBancos = "";
$infoMisPrestamosDb = "";
$reglasBancos = "";
$reglaPrestamos = "";
$reglaCronogramas = "";
$infoPrevision = "";
$reglaPrevision = "";

// Convertimos a minúsculas para buscar palabras clave más fácil

$preguntaUserMin = strtolower($preguntaUser);

// --- BLOQUE 1: DELEGADOS ---
// --- BLOQUE 1: DELEGADOS ---
function obtenerDelegadoSocio($conn, $nsa)
{
    $sql = "SELECT D.NOMBRES, D.TELEFONO, D.CORREO, D.UNIDADES
            FROM SISGODBA.WEBLOGIN W
            JOIN SISGODBA.VHD_DELEGADOS_WEB D ON W.AREA = D.AREA
            WHERE W.C_SOCIO = :c_socio";

    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ":c_socio", $nsa);
    oci_execute($stmt);

    $delegados = [];
    while ($row = oci_fetch_assoc($stmt)) {
        $delegados[] = [
            'nombre'   => $row['NOMBRES'],
            'telefono' => $row['TELEFONO'],
            'correo'   => $row['CORREO'],
            'unidades' => $row['UNIDADES']
        ];
    }
    oci_free_statement($stmt);

    if (empty($delegados)) {
        return "Actualmente no tienes un delegado asignado a tu área.";
    }

    $respuesta = "Información de tu Delegado:\n";
    foreach ($delegados as $del) {
        $respuesta .= "- Nombre: " . $del['nombre'] . "\n";
        $respuesta .= "  Representa a: " . $del['unidades'] . "\n";
        $respuesta .= "  Celular: " . ($del['telefono'] ?? 'No registrado') . "\n";
        $respuesta .= "  Correo: " . ($del['correo'] ?? 'No registrado') . "\n\n";
    }
    return $respuesta;
}

// CARGA PEREZOSA: Solo consultamos la BD si el usuario pregunta por su delegado
if (preg_match('/delegado|representante|encargado/i', $preguntaUserMin)) {
    // Ejecutamos la función usando el ID del socio actual
    $infoDelegado = obtenerDelegadoSocio($conn, $id_socio);

    // Le inyectamos la respuesta a Gemini
    $reglaDelegados = "MODO 12 (DELEGADOS):\nSi el socio pregunta por su delegado, responde EXACTAMENTE con esta información:\n" . $infoDelegado;
}

// --- BLOQUE 2: RIFAS ---
if (preg_match('/rifa|sorteo|gane|premio|madre|navidad/i', $preguntaUserMin)) {
    $sqlRifa = "SELECT PERIODO, NUMERORIFA, DESCRIPCION, TIPOEVENTO FROM VHD_RIFA_GANADORES WHERE NSA = :nsa";
    $stidRifa = oci_parse($conn, $sqlRifa);
    oci_bind_by_name($stidRifa, ":nsa", $id_socio);
    @oci_execute($stidRifa);
    $listaPremios = [];
    while ($rowRifa = oci_fetch_array($stidRifa, OCI_ASSOC)) {
        $tipoRifa = ($rowRifa['TIPOEVENTO'] == 1) ? "Rifa Navideña" : (($rowRifa['TIPOEVENTO'] == 2) ? "Rifa Día de las Madres" : "Rifa");
        $listaPremios[] = "🎉 **¡{$tipoRifa} {$rowRifa['PERIODO']}!**\nGanaste: **{$rowRifa['DESCRIPCION']}** con el boleto N° **{$rowRifa['NUMERORIFA']}**.";
    }
    oci_free_statement($stidRifa);

    $textoRifa = empty($listaPremios) ? "Lamentablemente, no figuras en la lista de ganadores de la rifa." : "¡Felicidades! Eres ganador:\n" . implode("\n", $listaPremios);
    $reglaRifa = "MODO 8: RIFAS\n* Si pregunta por rifas, responde EXACTO: $textoRifa";
}



// --- BLOQUE 3: PRESTAMOS, CRONOGRAMAS Y BANCOS ---
// --- BLOQUE 3: PRESTAMOS, CRONOGRAMAS Y BANCOS ---
// Convertimos el historial a texto para que PHP sepa de qué estábamos hablando antes
$textosRecientes = [$preguntaUserMin];
$numMensajes = count($historial);
$limite = max(0, $numMensajes - 3); // Extraemos solo los últimos 3 globos de chat

for ($i = $numMensajes - 1; $i >= $limite; $i--) {
    if (isset($historial[$i]['parts'][0]['text'])) {
        $textosRecientes[] = strtolower($historial[$i]['parts'][0]['text']);
    }
}
$contextoConversacion = implode(" ", $textosRecientes);

// Ampliamos las palabras clave y buscamos en todo el contexto
if (preg_match('/prestamo|préstamo|credito|crédito|cronograma|simular|simulacion|tabla|amortizacion|reprogramar|ampliar|refinanciar|pagar|deuda|vehicular|pyme|ordinario|cuota|banco|cuenta|soles/i', $contextoConversacion)) {
    // 1. Obtener Tipos de Préstamos
    $sqlPrestamos = "SELECT TBLCODTAB, TBLCODARG, TBLDESCRI, TBLTARIFA, TBLTOPE FROM VHD_SYST902 WHERE TBLESTADO = 1";
    $stidPrest = oci_parse($conn, $sqlPrestamos);
    $listaP = [];
    $contadorP = 1;
    if (@oci_execute($stidPrest)) {
        while ($rowP = oci_fetch_array($stidPrest, OCI_ASSOC)) {
            $listaP[] = "- **{$rowP['TBLDESCRI']}** (ID_IA: {$rowP['TBLCODTAB']}-{$rowP['TBLCODARG']}) | Tarifa: {$rowP['TBLTARIFA']}% | Tope máx: S/{$rowP['TBLTOPE']}";
        }
    }
    oci_free_statement($stidPrest);
    $infoPrestamosDb = implode("\n", $listaP);

    // 2. Obtener Bancos
    $sqlBancos = "SELECT TBLCODARG, TBLDESCRI FROM syst900 WHERE tblcodtab = 39 AND tblcodarg NOT IN (-1, 0) AND tblestado = 1";
    $stidBancos = oci_parse($conn, $sqlBancos);
    $listaB = [];
    $contadorB = 1;
    if (@oci_execute($stidBancos)) {
        while ($rowB = oci_fetch_array($stidBancos, OCI_ASSOC)) {
            $listaB[] = "- {$rowB['TBLDESCRI']} (Código: {$rowB['TBLCODARG']})";
        }
    }
    oci_free_statement($stidBancos);
    $infoBancos = "BANCOS DISPONIBLES:\n" . implode("\n", $listaB);

    // 3. Obtener Mis Préstamos Reales
    $sqlMisPrestamos = "SELECT S.TIPO AS CATEGORIA, S.PRESTAMO AS NOMBRE_PRESTAMO, S.MONTOCUOTA AS CUOTA_MENSUAL, (S.NUMEROCUOTAS - S.CUOTASPAGADAS) AS CUOTAS_RESTANTES, S.SALDOPRESTAMO AS SALDO_TOTAL, TO_CHAR(LAST_DAY(SYSDATE), 'DD/MM/YYYY') AS FECHA_REGULAR, NVL(SY9.TBLDESCRI, '19') AS DIA_BLOQUEO FROM SISGODBA.VHD_SEGUIMIENTOPRESTAMOS S LEFT JOIN SISGODBA.DATOSSOCIO DS ON S.CODIGOPERSONA = DS.CODIGOPERSONA LEFT JOIN SISGODBA.SYST900 SY9 ON DS.DESTINOENVIO = SY9.TBLCODARG AND SY9.TBLCODTAB = 94 WHERE S.NSA = :nsa AND S.ESTPR = 2";
    $stidMis = oci_parse($conn, $sqlMisPrestamos);
    oci_bind_by_name($stidMis, ":nsa", $id_socio);
    $listaMis = [];
    if (@oci_execute($stidMis)) {
        while ($rowMP = oci_fetch_array($stidMis, OCI_ASSOC)) {
            $diaBloqueo = "FECHA DE BLOQUEO HASTA EL : {$rowMP['DIA_BLOQUEO']} DE " . strtoupper(date('F')) . " " . date('Y');
            $listaMis[] = "- [{$rowMP['CATEGORIA']}] **{$rowMP['NOMBRE_PRESTAMO']}**: Cuota S/" . number_format($rowMP['CUOTA_MENSUAL'], 2) . " (Saldo: S/" . number_format($rowMP['SALDO_TOTAL'], 2) . "). Límite: $diaBloqueo";
        }
    }
    oci_free_statement($stidMis);
    $infoMisPrestamosDb = empty($listaMis) ? "El socio no tiene préstamos activos." : implode("\n", $listaMis);

    // 4. Inyectar Reglas de Préstamos
    $reglaPrestamos = "
    PRÉSTAMOS ACTIVOS: $infoPrestamosDb
    MIS PRÉSTAMOS ACTUALES: $infoMisPrestamosDb
    BANCOS DISPONIBLES: $infoBancos

    REGLA DE VISUALIZACIÓN AL SOCIO (¡ESTRICTO!):
    Cuando le muestres la lista de Préstamos o Bancos al socio, MUESTRA SOLAMENTE UNA LISTA NUMERADA LIMPIA. 
    Ejemplo: '1. Ordinarios (Tarifa: 1%)', '2. Vehicular'.
    ESTÁ TOTAL Y ABSOLUTAMENTE PROHIBIDO mostrarle al socio los textos que dicen '(OCULTO PARA JSON...)'. Esos códigos son EXCLUSIVAMENTE para tu memoria interna al generar el JSON final.
    El socio puede elegir la opción respondiendo simplemente con el número (Ej: '1' o 'La opción 2').

    REGLAS DE VALIDACIÓN DE CUENTAS BANCARIAS (¡ESTRICTO!): 
    - Si el socio elige BBVA Continental (Cod 1): Exige obligatoriamente el número de cuenta de EXACTAMENTE 18 dígitos.
    - Si elige CUALQUIER OTRO BANCO: Exige obligatoriamente el CCI (Código de Cuenta Interbancario) de EXACTAMENTE 20 dígitos. No aceptes cuentas cortas bajo ninguna circunstancia.
    
    MODO 6: SOLICITUD DE PRÉSTAMO
    REGLA VITAL: Para procesar la solicitud, SOLO necesitas recopilar estos 4 datos exactos:
    1. Tipo de Préstamo.
    2. Monto solicitado (Número exacto sin comas ni símbolos).
    3. Banco de destino.
    4. Cuenta Bancaria (Validar los dígitos según el banco).

    MIENTRAS FALTEN DATOS: Pregunta amablemente por el dato que falta.
    SOLO CUANDO TENGAS LOS 4 DATOS: Tu respuesta DEBE SER EXCLUSIVAMENTE este JSON (usa los códigos internos que ocultaste):
    { \"accion\": \"REGISTRAR_SOLICITUD\", \"codigo_solicitud\": [NUMERO_OCULTO], \"tipo_prestamo\": [NUMERO_OCULTO], \"monto\": 2000, \"codigo_banco\": [NUMERO_OCULTO], \"cuenta_bancaria\": \"...\" }

    MODO 11: SIMULACIÓN CRONOGRAMA
    Pide Tipo, Monto y Cuotas. Genera: [ACCION:CRONOGRAMA|TIPO:Navideño|MONTO:2000|CUOTAS:12]
    
    MODO 13: CRONOGRAMA REAL (MES A MES)
    REGLA DE BLOQUEO: ESTÁ ESTRICTAMENTE PROHIBIDO generar cronogramas para conceptos que contengan las palabras \"Rifa\", \"Sorteo\" o \"Aporte\".
    Pregunta de cuál de sus préstamos quiere el detalle. Responde con: [ACCION:VER_CRONOGRAMA_REAL|PRESTAMO:Ordinarios]
    ";
}

// --- BLOQUE 4: PREVISION SOCIAL ---
if (preg_match('/auxilio|funerario|falleci|muerto|muerte|prevision|previsión|sepelio|hijo|hijos|padre|padres|conyuge|cónyuge/i', $contextoConversacion)) {
    // Si no pidió bancos arriba, los cargamos aquí rapidito
    if (empty($infoBancos)) {
        $sqlBancos = "SELECT TBLCODARG, TBLDESCRI FROM syst900 WHERE tblcodtab = 39 AND tblcodarg NOT IN (-1, 0) AND tblestado = 1";
        $stidBancos = oci_parse($conn, $sqlBancos);
        $listaB = [];
        if (@oci_execute($stidBancos)) {
            while ($rowB = oci_fetch_array($stidBancos, OCI_ASSOC)) {
                $listaB[] = "- {$rowB['TBLDESCRI']} (Código: {$rowB['TBLCODARG']})";
            }
        }
        oci_free_statement($stidBancos);
        $infoBancos = "BANCOS DISPONIBLES:\n" . implode("\n", $listaB);
    }

    $reglaPrevision = "
    OPCIONES PREVISIÓN SOCIAL: 
    - Opción 1: Beneficio Socio (OCULTO PARA JSON -> tipo_prestamo: 1) 
    - Opción 2: Cónyuge (OCULTO PARA JSON -> tipo_prestamo: 2) 
    - Opción 3: Hijos (OCULTO PARA JSON -> tipo_prestamo: 3) 
    - Opción 4: Padres (OCULTO PARA JSON -> tipo_prestamo: 4)
    
    BANCOS DISPONIBLES: $infoBancos
    
    REGLA DE VISUALIZACIÓN AL SOCIO: Muestra las opciones y bancos como una lista numerada limpia. NUNCA muestres los textos '(OCULTO PARA JSON...)'. El socio puede elegir tecleando el número.
    REGLAS DE CUENTAS: BBVA Continental (Cod 1) pide 18 dígitos. Otros bancos piden CCI (20 dígitos).

    MODO 9: SOLICITUD DE PREVISIÓN SOCIAL (FALLECIMIENTO)
    REGLA VITAL: Recopila estos 6 datos en orden:
    1. Tipo de Beneficio (Socio, Cónyuge, Hijos o Padres).
    2. Nombre completo del fallecido.
    3. DNI del fallecido (Exactamente 8 dígitos).
    4. Fecha de fallecimiento (Formato DD/MM/YYYY). IMPORTANTE: Valida que NO sea mayor a la FECHA ACTUAL: $fechaHoy.
    5. Banco de destino.
    6. Cuenta Bancaria.

    MIENTRAS FALTEN DATOS O SEAN INVÁLIDOS: Pide el dato que falta.
    SOLO CUANDO TENGAS LOS 6 DATOS VÁLIDOS: Tu respuesta DEBE SER EXCLUSIVAMENTE este JSON:
    { \"accion\": \"REGISTRAR_PREVISION\", \"codigo_solicitud\": 500, \"tipo_prestamo\": [NUMERO_OCULTO], \"nombre_fallecido\": \"...\", \"dni_fallecido\": \"...\", \"fecha_fallecido\": \"...\", \"codigo_banco\": [NUMERO_OCULTO], \"cuenta_bancaria\": \"...\" }
    ";
}

// ---------------------------------------------------------
// 4. CONFIGURAR LA IA (GEMINI) - PROMPT FINAL SÚPER LIGERO
// ---------------------------------------------------------
$fechaHoy = date('d/m/Y');
$linkReporte = "reporte.php?nsa=" . $id_socio;

$promptSistema = "Eres el Asistente Virtual de la Cooperativa Polo Jimenez. Atendiendo al socio: $nombreSocio (NSA: $id_socio).
FECHA ACTUAL: $fechaHoy

DATOS GENERALES:
- DNI: $dniDb | Correo: $correoDb | Celular: $telfDb
- Aportes: S/ $saldoAportes | Deuda: S/ $deudaTotal | Fondo: S/ $fondoRetiro
- Estado de cuenta: [Descargar PDF]($linkReporte)

MODO 4: ACTUALIZACIÓN DE DATOS
Si actualiza correo/celular genera: { \"accion\": \"ACTUALIZAR_DATOS\", \"nuevo_correo\": \"...\", \"nuevo_celular\": \"...\" }

MODO 5: CAMBIO DE CONTRASEÑA (SECURE FLOW)
PASO 1: Si pide cambiar clave, responde: \"Ingresa tu nueva contraseña.\" y añade [ACTIVAR_MODO_SECRETO].
PASO 2: Cuando envíe Clave_A. Si no tiene 6 caracteres, rechaza y añade [ACTIVAR_MODO_SECRETO]. Si tiene 6, pide confirmar y añade [ACTIVAR_MODO_SECRETO].
PASO 3: Cuando envíe Clave_B. Si es igual a Clave_A, tu ÚNICA respuesta debe ser el siguiente JSON y la etiqueta para desactivar. NO escribas texto adicional, ni saludos, ni confirmaciones. Solo esto:
[DESACTIVAR_MODO_SECRETO]
```json
{ \"accion\": \"CAMBIAR_PASSWORD\", \"nueva_clave\": \"Clave_B\" }

MODO 10: RECLAMOS

 si no estan conformes de la rifa derivar a este link https://coopolo.org.pe/rifa/ganadoresrifapolista2025.php

### ¿Qué sucederá al hacer esto?
Al cerrar ese bloque de código, Gemini volverá a \"leer\" la variable `$reglaRifa` con claridad. Además, gracias al `$contextoConversacion`, si el socio menciona un sorteo, la IA mantendrá el hilo de la conversación y buscará activamente en la base de datos `VHD_RIFA_GANADORES` sin quedarse callada o \"alucinando\".

Aplica estos

$reglaDelegados
$reglaRifa
$reglaPrestamos
$reglaPrevision

REGLAS ESTRICTAS:
1. NUNCA escribas en inglés. 100% en ESPAÑOL.
2. Si necesitas razonar usa OBLIGATORIAMENTE <pensamiento> y </pensamiento>. NO uses 'SILENT THOUGHT'.
3. NO DES INFORMACIÓN que el usuario no haya preguntado.
";




// ---------------------------------------------------------
// 5. LLAMADA A GEMINI
// ---------------------------------------------------------
$apiKey = 'AIzaSyCd_juKD1zXAO0jUL6F83bgpG7SBVSj2Xw';
$respuestaFinal = consultarGemini($apiKey, $promptSistema, $preguntaUser, $historial);

// ---------------------------------------------------------
// 6. INTERCEPTAR JSON Y GUARDAR
// ---------------------------------------------------------
$respuestaRaw = $respuestaFinal;
$uiAction = null;

// 1. Borramos cualquier cosa que la IA haya puesto entre <pensamiento> y </pensamiento>
$respuestaFinal = preg_replace('/<pensamiento>.*?<\/pensamiento>/is', '', $respuestaFinal);

$respuestaFinal = str_replace('```json', '', $respuestaFinal);
$respuestaFinal = str_replace('```', '', $respuestaFinal);
// 2. Por si acaso sigue terca y usa SILENT THOUGHT, lo borramos también (hasta el siguiente punto o salto de línea)
$respuestaFinal = preg_replace('/SILENT THOUGHT:.*?(?=\n\n|[A-Z¡¿])/is', '', $respuestaFinal);
// 3. Limpiamos espacios en blanco o saltos de línea sobrantes
$respuestaFinal = trim($respuestaFinal);



if (strpos($respuestaRaw, '[ACTIVAR_MODO_SECRETO]') !== false) {
    $uiAction = "ACTIVAR_PASSWORD";
    $respuestaFinal = str_replace('[ACTIVAR_MODO_SECRETO]', '', $respuestaFinal);
}
if (strpos($respuestaRaw, '[DESACTIVAR_MODO_SECRETO]') !== false) {
    $uiAction = "DESACTIVAR_PASSWORD";
    $respuestaFinal = str_replace('[DESACTIVAR_MODO_SECRETO]', '', $respuestaFinal);
}

// =======================================================
// EXTRACCIÓN FUERTE DE JSON (A prueba de texto extra)
// =======================================================
// Buscamos directamente cualquier bloque que empiece con { y termine con }
preg_match('/\{[\s\S]*\}/', $respuestaRaw, $matches);
$jsonDetectado = null;

if (!empty($matches[0])) {
    // Limpiamos posibles errores invisibles antes de decodificar
    $jsonLimpio = trim($matches[0]);
    $jsonDetectado = json_decode($jsonLimpio, true);

    $respuestaFinal = str_replace($matches[0], '', $respuestaFinal);
    $respuestaFinal = trim($respuestaFinal);

    if (empty($respuestaFinal)) {
        $respuestaFinal = "Procesando tu solicitud, un momento por favor...";
    }
}
// =======================================================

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
    // --- CASO 3: REGISTRAR SOLICITUD ---
    if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'REGISTRAR_SOLICITUD') {

        // BLINDAJE EXTREMO ANTI ORA-01722: Forzamos a que todo sea número (int/float) y quitamos texto
        $tipoSolicitud = (int)preg_replace('/[^0-9]/', '', $jsonDetectado['codigo_solicitud'] ?? '902');
        $tipoPrestamo  = (int)preg_replace('/[^0-9]/', '', $jsonDetectado['tipo_prestamo'] ?? '0');

        // Limpiamos el monto: borramos "S/", comas, espacios y letras, dejándolo como float puro
        $monto = (float)str_replace(['S/', 's/', ',', ' ', 'soles'], '', $jsonDetectado['monto'] ?? '0');

        $tipoBanco = (int)preg_replace('/[^0-9]/', '', $jsonDetectado['codigo_banco'] ?? '0');

        // Dejamos la cuenta bancaria solo con números continuos (borramos guiones o espacios)
        $numCuenta = substr(preg_replace('/[^0-9]/', '', $jsonDetectado['cuenta_bancaria']), 0, 21);

        $celular       = substr($jsonDetectado['celular'] ?? $telfDb, 0, 18);
        $correo        = substr($jsonDetectado['correo'] ?? $correoDb, 0, 100);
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

    //---CASO 4 REGISTRAR PREVISIÓN SOCIAL

    // BLINDAJE 1: Usamos strpos() para que atrape la acción aunque Gemini le añada "_SOCIAL" al final
    if (isset($jsonDetectado['accion']) && strpos($jsonDetectado['accion'], 'REGISTRAR_PREVISION') !== false) {

        $tipoSolicitud = $jsonDetectado['codigo_solicitud'] ?? 500;

        // BLINDAJE 2: Aceptamos que la IA lo llame 'tipo_prestamo' o 'tipo_prevision'
        $tipoPrestamo  = $jsonDetectado['tipo_prestamo'] ?? $jsonDetectado['tipo_prevision'] ?? 1;

        $nomFallecido  = strtoupper($jsonDetectado['nombre_fallecido'] ?? '');
        $dniFallecido  = $jsonDetectado['dni_fallecido'] ?? '';

        // BLINDAJE 3: Aceptamos 'fecha_fallecido' o 'fecha_fallecimiento'
        $fechaFal      = $jsonDetectado['fecha_fallecido'] ?? $jsonDetectado['fecha_fallecimiento'] ?? '';

        $celular       = substr($jsonDetectado['celular'] ?? $telfDb, 0, 18);
        $correo        = substr($jsonDetectado['correo'] ?? $correoDb, 0, 100);

        // BLINDAJE 4: Filtramos los bancos y cuentas para que Oracle nunca falle (ORA-01722)
        $tipoBanco     = (int)preg_replace('/[^0-9]/', '', $jsonDetectado['codigo_banco'] ?? '0');
        $numCuenta     = substr(preg_replace('/[^0-9]/', '', $jsonDetectado['cuenta_bancaria']), 0, 21);

        $periodo       = date("Y");
        $estado        = '1';
        $usuarioSys    = 'VIRTUAL';
        $monto         = 0;

        // Inserción en Oracle
        $sqlInsert = "INSERT INTO SOLICITUDVIRTUAL (
                        ID, CIP, NOMBRECOMPLETO, NUMERODOCUMENTO, 
                        TIPOSOLICITUD, TIPOPRESTAMO, MONTOSOLICITADO, 
                        CORREO, TELEFONO, TIPOBANCO, NUMERODEPOSITO, 
                        ESTADO, FECHASOLICITUD, PERIODO, FECHAUSUARIO, CODIGOUSUARIO,
                        NOMBREFALLECIDO, DNIFALLECIDO, FECHAFALLECIDO
                      ) VALUES (
                        (SELECT NVL(MAX(ID),0)+1 FROM SOLICITUDVIRTUAL), 
                        :cip, :nombre, :dni,
                        :tiposol, :tipoprest, :monto,
                        :correo, :telf, :tipobanco, :numcuenta,
                        :estado, SYSDATE, :periodo, SYSDATE, :usersys,
                        :nomfal, :dnifal, TO_DATE(:fechafal, 'DD/MM/YYYY')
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

        // Las nuevas variables
        oci_bind_by_name($stmt, ":nomfal", $nomFallecido);
        oci_bind_by_name($stmt, ":dnifal", $dniFallecido);
        oci_bind_by_name($stmt, ":fechafal", $fechaFal);

        if (@oci_execute($stmt)) {
            $respuestaFinal = "✅ **¡Solicitud de Previsión Social Registrada!**\nLamentamos profundamente su pérdida. Un sectorista se comunicará a la brevedad al número $celular para continuar el trámite y brindarle el apoyo necesario.";
        } else {
            $e = oci_error($stmt);
            $respuestaFinal = "❌ Error al guardar en Oracle: " . $e['message'];
        }
        oci_free_statement($stmt);
    }
}


//CASO 5
if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'REGISTRAR_RECLAMO') {

    $tipoSolicitud = $jsonDetectado['codigo_solicitud']; // 997
    $tipoPrestamo  = $jsonDetectado['tipo_prestamo'];    // 1
    $observacion   = $jsonDetectado['observacion'];      // El texto del reclamo

    $celular       = substr($jsonDetectado['celular'] ?? $telfDb, 0, 18);
    $correo        = substr($jsonDetectado['correo'] ?? $correoDb, 0, 100);

    // Datos nulos/por defecto para reclamos según tu base de datos
    $monto         = 0;
    $tipoBanco     = null;
    $numCuenta     = '0';
    $periodo       = date("Y");
    $estado        = '1';
    $usuarioSys    = 'SOLWEB'; // Tal como se ve en tu imagen para los reclamos

    // Insert incluyendo la columna OBSERVACION
    $sqlInsert = "INSERT INTO SOLICITUDVIRTUAL (
                        ID, CIP, NOMBRECOMPLETO, NUMERODOCUMENTO, 
                        TIPOSOLICITUD, TIPOPRESTAMO, MONTOSOLICITADO, 
                        CORREO, TELEFONO, TIPOBANCO, NUMERODEPOSITO, 
                        ESTADO, FECHASOLICITUD, PERIODO, FECHAUSUARIO, CODIGOUSUARIO,
                        OBSERVACION
                      ) VALUES (
                        (SELECT NVL(MAX(ID),0)+1 FROM SOLICITUDVIRTUAL), 
                        :cip, :nombre, :dni,
                        :tiposol, :tipoprest, :monto,
                        :correo, :telf, :tipobanco, :numcuenta,
                        :estado, SYSDATE, :periodo, SYSDATE, :usersys,
                        :obs
                      )";

    $stmt = oci_parse($conn, $sqlInsert);

    // Bind de variables regulares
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

    // Bind de la observación
    oci_bind_by_name($stmt, ":obs", $observacion);

    if (@oci_execute($stmt)) {
        $respuestaFinal = "✅ **¡Tu reclamo ha sido registrado correctamente!**\nLamentamos los inconvenientes. Un representante revisará tu caso y se comunicará contigo al $celular.";
    } else {
        $e = oci_error($stmt);
        $respuestaFinal = "❌ Error al registrar el reclamo: " . $e['message'];
    }
    oci_free_statement($stmt);
}

oci_close($conn);

//-------------------------
// =======================================================
// INTERCEPTOR DE ACCIONES: CRONOGRAMA DE PAGOS SIMULADOS
// =======================================================
// IMPORTANTE: Aquí usamos $respuestaFinal que es tu variable real

if (preg_match('/\[ACCION:CRONOGRAMA\|TIPO:(.*?)\|MONTO:(.*?)\|CUOTAS:(.*?)\]/', $respuestaFinal, $matches)) {

    // Extraemos los 3 datos que recolectó Gemini
    $tipoPrestamo = trim($matches[1]);
    $monto = trim($matches[2]);
    $cuotas = trim($matches[3]);

    // Armamos la URL apuntando al archivo PDF externo que ya creaste
    $urlPdf = "cronograma_pdf.php?tipo=" . urlencode($tipoPrestamo) . "&monto=" . urlencode($monto) . "&cuotas=" . urlencode($cuotas);

    // Diseñamos un mensaje bonito con el botón HTML
    $mensajeAmigable = "¡Listo! He procesado tu solicitud. Aquí tienes la simulación para el préstamo **" . $tipoPrestamo . "** por **S/ " . number_format((float)$monto, 2) . "** a **" . $cuotas . " meses**.\n\n";

    $mensajeAmigable .= "<a href='" . $urlPdf . "' target='_blank' style='display: inline-block; background-color: #21409A; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; font-weight: bold; font-family: Arial, sans-serif; margin-top: 10px;'>📄 Descargar / Ver Cronograma PDF</a>";

    // Reemplazamos la etiqueta por nuestro botón amigable en la variable real
    $respuestaFinal = preg_replace('/\[ACCION:CRONOGRAMA(.*?)\]/', $mensajeAmigable, $respuestaFinal);
}
// =======================================================

// =======================================================
// INTERCEPTOR: CRONOGRAMA REAL MES A MES
// =======================================================
if (preg_match('/\[ACCION:VER_CRONOGRAMA_REAL\|PRESTAMO:(.*?)\]/', $respuestaFinal, $matches)) {

    $nombrePrestamo = trim($matches[1]);

    // Aquí es donde llamamos al PDF correcto que acabas de guardar
    $urlCronogramaReal = "cronograma_real_pdf.php?nsa=" . urlencode($id_socio) . "&prestamo=" . urlencode($nombrePrestamo);

    $mensajeReal = "¡Listo! He generado el Cronograma de Pagos oficial y detallado mes a mes para tu préstamo **" . $nombrePrestamo . "**.\n\n";
    $mensajeReal .= "<a href='" . $urlCronogramaReal . "' target='_blank' style='display: inline-block; background-color: #21409A; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; font-weight: bold; font-family: Arial, sans-serif; margin-top: 10px;'>📅 Descargar Cronograma Real PDF</a>";

    $respuestaFinal = preg_replace('/\[ACCION:VER_CRONOGRAMA_REAL(.*?)\]/', $mensajeReal, $respuestaFinal);
}



//-------------------------------------------------------



// Finalmente, enviamos $respuestaFinal (ya modificada) al frontend
echo json_encode(["respuesta" => $respuestaFinal, "ui_action" => $uiAction]);
// ---------------------------------------------------------
// FUNCIÓN CURL
// ---------------------------------------------------------
function consultarGemini($apiKey, $sistema, $usuario, $historialPrevio)
{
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
    $data = ["contents" => $contents];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_PROXY, '192.168.10.250:8080');
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        return "Error CURL: " . curl_error($ch);
    }
    curl_close($ch);

    $json = json_decode($response, true);
    // NUEVO: 1. Interceptar el límite de cuota (Error 429)
    if ($httpCode == 429) {
        return "Haz llegado al limite del plan gratuito de estudiantes, te recomiendo mejorar el plan de Gemini.";
    }

    if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
        return $json['candidates'][0]['content']['parts'][0]['text'];
    } else {
        // NUEVO: Imprimimos el código HTTP para saber qué falló
        return "❌ Error API (Código HTTP: $httpCode). Respuesta de Google: " . $response;
    }
}
?>
