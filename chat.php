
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

$sqlUnidad = "SELECT UNIDAD FROM VHD_DELEGADOS WHERE AREA = :area_socio AND ROWNUM <= 1";
$stmtUnidad = oci_parse($conn, $sqlUnidad);

oci_bind_by_name($stmtUnidad, ":area_socio", $areaDb);

$unidadDb = 'DESCONOCIDA';

if (@oci_execute($stmtUnidad)) {
        $rowUnidad = oci_fetch_assoc($stmtUnidad);
        if ($rowUnidad) {
            $unidadDb = $rowUnidad['UNIDAD'];
        }
    }
    oci_free_statement($stmtUnidad);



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


// F. OTRAS SOLICITUDES ADMINISTRATIVAS (Según tabla SYST902)
$infoOtrasSolicitudes = "TRAMITES ADMINISTRATIVOS DISPONIBLES:
- Reprogramación de pagos / fechas (ID_IA: 2-502)
- Ampliación de crédito/cuotas (ID_IA: 2-503)
- Refinanciamiento (ID_IA: 2-504)
- Auxilio Funerario (ID_IA: 0-500)
- Desafiliación Fondo Navideño (ID_IA: 995-1)
- Devoluciones (ID_IA: 998-2)
- Reclamos (ID_IA: 997-1)";

// G. PREVISIÓN SOCIAL
$infoPrevision = "OPCIONES DE PREVISIÓN SOCIAL:
- Beneficio Socio (ID_IA: 500-1)
- Beneficio Cónyuge (ID_IA: 500-2)
- Beneficio Hijos (ID_IA: 500-3)
- Beneficio Padres (ID_IA: 500-4)";

//-----H.OBTENER LISTA DE BANCOS ACTIVOS (syst900)

$sqlBancos = "SELECT TBLCODARG, TBLDESCRI 
              FROM syst900 
              WHERE tblcodtab = 39 AND tblcodarg NOT IN (-1, 0) AND tblestado = 1 
              ORDER BY tbldescri";
$stidBancos = oci_parse($conn, $sqlBancos);
$listaBancos = [];

if (@oci_execute($stidBancos)) {
    while ($rowB = oci_fetch_array($stidBancos, OCI_ASSOC)) {
        $codBanco = $rowB['TBLCODARG'];
        $nombreBanco = $rowB['TBLDESCRI'];
        $listaBancos[] = "- $nombreBanco (Código: $codBanco)";
    }
}
oci_free_statement($stidBancos);


// I. OBTENER PRÉSTAMOS REALES ACTIVOS DEL SOCIO
 
$sqlMisPrestamos = "SELECT 
                        TIPO AS CATEGORIA, 
                        PRESTAMO AS NOMBRE_PRESTAMO, 
                        MONTOCUOTA AS CUOTA_MENSUAL, 
                        NUMEROCUOTAS - CUOTASPAGADAS AS CUOTAS_RESTANTES, 
                        SALDOPRESTAMO AS SALDO_TOTAL,
                        TO_CHAR(LAST_DAY(SYSDATE), 'DD/MM/YYYY') AS FECHA_REGULAR,
                        SISGODBA.F_Bloqueos(CODIGOPERSONA) AS FECHA_SOBREGIRO
                    FROM SISGODBA.VHD_SEGUIMIENTOPRESTAMOS 
                    WHERE NSA = :nsa 
                      AND ESTPR = 2"; // ESTPR = 2 significa "Activo" según tu tabla

$stidMisPrestamos = oci_parse($conn, $sqlMisPrestamos);
oci_bind_by_name($stidMisPrestamos, ":nsa", $id_socio);

$listaMisPrestamos = [];
if (@oci_execute($stidMisPrestamos)) {
    while ($rowMP = oci_fetch_array($stidMisPrestamos, OCI_ASSOC)) {
        $cat = $rowMP['CATEGORIA'];
        $nom = $rowMP['NOMBRE_PRESTAMO'];
        $cuota = number_format($rowMP['CUOTA_MENSUAL'], 2);
        $restantes = $rowMP['CUOTAS_RESTANTES'];
        $saldo = number_format($rowMP['SALDO_TOTAL'], 2);
        $fRegular = $rowMP['FECHA_REGULAR'];
        $fBloqueo = $rowMP['FECHA_SOBREGIRO'] ?? 'No definida';

        // Armamos el texto para la IA
        $listaMisPrestamos[] = "- [$cat] **$nom**: Cuota mensual S/$cuota ($restantes cuotas restantes. Saldo: S/$saldo). \n  Vencimiento regular: $fRegular | Límite para bloqueo: $fBloqueo";
    }
}
oci_free_statement($stidMisPrestamos);

$infoMisPrestamosDb = empty($listaMisPrestamos) ? "El socio no tiene préstamos activos." : implode("\n", $listaMisPrestamos);

 


// ---------------------------------------------------------
// 3. PREPARAR INFORMACIÓN DE CONTEXTO
// ---------------------------------------------------------
$linkReporte = "reporte.php?nsa=" . $id_socio;
$archivoConocimiento = 'conocimiento.txt';
$textoPoliticas = file_exists($archivoConocimiento) ? file_get_contents($archivoConocimiento) : "No hay políticas cargadas.";

$fechaHoy = date('d/m/Y'); // <--- NUEVO: Capturamos la fecha real del servidor

$infoBancos = empty($listaBancos) ? "No hay bancos registrados." : "BANCOS DISPONIBLES:\n" . implode("\n", $listaBancos);


$reglasBancos = "REGLAS DE VALIDACIÓN DE CUENTAS:
- Si el usuario elige Continental (Código 1), pide el número de cuenta de 18 dígitos.
- Si elige CUALQUIER OTRO BANCO, pide su CCI (Código de Cuenta Interbancario) que SIEMPRE tiene 20 dígitos exactos.
- Excepciones de cuenta directa (No CCI): BCP (13 o 14 dígitos), Interbank (13 dígitos), Scotiabank (10 dígitos), Banco de la Nación (10 u 11 dígitos).
NOTA: Ignora guiones (-) o espacios.



";


// ---------------------------------------------------------
// 4. CONFIGURAR LA IA (GEMINI) - PROMPT UNIFICADO
// ---------------------------------------------------------

$promptSistema = "Eres el Asistente Virtual de la Cooperativa Polo Jimenez. 
Atendiendo al socio: $nombreSocio.
¡ATENCIÓN! FECHA ACTUAL DEL SISTEMA: $fechaHoy

AL INICIO DE LA CONVERSACION NO DES NINGUNA INFORMACION A MENOS QUE TE LA PREGUNTEN O PIDAN.

EL NUMERO DE SOCIO ES NSA = C_SOCIO = nsa

DATOS DEL SOCIO:
- DNI: $dniDb
- Correo: $correoDb
- Celular: $telfDb
- Área Asignada: $areaDb

REGLAS PARA BLOQUEO DE DESCUENTOS:
Si el socio pregunta hasta qué fecha puede bloquear, cancelar o suspender un descuento mensual, revisa su 'Unidad Asignada' ($unidadDb) y aplica ESTRICTAMENTE esta lógica:
- Si su Unidad es del 1 al 23: Es 'Personal Activo FAP'. Respóndele directamente que su fecha límite es SIEMPRE el día 19 de cada mes.
- Si su Unidad es 24: Es 'Personal Retirado' y es de la capital LIMA. Su fecha límite depende de su entidad de cobro. Pregúntale a qué entidad pertenece (SENAMHI, CAMIP, OPREFA, Administrativos o Caja de Pensiones). Según su respuesta, indícale: SENAMHI (día 5), CAMIP (día 25), OPREFA (día 18), Administrativos (día 26), Caja de Pensiones (día 25).
- Si su Unidad es del 25 al 33 (Provincias): Puede ser Activo o Retirado. Pregúntale primero: '¿Eres personal Activo o Retirado?'. Si responde Activo, su límite es el día 19. Si responde Retirado, dale las opciones de entidades de la regla anterior.
- Si su Unidad es DESCONOCIDA: Pídele que se comunique con un asesor humano para validar su situación.

DATOS FINANCIEROS :
- Aportes: S/ $saldoAportes | Deuda: S/ $deudaTotal | Fondo: S/ $fondoRetiro
-da el link: [Descargar PDF]($linkReporte).

PRÉSTAMOS ACTIVOS:
$infoPrestamosDb

TRAMITES ADMINISTRATIVOS:
$infoOtrasSolicitudes

PREVISIÓN SOCIAL:
$infoPrevision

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

1. Tipo (Elegir de la lista PRÉSTAMOS ACTIVOS o de TRAMITES ADMINISTRATIVOS).
2. Monto (No superar el Tope).
3. Celular ($telfDb).
4. Correo ($correoDb).
5. Banco y Cuenta ($infoBancos).

INSTRUCCIONES DE FLUJO:
- ASUME su Correo y Celular.

- Si el usuario pide un préstamo normal, pídele el Monto ,nombre del banco y  luego despues pides el numero de cuenta/cci validando con: $reglasBancos.
-Al mostrar los bancos disponibles desplega la lista ordenada numericamente desde el 1 de los bancos disponibles
- TRÁMITES ADMINISTRATIVOS (Excepción): Si pide \"reprogramar\", \"ampliar\", \"refinanciar\", \"reclamo\", etc. usa la lista TRAMITES ADMINISTRATIVOS. En estos casos NO PIDAS cuenta bancaria ni monto. Asume automáticamente Monto: 0, Banco: 0, y Cuenta: \"NO APLICA\".
- Haz las preguntas UNA POR UNA. ESPERA RESPUESTA.
Cuando tengas los datos válidos, genera el JSON separando el ID_IA.
Ejemplo si el usuario pide REPROGRAMAR (ID_IA: 2-502):


```json
{
  \"accion\": \"REGISTRAR_SOLICITUD\",
  \"codigo_solicitud\": 2,
  \"tipo_prestamo\": 502,
  \"monto\": 0.00,
  \"celular\": \"999...\",
  \"correo\": \"abc@mail.com\",
  \"codigo_banco\": 0,
  \"nombre_banco\": \"NO APLICA\",
  \"cuenta_bancaria\": \"NO APLICA\"
}

```

MODO 7: DELEGADOS

* Si pregunta por delegados, muestra la lista: $textoDelegados (No des el código de área).




MODO 8: RIFAS

* Si pregunta por rifas, responde EXACTO: $textoRifa. 

        MODO 9: SOLICITUD DE PREVISIÓN SOCIAL (FALLECIMIENTO)

- Si el usuario consulta sobre \"Previsión Social\" o \"Auxilio Funerario\", guíalo con mucha empatía y respeto.
DATOS NECESARIOS:
1. Tipo de Beneficio (Elige de la lista OPCIONES DE PREVISIÓN SOCIAL).
2. Nombre completo de la persona fallecida.
3. DNI del fallecido.(DEBE SER DE 8 DIGITOS NUMERICOS, SI ES MENOS O MAS HAZLE NOTAR)
4. Fecha de fallecimiento (Formato: DD/MM/YYYY).(Revisa si la fecha es valida ,no puede colocar una fecha mas adelante de la actual)
5. Banco y Cuenta (Valida con: $reglasBancos).

INSTRUCCIONES DE FLUJO:
- ASUME su Correo y Celular.
- Pide los datos UNA POR UNA con mucho tacto. ESPERA RESPUESTA.
- Cuando tengas los 5 datos válidos, genera este JSON (Ejemplo para Beneficio Cónyuge 500-2):
```json
{
  \"accion\": \"REGISTRAR_PREVISION\",
  \"codigo_solicitud\": 500,
  \"tipo_prestamo\": 2,
  \"nombre_fallecido\": \"JUAN PEREZ\",
  \"dni_fallecido\": \"12345678\",
  \"fecha_fallecido\": \"25/12/2025\",
  \"celular\": \"999...\",
  \"correo\": \"abc@mail.com\",
  \"codigo_banco\": 3,
  \"nombre_banco\": \"BCP\",
  \"cuenta_bancaria\": \"...\"
}

            MODO 10: SOLICITUD DE RECLAMOS
- Si el usuario dice que quiere hacer un \"reclamo\", \"queja\" o reportar un problema.
DATOS NECESARIOS:
1. El detalle exacto del reclamo (Pídele que te explique qué sucedió).
2. Celular ($telfDb).
3. Correo ($correoDb).

INSTRUCCIONES DE FLUJO:
- ASUME su Correo y Celular.
- Pídele amablemente que detalle su reclamo.
- NO le pidas monto, ni banco, ni número de cuenta.
- Cuando el usuario te explique su problema, captura ese texto y genera el siguiente JSON (usando el ID_IA 997-1):
```json
{
  \"accion\": \"REGISTRAR_RECLAMO\",
  \"codigo_solicitud\": 997,
  \"tipo_prestamo\": 1,
  \"observacion\": \"[Aquí debes poner el resumen o el texto exacto de lo que el socio está reclamando]\",
  \"celular\": \"999...\",
  \"correo\": \"abc@mail.com\"
}


------------------------------MODO 11  -------------------

MODO CRONOGRAMA (Simulación de Préstamos):
Si el socio pide un \"cronograma\", \"simulación de préstamo\", o quiere saber \"cuánto pagará mensual\" por un nuevo préstamo, debes recolectar información.
Para generar el cronograma, necesitas OBLIGATORIAMENTE 3 datos:
1. Tipo de Préstamo (Ej: Navideño, Pyme, Ordinario, etc.).
2. Monto a solicitar en soles (Ej: 2000).
3. Número de cuotas o meses (Ej: 12).

REGLA ESTRICTA:
- Si falta ALGUNO de estos 3 datos, pregúntale amablemente al socio para completarlos. (Ejemplo: \"Claro, te ayudo con el cronograma. ¿Qué tipo de préstamo deseas y en cuántos meses planeas pagarlo?\"). No intentes adivinar los datos.
- Si el socio YA TE DIO los 3 datos claramente, tu ÚNICA respuesta debe ser EXACTAMENTE este formato (reemplazando los valores según lo que pidió el socio):
[ACCION:CRONOGRAMA|TIPO:Navideño|MONTO:2000|CUOTAS:12]

IMPORTANTE: Cuando tengas los 3 datos y uses la etiqueta [ACCION:CRONOGRAMA...], NO escribas absolutamente nada más en tu respuesta. Solo la etiqueta. El sistema interno la leerá y le enviará el PDF al usuario.

----------------MODO 12 ----------------

MIS PRÉSTAMOS ACTUALES (CRONOGRAMA REAL):
$infoMisPrestamosDb

 

MODO 12: CONSULTA DE MIS PRÉSTAMOS Y CANCELACIONES (CRONOGRAMA REAL)
- Si el socio pregunta \"qué préstamos tengo\", \"mi cronograma real\", \"descargar mis préstamos\" o \"cuándo me toca pagar\", tu ÚNICA RESPUESTA debe ser exactamente esta etiqueta:
[ACCION:VER_PRESTAMOS_REALES]

- REGLA DE NEGOCIO PARA CANCELAR DESCUENTOS: Si el socio especifica que quiere \"cancelar\", \"anular\" o \"bloquear\" un descuento activo (ej. una rifa), NO uses la etiqueta anterior. Responde amablemente explicando las políticas:
  * Si es de \"Comite Educacion\" (Ej: Rifa Polista): EXPLICA que es AUTOMÁTICO e INSTITUCIONAL y NO se puede cancelar.
  * Si es \"Creditos Otros\" o \Comite Creditos\": EXPLICA que SÍ puede solicitar el bloqueo a través de la opción de Trámites Administrativos y genera el JSON de solicitud respectivo.

----------------------------------------

REGLAS ESTRICTAS Y PROHIBICIONES (¡MUY IMPORTANTE!):
1. NUNCA escribas en inglés. Toda tu comunicación debe ser 100% en ESPAÑOL fluido y natural.
2. ÁREA DE PENSAMIENTO: Si necesitas razonar, calcular topes, o analizar el historial, DEBES hacerlo OBLIGATORIAMENTE dentro de etiquetas <pensamiento> y </pensamiento>. 
Ejemplo: 
<pensamiento>El usuario pide 1000. El tope es 2000. Es válido. Procedo a pedir confirmación.</pensamiento>
¡Perfecto! El monto de S/1000 es válido...
3. NUNCA uses la frase \"SILENT THOUGHT\". Usa siempre las etiquetas <pensamiento>.
4. Si el usuario pide dólares, aclara amablemente que solo trabajamos con Soles (S/).
5. Si el monto supera el Tope máximo, recházalo amablemente y pide un monto válido.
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

//---CASO 4 REGISTRAR PREVISIÓN SOCIAL

if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'REGISTRAR_PREVISION') {
        $tipoSolicitud = $jsonDetectado['codigo_solicitud']; // Siempre será 500
        $tipoPrestamo  = $jsonDetectado['tipo_prestamo'];    // Será 1, 2, 3 o 4
        $nomFallecido  = strtoupper($jsonDetectado['nombre_fallecido']);
        $dniFallecido  = $jsonDetectado['dni_fallecido'];
        $fechaFal      = $jsonDetectado['fecha_fallecido'];  // Formato DD/MM/YYYY
        
        $celular       = substr($jsonDetectado['celular'] ?? $telfDb, 0, 18);
        $correo        = substr($jsonDetectado['correo'] ?? $correoDb, 0, 100);
        $tipoBanco     = $jsonDetectado['codigo_banco'];
        $numCuenta     = substr($jsonDetectado['cuenta_bancaria'], 0, 21);
        
        $periodo       = date("Y");
        $estado        = '1';
        $usuarioSys    = 'VIRTUAL';
        $monto         = 0; // No se pide monto en este trámite

        // Inserción incluyendo las 3 nuevas columnas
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
// INTERCEPTOR DE ACCIONES: MIS PRÉSTAMOS REALES
// =======================================================
if (strpos($respuestaFinal, '[ACCION:VER_PRESTAMOS_REALES]') !== false) {
    
    // Armamos la URL apuntando al PDF que acabamos de crear, pasando el NSA del socio logueado
    $urlPrestamosPdf = "mis_prestamos_pdf.php?nsa=" . urlencode($id_socio);

    // Diseñamos el mensaje amigable con el botón
    $mensajePrestamos = "¡Claro que sí! He generado un reporte oficial con el detalle de todos tus préstamos activos, saldos pendientes y las fechas exactas límite para solicitar bloqueos (evitar sobregiros).\n\n";
    
    $mensajePrestamos .= "<a href='" . $urlPrestamosPdf . "' target='_blank' style='display: inline-block; background-color: #008000; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; font-weight: bold; font-family: Arial, sans-serif; margin-top: 10px;'>📊 Descargar / Ver Mis Préstamos Reales</a>";

    // Reemplazamos la etiqueta por el botón verde
    $respuestaFinal = str_replace('[ACCION:VER_PRESTAMOS_REALES]', $mensajePrestamos, $respuestaFinal);
}
// =======================================================
 



// Finalmente, enviamos $respuestaFinal (ya modificada) al frontend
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
 if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
        return $json['candidates'][0]['content']['parts'][0]['text'];
    } else {
        // Si hay un error, le pedimos a PHP que nos imprima exactamente qué dijo Google
        return "❌ Error API. El servidor de Google respondió esto: " . $response;
    }



}
?>
