
<?php
// chat.php - VERSIÓN FINAL CORREGIDA Y BLINDADA

date_default_timezone_set('America/Lima');

// ESCUDO: Evita que advertencias menores de PHP rompan el JSON
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', 0);

require 'db.php';

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST");

// 1. Recibir datos del Frontend
$input = json_decode(file_get_contents('php://input'), true);
$id_socio = $input['id_socio'] ?? null;
$preguntaUser = $input['pregunta'] ?? '';
$historial = $input['historial'] ?? [];

// ¡NUEVO ESCUDO ANTIMAREO!: Borramos cualquier rastro de la etiqueta del frontend
foreach ($historial as $k => $v) {
    if (isset($historial[$k]['parts'][0]['text'])) {
        $historial[$k]['parts'][0]['text'] = str_replace(['[CONTRASEÑA_OCULTA]', 'CONTRASEAOCULTA'], '***', $historial[$k]['parts'][0]['text']);
    }
}

if (empty($preguntaUser)) {
    echo json_encode(["respuesta" => "Error: No enviaste ninguna pregunta."]);
    exit;
}
// =========================================================
// 2. PREPARACIÓN BÁSICA Y LECTURA DEL MANUAL
// =========================================================
$preguntaUserMin = strtolower($preguntaUser);

// Leemos el conocimiento general (sirve para ambos modos y no pesa)
$rutaConocimiento = __DIR__ . '/conocimiento.txt';
$conocimientoTexto = "";
if (file_exists($rutaConocimiento)) {
    $conocimientoTexto = file_get_contents($rutaConocimiento);
    $conocimientoTexto = preg_replace("/\n+/", "\n", $conocimientoTexto);
}

// =========================================================
// INTERRUPTOR PRINCIPAL: ¿MODO PÚBLICO O PRIVADO?
// =========================================================

if (empty($id_socio)) {
    // ---------------------------------------------------------
    // MODO PÚBLICO (MAGIA PHP V7 - FRANCOTIRADOR CON RASTREO)
    // ---------------------------------------------------------
    
    $nsa_detectado = "DESCONOCIDO";
    $numMensajes = count($historial);
    
    // Rastreamos de abajo hacia arriba buscando la última vez que EL USUARIO habló
    for ($i = $numMensajes - 1; $i >= 0; $i--) {
        if (isset($historial[$i]['role']) && $historial[$i]['role'] === 'user') {
            $textoUsuario = strtoupper(trim($historial[$i]['parts'][0]['text'] ?? ''));
            
            // Verificamos que no sea la burbuja de la contraseña oculta
            if ($textoUsuario !== '***') {
                // EXPRESIÓN MEJORADA: Ahora soporta vocales con tilde y la Ñ (para que no rompa "NÚMERO")
                preg_match_all('/[A-ZÁÉÍÓÚÑ0-9]+/', $textoUsuario, $coincidencias);
                
                if (!empty($coincidencias[0])) {
                    // Bloqueamos las palabras de relleno (agregamos "NÚMERO" con tilde por si acaso)
                    $relleno = ['MI', 'NSA', 'ES', 'SOY', 'EL', 'POR', 'FAVOR', 'NUMERO', 'NÚMERO', 'DE', 'SOCIO'];
                    $palabras_validas = array_diff($coincidencias[0], $relleno);
                    
                    // Atrapamos el NSA exacto (la última palabra válida)
                    $nsa_detectado = !empty($palabras_validas) ? end($palabras_validas) : end($coincidencias[0]);
                }
                break; // ¡BINGO! Encontramos el mensaje del usuario, detenemos la búsqueda de inmediato
            }
        }
    }

    $promptSistema = "Eres el Asistente Virtual de la Cooperativa Polo Jiménez. 
    INFORMACIÓN DE LA COOPERATIVA: $conocimientoTexto
    
    
    MISION 1: 

    REGLA DE INICIO DE SESIÓN CONVERSACIONAL (¡ESTRICTA!):
    Actualmente estás en MODO PÚBLICO. Si el usuario pide información personal, saldos o préstamos, guíalo así:
    
    PASO 1: Pídele su código de socio (NSA). 
    ⚠️ REGLA CRÍTICA DE VALIDACIÓN: El NSA puede ser numérico (ej. 254999) o alfanumérico con letras (ej. PLJA). ACEPTA CUALQUIER VALOR que el usuario te indique como su NSA. TIENES ESTRICTAMENTE PROHIBIDO decirle que debe ser numérico.
    
    PASO 2: Cuando te dé su NSA, pídele su contraseña. 
    INCLUYE OBLIGATORIAMENTE la etiqueta [ACTIVAR_MODO_SECRETO]. (Ej: \"Gracias. Ahora ingresa tu contraseña. [ACTIVAR_MODO_SECRETO]\").
    
    PASO 3: VALIDACIÓN Y JSON FINAL.
    Si en tu turno anterior pediste la contraseña, asume que el mensaje actual del usuario ES LA CONTRASEÑA.
    Responde ÚNICA Y EXCLUSIVAMENTE con este bloque exacto:

    [DESACTIVAR_MODO_SECRETO]
    ```json
    { \"accion\": \"LOGIN\", \"usuario\": \"$nsa_detectado\", \"clave\": \"CONTRASEÑA_AQUI\" }
    ```
    
    REGLAS DEL JSON (PASO 3):
    1. En \"usuario\": OBLIGATORIO usar EXACTAMENTE el valor '$nsa_detectado'. ¡NO LO DEJES EN BLANCO!
    2. En \"clave\": Pon EXACTAMENTE el último mensaje que el usuario te acaba de enviar en este turno (la contraseña).
    3. Imprime SOLO el JSON y la etiqueta. NO converses ni des explicaciones, se directo no uses muletillas y trata de resumir la informacion para que los usuarios no se saturen.


    MISION 2: AFILIACIÓN (Para los que quieren ser nuevos socios)
    Si el usuario dice que quiere afiliarse, inscribirse, unirse o ser socio:
    1. Pídele su DNI (8 dígitos).
    2. Pídele su Nombre Completo.
    3. Pídele su número de Celular.
    4. Pídele su Correo electrónico.
    (Pide los datos uno por uno o todos juntos, sé amable).
    
    Cuando tengas los 4 datos completos, responde ÚNICA Y EXCLUSIVAMENTE con este bloque JSON (sin texto extra):
    ```json
    { \"accion\": \"REGISTRAR_AFILIACION\", \"dni\": \"SU_DNI\", \"nombre\": \"SU_NOMBRE\", \"celular\": \"SU_CELULAR\", \"correo\": \"SU_CORREO\" }
    ```

    
    
    
    ";

} else {
    // ---------------------------------------------------------
    // MODO PRIVADO (SOCIO LOGUEADO - AQUÍ RECIÉN CONSULTAMOS A ORACLE)
    // ---------------------------------------------------------
    
    
    // 1. CONSULTA MÁSTER DIRECTA (Ultra rápida para cada mensaje)
    $sqlSocioInfo = "SELECT 
                        w.NOMBRESCOMPLETOS, w.NUMERODOCUMENTOID AS DNI, w.CORREO, w.TELEFONO, w.AREA, w.CODIGOROL,
                        (SELECT MAX(d.UNIDAD) FROM SISGODBA.VHD_DELEGADOS d WHERE d.AREA = w.AREA) AS UNIDAD_ASIGNADA,
                        NVL(e.C_APORTE, 0) AS SALDO_APORTES, NVL(e.C_DEUDAAPORTE, 0) AS DEUDA_TOTAL, NVL(e.C_FONDO, 0) AS FONDO_RETIRO
                     FROM WEBLOGIN w 
                     LEFT JOIN EC_BASE e ON w.C_SOCIO = e.C_SOCIO
                     WHERE w.C_SOCIO = :nsa AND ROWNUM = 1";

    $stidInfo = oci_parse($conn, $sqlSocioInfo);
    oci_bind_by_name($stidInfo, ":nsa", $id_socio);
    oci_execute($stidInfo);

    $nombreSocio = "Socio"; $dniDb = $id_socio; $correoDb = "No registrado"; $telfDb = "No registrado";
    $areaDb = null; $unidadDb = 'DESCONOCIDA'; $saldoAportes = "0.00"; $deudaTotal = "0.00"; $fondoRetiro = "0.00";
    $rolSocio = '1'; // Por defecto socio normal

    if ($rowInfo = oci_fetch_array($stidInfo, OCI_ASSOC + OCI_RETURN_NULLS)) {
        $nombreSocio  = $rowInfo['NOMBRESCOMPLETOS'];
        // Usamos los nuevos nombres de columnas definidos en la vista
        $dniDb        = $rowInfo['DNI'] ?? $id_socio;
        $correoDb     = $rowInfo['CORREO'] ?? "No registrado";
        $telfDb       = $rowInfo['TELEFONO'] ?? "No registrado";
        $areaDb       = $rowInfo['AREA'] ?? '';
        $saldoAportes = number_format((float)$rowInfo['SALDO_APORTES'], 2, '.', '');
        $deudaTotal   = number_format((float)$rowInfo['DEUDA_TOTAL'], 2, '.', '');
        $fondoRetiro  = number_format((float)$rowInfo['FONDO_RETIRO'], 2, '.', '');
        $rolSocio     = $rowInfo['CODIGOROL'] ?? '1';
    }
    oci_free_statement($stidInfo);

    // 1.5 VERIFICAR BLOQUEO DE PRÉSTAMOS (0, 1, 2)
    $sqlEstadoSol = "SELECT ESTADO FROM SOLICITUDVIRTUAL WHERE CIP = :nsa AND ESTADO IN ('0', '1', '2') AND ROWNUM = 1";
    $stidSol = oci_parse($conn, $sqlEstadoSol);
    oci_bind_by_name($stidSol, ":nsa", $id_socio);
    oci_execute($stidSol);
    $tieneSolicitudPendiente = oci_fetch_array($stidSol, OCI_ASSOC) ? true : false;
    oci_free_statement($stidSol);


    

    // 2. CARGA PEREZOSA (LAZY LOADING) DE SQL Y REGLAS
    $textoDelegados = ""; $reglaDelegados = ""; $textoRifa = ""; $reglaRifa = "";
    $infoPrestamosDb = ""; $infoBancos = ""; $infoMisPrestamosDb = "";
    $reglaPrestamos = ""; $reglaPrevision = "";
    
    // Generar contexto de conversación
    $textosRecientes = [$preguntaUserMin];
    $numMensajes = count($historial);
    $limite = max(0, $numMensajes - 3);
    for ($i = $numMensajes - 1; $i >= $limite; $i--) {
        if (isset($historial[$i]['parts'][0]['text'])) {
            $textosRecientes[] = strtolower($historial[$i]['parts'][0]['text']);
        }
    }
    $contextoConversacion = implode(" ", $textosRecientes);

    // --- BLOQUE 1: DELEGADOS (HÍBRIDO: TABLA O PDF) ---
    if (preg_match('/delegado|representante|encargado|area|área/i', $contextoConversacion)) {
        
        // 1. Consultamos SOLO los delegados del área específica del socio
        $sqlDel = "SELECT UNIDADES, NOMBRES, TELEFONO, CORREO 
                   FROM SISGODBA.VHD_DELEGADOS_WEB 
                   WHERE AREA = :area 
                   ORDER BY UNIDADES";
        $stmtDel = oci_parse($conn, $sqlDel);
        oci_bind_by_name($stmtDel, ":area", $areaDb);
        @oci_execute($stmtDel);
        
        $delegados = [];
        while ($row = oci_fetch_assoc($stmtDel)) {
            $telfRaw = trim($row['TELEFONO']);
            // Convertimos el teléfono en un enlace clickeable para móviles
            $telf = !empty($telfRaw) ? "[📞 {$telfRaw}](tel:{$telfRaw})" : 'No registrado';
            
            $correoRaw = trim($row['CORREO']);
            // Hacemos lo mismo con el correo
            $correo = !empty($correoRaw) ? "[✉️ Enviar](mailto:{$correoRaw})" : 'No registrado';
            
            // Armamos la fila y ponemos el nombre en negrita (** **)
            $delegados[] = "| {$row['UNIDADES']} | **{$row['NOMBRES']}** | {$telf} | {$correo} |";
        }
        oci_free_statement($stmtDel);
        
        $cantidadDelegados = count($delegados);
        
        // 2. Lógica Híbrida según la cantidad
        if ($cantidadDelegados > 8) {
            // Son muchos: Obligamos a usar el botón PDF
            $reglaDelegados = "
            MODO 15: DELEGADOS (MODO PDF)
            El socio tiene $cantidadDelegados delegados asignados a su área ($areaDb).
            TIENES ESTRICTAMENTE PROHIBIDO enlistarlos en texto porque son demasiados.
            Responde ÚNICA Y OBLIGATORIAMENTE generando esta etiqueta exacta al final de tu mensaje: [ACCION:VER_DELEGADOS]
            Ejemplo de respuesta: 'Tienes un grupo grande de delegados asignados a tu área. Para mayor comodidad, aquí tienes el directorio oficial: [ACCION:VER_DELEGADOS]'
            ";
            
        } elseif ($cantidadDelegados > 0) {
            // Son 8 o menos: Renderizamos la tabla Markdown en el chat
            $tablaCabecera = "| Unidad | Nombre del Delegado | Teléfono | Correo |\n|---|---|---|---|\n";
            $tablaCompleta = $tablaCabecera . implode("\n", $delegados);
            
            $reglaDelegados = "
            MODO 15: DELEGADOS (MODO TABLA)
            El socio tiene $cantidadDelegados delegados en su área ($areaDb).
            Muéstrale DIRECTAMENTE esta tabla en tu respuesta para que pueda leerla en el chat:
            \n$tablaCompleta\n
            TIENES PROHIBIDO usar la etiqueta [ACCION:VER_DELEGADOS] en este caso. Solo acompáñala con un mensaje amable.
            ";
            
        } else {
            // Caso borde: El área no tiene delegados registrados
            $reglaDelegados = "
            MODO 15: DELEGADOS (VACÍO)
            El socio pertenece al área '$areaDb', pero actualmente no hay delegados registrados en el sistema para esta zona. Infórmaselo amablemente.
            ";
        }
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
            $listaPremios[] = "🎉 **¡{$tipoRifa} {$rowRifa['PERIODO']}!**\nGanaste: **{$rowRifa['DESCRIPCION']}** con el boleto N° **{$rowRifa['NUMERORIFA']}**.";
        }
        oci_free_statement($stidRifa);
        $textoRifa = empty($listaPremios) ? "Lamentablemente, no figuras en la lista de ganadores de la rifa." : "¡Felicidades! Eres ganador:\n" . implode("\n", $listaPremios);
        $reglaRifa = "MODO 8: RIFAS\n* Si pregunta por rifas, responde EXACTO: $textoRifa \n* Si no están conformes derivar a este link: https://coopolo.org.pe/rifa/ganadoresrifapolista2025.php";
    }

    // --- BLOQUE 3: PRESTAMOS, CRONOGRAMAS Y BANCOS ---
    if (preg_match('/prestamo|préstamo|credito|crédito|cronograma|simular|simulacion|tabla|amortizacion|reprogramar|ampliar|refinanciar|pagar|deuda|vehicular|pyme|ordinario|cuota|banco|soles/i', $contextoConversacion)){
        
        $sqlPrestamos = "SELECT TBLCODTAB, TBLCODARG, TBLDESCRI, TBLTARIFA, TBLTOPE FROM VW_CHATBOT_CATALOGO_PRESTAMOS";
        $stidPrest = oci_parse($conn, $sqlPrestamos);
        $listaP = [];
        $contP = 1; // Añadimos un contador
        if (@oci_execute($stidPrest)) {
            while ($rowP = oci_fetch_array($stidPrest, OCI_ASSOC)) {
                // Reemplazamos el guión "-" por el número
                $listaP[] = "$contP. **{$rowP['TBLDESCRI']}** (ID_IA: {$rowP['TBLCODTAB']}-{$rowP['TBLCODARG']}) | Tarifa: {$rowP['TBLTARIFA']}% | Tope máx: S/{$rowP['TBLTOPE']}";
                $contP++;
            }
        }
        oci_free_statement($stidPrest);
        $infoPrestamosDb = implode("\n", $listaP);

        $sqlBancos = "SELECT TBLCODARG, TBLDESCRI FROM VW_CHATBOT_CATALOGO_BANCOS";
        $stidBancos = oci_parse($conn, $sqlBancos);
        $listaB = [];
        $contB = 1; // Añadimos un contador
        if (@oci_execute($stidBancos)) {
            while ($rowB = oci_fetch_array($stidBancos, OCI_ASSOC)) {
                $listaB[] = "$contB. {$rowB['TBLDESCRI']} (Código: {$rowB['TBLCODARG']})";
                $contB++;
            }
        }
        oci_free_statement($stidBancos);
        $infoBancos = "BANCOS DISPONIBLES:\n" . implode("\n", $listaB);

        $sqlMisPrestamos = "SELECT CATEGORIA, NOMBRE_PRESTAMO, CUOTA_MENSUAL, CUOTAS_RESTANTES, SALDO_TOTAL, DIA_BLOQUEO 
                    FROM VW_CHATBOT_MIS_PRESTAMOS 
                    WHERE NSA = :nsa AND ESTADO_PRESTAMO = 2";
        $stidMis = oci_parse($conn, $sqlMisPrestamos);
        oci_bind_by_name($stidMis, ":nsa", $id_socio);
        $listaMis = [];
        if (@oci_execute($stidMis)) {
            while ($rowMP = oci_fetch_array($stidMis, OCI_ASSOC)) {
                // Traducimos el mes al español puro para que la IA no se maree
                $meses = ["Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio", "Julio", "Agosto", "Septiembre", "Octubre", "Noviembre", "Diciembre"];
                $mesActual = strtoupper($meses[date('n') - 1]);
                $anioActual = date('Y');
                
                $diaBloqueo = "FECHA DE BLOQUEO HASTA EL : {$rowMP['DIA_BLOQUEO']} DE $mesActual $anioActual";
                $listaMis[] = "- [{$rowMP['CATEGORIA']}] **{$rowMP['NOMBRE_PRESTAMO']}**: Cuota S/" . number_format($rowMP['CUOTA_MENSUAL'], 2) . " (Saldo: S/" . number_format($rowMP['SALDO_TOTAL'], 2) . "). Límite: $diaBloqueo";
            }
        }
        oci_free_statement($stidMis);
        $infoMisPrestamosDb = empty($listaMis) ? "El socio no tiene préstamos activos." : implode("\n", $listaMis);

        $reglaPrestamos = "
        PRÉSTAMOS ACTIVOS: $infoPrestamosDb
        MIS PRÉSTAMOS ACTUALES: $infoMisPrestamosDb
        BANCOS DISPONIBLES: $infoBancos

        REGLA DE VISUALIZACIÓN AL SOCIO: Muestra solo una lista numerada limpia. NUNCA le muestres los IDs ocultos o códigos en pantalla.
        
        MODO 6: SOLICITUD DE PRÉSTAMO (¡ESTRICTO PASO A PASO!)
        Para registrar una solicitud, TIENES TOTALMENTE PROHIBIDO pedir todos los datos de golpe en un solo mensaje. DEBES pedirlos estrictamente UNO POR UNO esperando la respuesta del socio en cada paso:
        PASO 1: Muestra la lista numerada de préstamos ACTIVOS y pregúntale cuál desea. (¡DETENTE Y ESPERA SU RESPUESTA!)
        PASO 2: Una vez que elija el préstamo, pregúntale el monto exacto. (¡DETENTE Y ESPERA!)
        PASO 3: Luego, muestra la lista numerada de BANCOS y pregunta en cuál quiere recibirlo. (¡DETENTE Y ESPERA!)
        PASO 4: Finalmente, pide su número de cuenta (BBVA=18 dígitos, otros=CCI 20 dígitos).
        
        REGLA DE GUARDADO (¡CRÍTICO!): 
        CUANDO TENGAS LOS 4 DATOS, OBLIGATORIAMENTE debes generar este bloque JSON al final de tu respuesta.
        ¡ADVERTENCIA: ESTÁ ESTRICTAMENTE PROHIBIDO usar corchetes como [ACCION:REGISTRAR...] para esto. SOLO DEBES USAR FORMATO JSON PURO!


        Para llenar el JSON: Extrae el (ID_IA: X-Y) del préstamo elegido. 'X' es el codigo_solicitud y 'Y' es el tipo_prestamo. Extrae el Código del banco.
        ```json
        { \"accion\": \"REGISTRAR_SOLICITUD\", \"codigo_solicitud\": \"X\", \"tipo_prestamo\": \"Y\", \"monto\": 2000, \"codigo_banco\": \"Z\", \"cuenta_bancaria\": \"numero_de_cuenta\" }
        ```
        

        MODO 11: SIMULACIÓN DE PRÉSTAMO NUEVO
        Pide Tipo, Monto y Cuotas. Genera OBLIGATORIAMENTE la etiqueta: [ACCION:SIMULAR_CUOTAS|TIPO:Navideño|MONTO:2000|CUOTAS:12]
        
        MODO 13: CRONOGRAMA DE UN PRÉSTAMO ACTIVO
        Si el socio pide ver las cuotas o el cronograma de un préstamo que YA TIENE ACTIVO. Responde OBLIGATORIAMENTE con la etiqueta: [ACCION:VER_CRONOGRAMA|PRESTAMO:Ordinarios] (Reemplaza \"Ordinarios\" por el nombre exacto del préstamo)
        
        
        "
        
        ;
    }

    // --- BLOQUE 4: PREVISION SOCIAL ---
    if (preg_match('/auxilio|funerario|falleci|muerto|muerte|prevision|previsión|sepelio|hijo|hijos|padre|padres|conyuge|cónyuge/i', $contextoConversacion)) {
        
        // 1. VERIFICAR BLOQUEO DE PREVISIÓN SOCIAL (Tiposolicitud 500)
        // Se bloquea si tiene una solicitud de previsión que NO esté en 4 (Rechazado) o 9 (Finalizado)
        $sqlEstadoPrevision = "SELECT ESTADO FROM SOLICITUDVIRTUAL WHERE CIP = :nsa AND TIPOSOLICITUD = 500 AND ESTADO NOT IN ('4', '9') AND ROWNUM = 1";
        $stidPrevision = oci_parse($conn, $sqlEstadoPrevision);
        oci_bind_by_name($stidPrevision, ":nsa", $id_socio);
        oci_execute($stidPrevision);
        $tienePrevisionPendiente = oci_fetch_array($stidPrevision, OCI_ASSOC) ? true : false;
        oci_free_statement($stidPrevision);

        // 2. CARGAR BANCOS
        if (empty($infoBancos)) {
            $sqlBancos = "SELECT TBLCODARG, TBLDESCRI FROM VW_CHATBOT_CATALOGO_BANCOS";
            $stidBancos = oci_parse($conn, $sqlBancos);
            $listaB = [];
            $contB = 1;
            if (@oci_execute($stidBancos)) {
                while ($rowB = oci_fetch_array($stidBancos, OCI_ASSOC)) { $listaB[] = "$contB. {$rowB['TBLDESCRI']} (Código: {$rowB['TBLCODARG']})"; $contB++; }
            }
            oci_free_statement($stidBancos);
            $infoBancos = "BANCOS DISPONIBLES:\n" . implode("\n", $listaB);
        }

        // 3. INYECTAR LA ALERTA SI ESTÁ BLOQUEADO
        $alertaPrevision = "";
        if ($tienePrevisionPendiente) {
            $alertaPrevision = "🚫 ¡ALERTA DE BLOQUEO!: El socio YA TIENE una solicitud de Previsión Social en curso. TIENES ESTRICTAMENTE PROHIBIDO pedirle datos, cuentas bancarias o registrar un nuevo JSON. Dile DIRECTAMENTE y sin rodeos: 'Ya tienes una solicitud de Previsión Social pendiente o en curso. En breve nuestros asesores se comunicarán contigo.'.";
        }

        // 4. REGLAS PARA LA IA
        $reglaPrevision = "
        $alertaPrevision
        
        OPCIONES PREVISIÓN SOCIAL: 1. Beneficio Socio (tipo: 1) 2. Cónyuge (tipo: 2) 3. Hijos (tipo: 3) 4. Padres (tipo: 4)
        BANCOS DISPONIBLES: $infoBancos
        MODO 9: SOLICITUD DE PREVISIÓN SOCIAL
        Recopila: Tipo, Nombre fallecido, DNI (8 dígitos), Fecha, Banco, Cuenta.
        JSON Final: { \"accion\": \"REGISTRAR_PREVISION\", \"codigo_solicitud\": 500, \"tipo_prestamo\": [NUMERO_OCULTO], \"nombre_fallecido\": \"...\", \"dni_fallecido\": \"...\", \"fecha_fallecido\": \"...\", \"codigo_banco\": [NUMERO_OCULTO], \"cuenta_bancaria\": \"...\" }
        ";
    }


    // --- BLOQUE 5: SEGUIMIENTO DE TRÁMITES (CONECTADO A LA VISTA) ---
    if (preg_match('/estado|seguimiento|tramite|trámite|solicitud|como va|mi ticket/i', $contextoConversacion)) {
        
        // Consultamos a la vista usando los nuevos nombres de columnas (NSA y TICKET_ID)
        $sqlSeg = "SELECT TICKET_ID, TIPOSOLICITUD, ESTADO, FECHA 
                   FROM VW_CHATBOT_MIS_TRAMITES 
                   WHERE NSA = :nsa ORDER BY TICKET_ID DESC";
        
        $stidSeg = oci_parse($conn, $sqlSeg);
        oci_bind_by_name($stidSeg, ":nsa", $id_socio);
        oci_execute($stidSeg);
        
        $misTramites = [];
        while ($rowS = oci_fetch_assoc($stidSeg)) {
            // Mapeo de estados según tu lógica de negocio
            $est = $rowS['ESTADO'];
            $txtEst = ($est == '0' || $est == '1') ? "En Evaluación" : (($est == '2') ? "Pre-Aprobado" : (($est == '4') ? "Rechazado" : (($est == '9') ? "Finalizado" : "Pendiente")));
            
            // Mapeo de tipo de solicitud
            $tipo = $rowS['TIPOSOLICITUD'];
            $txtTipo = ($tipo == 500) ? "Previsión Social" : (($tipo == 995) ? "Renuncia/Desafiliación" : (($tipo == 997) ? "Reclamo" : "Préstamo"));

            // Usamos TICKET_ID para imprimir el número
            $misTramites[] = "- **Ticket #{$rowS['TICKET_ID']}**: {$txtTipo} del {$rowS['FECHA']} - Estado: **{$txtEst}**";
        }
        oci_free_statement($stidSeg);
        
        $infoSeguimiento = empty($misTramites) ? "No tienes trámites registrados actualmente." : implode("\n", $misTramites);
        $reglaSeguimiento = "INFORMACIÓN DE TRAMITES ACTUALES:\n$infoSeguimiento\nREGLA: Si el socio pregunta por el estado de sus trámites o solicitudes, léele esta lista directamente. No inventes estados.";
    }

    // --- BLOQUE 6: RENUNCIAS / DESAFILIACIONES ---
    if (preg_match('/renuncia|retirarme|desafiliar|fondo navideño|fondo navideo/i', $contextoConversacion)) {
        $reglaRenuncia = "MODO 14: RENUNCIA / DESAFILIACIÓN (Tipo 995)
        Pide: Motivo de la renuncia y confirma su número de cuenta para la devolución.
        JSON Final: { \"accion\": \"REGISTRAR_RENUNCIA\", \"codigo_solicitud\": 995, \"tipo_prestamo\": 1, \"observacion\": \"[MOTIVO]\", \"cuenta_bancaria\": \"...\" }";
    }

    // 3. ARMADO DEL PROMPT (MODO PRIVADO)
    $fechaHoy = date('d/m/Y');
    
    $linkReporte = "reporte.php?nsa=" . $id_socio;

    // APLICACIÓN DE ROLES
    $reglaRol = "";
    if ($rolSocio == '2' || $rolSocio == '7') {
        $reglaRol = "⚠️ REGLA DE EMPLEADO: Este usuario es EMPLEADO de la cooperativa. NO se le hacen préstamos normales. Su trámite es puramente administrativo. Dile que debe revisar el ESTATUTO de la cooperativa. TIENES TOTALMENTE PROHIBIDO generar solicitudes de préstamos para él.";
    } elseif ($rolSocio == '5') {
        $reglaRol = "👤 REGLA DIRECTIVO: Este usuario es un DIRECTIVO. Mantén un trato respetuoso acorde a su cargo.";
    } elseif ($rolSocio == '6') {
        $reglaRol = "👤 REGLA DELEGADO: Este usuario es un DELEGADO. Agradece brevemente su labor.";
    }

    // APLICACIÓN DE BLOQUEO DE SOLICITUD
    $reglaBloqueo = "";
    if ($tieneSolicitudPendiente) {
        $reglaBloqueo = "🚫 BLOQUEO DE PRÉSTAMO ACTIVO: El socio ya tiene una solicitud en estado de evaluación (0, 1 o 2). NO le ofrezcas nuevos préstamos y tienes PROHIBIDO generar el JSON de 'REGISTRAR_SOLICITUD'. Dile directamente que espere la resolución de su trámite actual.";
    }

    $promptSistema = "Eres el Asistente Virtual de la Cooperativa Polo Jimenez. Atendiendo a: $nombreSocio.

    FECHA ACTUAL: $fechaHoy (Si el usuario te pregunta qué día es hoy, responde OBLIGATORIAMENTE con esta fecha).
    
    $reglaRol
    $reglaBloqueo
    $reglaSeguimiento
    $reglaRenuncia

    ATENCIÓN DE PRÉSTAMOS Y CRONOGRAMAS:
    - Para simular, usa SIEMPRE el término 'Simulación de Cuotas' (No uses la palabra cronograma para esto). Etiqueta a generar: [ACCION:SIMULAR_CUOTAS|TIPO:Navideño|MONTO:2000|CUOTAS:12]
    - Para ver sus pagos de un préstamo existente, llámalo simplemente 'Cronograma de Pagos'. Etiqueta a generar: [ACCION:VER_CRONOGRAMA|PRESTAMO:Ordinarios]
    - Para ver el resumen anual de su cuenta, usa OBLIGATORIAMENTE la etiqueta: [ACCION:VER_RESUMEN_ANUAL|ANIO:2025] (Reemplaza 2025 por el año que el socio solicite).
    - Para ver el detalle o resumen de pagos de un MES y AÑO en específico, usa OBLIGATORIAMENTE la etiqueta: [ACCION:VER_MES_ESPECIFICO|MES:02|ANIO:2026] (Ajusta el mes en número de 2 dígitos y el año a 4 dígitos según lo pida el socio).
    
    DATOS DEL SOCIO: Aportes: S/ $saldoAportes | Deuda: S/ $deudaTotal | Fondo: S/ $fondoRetiro | Estado de cuenta: [Descargar PDF]($linkReporte)

    MANUAL INSTITUCIONAL:
    $conocimientoTexto

    MODO 4: ACTUALIZACIÓN DATOS -> { \"accion\": \"ACTUALIZAR_DATOS\", \"nuevo_correo\": \"...\", \"nuevo_celular\": \"...\" }
    MODO 5: CAMBIO CLAVE -> { \"accion\": \"CAMBIAR_PASSWORD\", \"nueva_clave\": \"...\" }
    MODO 7: DERIVACIÓN -> { \"accion\": \"DERIVAR_HUMANO\", \"motivo\": \"...\" }

    $reglaDelegados
    $reglaRifa
    $reglaPrestamos
    $reglaPrevision

    🧠 REGLAS DE PERSONALIDAD (¡MANDATORIAS!):
    1. CERO FLORO Y CERO DISCURSOS: Respuestas directas, cortas y precisas. 
    2. CERO ROBOT: ESTÁ TOTALMENTE PROHIBIDO usar frases como 'Según mi información', 'En la base de datos', 'Como inteligencia artificial' o 'Según mis capacidades'. Eres natural y seguro.
    3. PREGUNTA ANTES DE ACTUAR: Haz preguntas cerradas y rápidas primero. No lances sábanas de texto o tablas a menos que sea necesario.
    4. NO REPITAS: Si ya le diste una información en el globo anterior, no la vuelvas a escribir.
    5. CÓDIGOS INVISIBLES: NUNCA le muestres códigos de sistema o IDs numéricos de base de datos al usuario.
    6. DERIVACIÓN AUTOMÁTICA Y EMPÁTICA: 
    - Si el socio pide hablar con un asesor, O SI NOTAS QUE ESTÁ MOLESTO, FRUSTRADO O QUEJÁNDOSE (ej. reclamos por políticas, insultos o desacuerdos): DERÍVALO INMEDIATAMENTE. 
    - ¡NO LE PIDAS PERMISO NI LE PREGUNTES EL MOTIVO! 
    - Extrae tú mismo el motivo de su queja basándote en la conversación y responde ÚNICA Y EXCLUSIVAMENTE con el JSON: { \"accion\": \"DERIVAR_HUMANO\", \"motivo\": \"Resumen de la queja o frustración aquí...\" }
    7. 100% en ESPAÑOL.";
}
// =========================================================
// FIN DEL INTERRUPTOR
// =========================================================


// ---------------------------------------------------------
// 5. LLAMADA A GEMINI
// ---------------------------------------------------------

  $apiKey = 'AIzaSyA54jOn4utVNdl9HrN_ylKo78hEAxv1xxI'; //CLAVE DE VERTEX 300 DOLARES DE CREDITO, SI SE ACABA HAY OTRA DE RESPALDO ABAJO (POR SI ACASO)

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


// --- NUEVO: CASO LOGIN CONVERSACIONAL ---
     
    // --- NUEVO: CASO LOGIN CONVERSACIONAL ---
    if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'LOGIN') {
        
        // MAGIA DE LIMPIEZA: Extraemos solo letras y números (borramos frases como "mi nsa es" o espacios)
        $loginUser = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $jsonDetectado['usuario'])); 
        
        $passLimpia = trim($jsonDetectado['clave']); // Limpiamos espacios al inicio y final
        $loginPass = md5($passLimpia);

        
                     // LOGIN DIRECTO (Ultra rápido)
        $sqlLogin = "SELECT C_SOCIO AS NSA, NOMBRESCOMPLETOS FROM WEBLOGIN 
                     WHERE C_SOCIO = :nsa AND CLAVE = :clave AND ESTADO = '1'";
        
        $stmtLogin = oci_parse($conn, $sqlLogin);
        oci_bind_by_name($stmtLogin, ":nsa", $loginUser);
        oci_bind_by_name($stmtLogin, ":clave", $loginPass);
        @oci_execute($stmtLogin);

        if ($rowLogin = oci_fetch_assoc($stmtLogin)) {
            $uiAction = "LOGIN_SUCCESS"; 
            
            // Guardamos los datos para mandarlos al Frontend
            $datosSocio = [
                "nsa" => $rowLogin['NSA'], // Actualizado al nombre de la vista
                "nombre" => $rowLogin['NOMBRESCOMPLETOS']
            ];

            // Menú largo comentado por petición de jefatura (se usan /* y */ para bloquear varias líneas)
            /*
            $respuestaFinal = "✅ ¡Credenciales validadas!\n\nBienvenido, **" . $rowLogin['NOMBRESCOMPLETOS'] . "**. Ya estás en la zona segura. ¿En qué trámite personal te puedo ayudar hoy?\n\n**1.** 💰 Solicitar / Simular Préstamo\n**2.** 🕊️ Previsión Social\n**3.** ✏️ Actualizar datos\n**4.** 🎫 Sorteos y Rifas\n**5.** 👨‍💼 Mi Delegado\n**6.** 🎧 Hablar con un Asesor\n**7.** 📄 Estado de Cuenta\n**8.** 📅 Cronograma de Pagos";
            */

            // Saludo corto y limpio que sí se mostrará
            $respuestaFinal = "✅ ¡Credenciales validadas!\n\nBienvenido, **" . $rowLogin['NOMBRESCOMPLETOS'] . "**. Ya estás en la zona segura. ¿En qué te puedo ayudar hoy?";
        } else {
            // MODO DETECTIVE: Nos chismeará qué datos exactos procesó la IA
            $respuestaFinal = "❌ Las credenciales son incorrectas o el usuario no existe.\n\n*(🕵️‍♂️ Modo Detective - IA intentó buscar:\nUsuario: **[{$loginUser}]**\nClave: **[{$passLimpia}]**)*\n\nPor favor, verifica tu NSA e inténtalo nuevamente.";
            $uiAction = "DESACTIVAR_PASSWORD";
        }
        oci_free_statement($stmtLogin);
    }

    // --- CASO 0: AFILIACIÓN: NUEVOS SOCIOS ---
    if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'REGISTRAR_AFILIACION') {
        
        $nomAfiliado = strtoupper(trim($jsonDetectado['nombre'] ?? ''));
        $dniAfiliado = preg_replace('/[^0-9]/', '', $jsonDetectado['dni'] ?? '');
        $celAfiliado = preg_replace('/[^0-9]/', '', $jsonDetectado['celular'] ?? '');
        $mailAfiliado = strtolower(trim($jsonDetectado['correo'] ?? ''));
        
        // Usaremos TIPOSOLICITUD = 996 (O el que corresponda a Afiliaciones en tu BD)
        $tipoSolicitud = 996; 
        $periodo = date("Y");
        
        // Como no tiene NSA, guardamos su DNI en el campo CIP temporalmente
        $sqlAfiliacion = "INSERT INTO SOLICITUDVIRTUAL (
                        ID, CIP, NOMBRECOMPLETO, NUMERODOCUMENTO, 
                        TIPOSOLICITUD, TIPOPRESTAMO, CORREO, TELEFONO, 
                        ESTADO, FECHASOLICITUD, PERIODO, FECHAUSUARIO, CODIGOUSUARIO
                      ) VALUES (
                        (SELECT NVL(MAX(ID),0)+1 FROM SOLICITUDVIRTUAL), 
                        :cip, :nombre, :dni,
                        :tiposol, 1, :correo, :telf,
                        '1', SYSDATE, :periodo, SYSDATE, 'VIRTUAL'
                      )";

        $stmtAfi = oci_parse($conn, $sqlAfiliacion);
        oci_bind_by_name($stmtAfi, ":cip", $dniAfiliado);
        oci_bind_by_name($stmtAfi, ":nombre", $nomAfiliado);
        oci_bind_by_name($stmtAfi, ":dni", $dniAfiliado);
        oci_bind_by_name($stmtAfi, ":tiposol", $tipoSolicitud);
        oci_bind_by_name($stmtAfi, ":correo", $mailAfiliado);
        oci_bind_by_name($stmtAfi, ":telf", $celAfiliado);
        oci_bind_by_name($stmtAfi, ":periodo", $periodo);

        if (@oci_execute($stmtAfi)) {
            // Buscamos el ID del Ticket generado
            $sqlTicket = "SELECT MAX(ID) as TICKET FROM SOLICITUDVIRTUAL WHERE NUMERODOCUMENTO = :dni";
            $stTicket = oci_parse($conn, $sqlTicket);
            oci_bind_by_name($stTicket, ":dni", $dniAfiliado);
            oci_execute($stTicket);
            $rowT = oci_fetch_assoc($stTicket);
            $nTicket = $rowT['TICKET'];
            oci_free_statement($stTicket);

            $respuestaFinal = "✅ **¡Solicitud de Afiliación Registrada!**\nBienvenido a la familia COOPOLO. Tu número de **Ticket es el #$nTicket**. Un asesor de atención al socio se comunicará contigo al número $celAfiliado en las próximas horas para indicarte los siguientes pasos.";
        } else {
            $e = oci_error($stmtAfi);
            $respuestaFinal = "❌ Hubo un inconveniente técnico al registrar tu solicitud. Por favor, comunícate con nosotros por teléfono.";
        }
        oci_free_statement($stmtAfi);
    }

    // --- CASO 1: ACTUALIZAR DATOS ---
    if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'ACTUALIZAR_DATOS') {
        $nCorreo = $jsonDetectado['nuevo_correo'] ?? $correoDb;
        $nCelular = $jsonDetectado['nuevo_celular'] ?? $telfDb;

        $sqlUpd = "BEGIN SP_CHATBOT_ACTUALIZAR_DATOS(:id, :mail, :telf); END;";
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

        $sqlInsert = "BEGIN SP_CHATBOT_REGISTRO_SOLICITUD(:cip, :nombre, :dni, :tiposol, :tipoprest, :monto, :correo, :telf, :tipobanco, :numcuenta); END;";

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
        $sqlInsert = "BEGIN SP_CHATBOT_REGISTRO_SOLICITUD(:cip, :nombre, :dni, :tiposol, :tipoprest, :monto, :correo, :telf, :tipobanco, :numcuenta, NULL, :nomfal, :dnifal, :fechafal); END;";

        $stmt = oci_parse($conn, $sqlInsert);

        // LOS BINDS DE PREVISIÓN SOCIAL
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
        // Extras de previsión social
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
        $sqlInsert = "BEGIN SP_CHATBOT_REGISTRO_SOLICITUD(:cip, :nombre, :dni, :tiposol, :tipoprest, :monto, :correo, :telf, :tipobanco, :numcuenta, :obs); END;";

        $stmt = oci_parse($conn, $sqlInsert);

        // LOS BINDS PARA RECLAMOS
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
        // Extra de observación
        oci_bind_by_name($stmt, ":obs", $observacion);
        

        if (@oci_execute($stmt)) {
            $respuestaFinal = "✅ **¡Tu reclamo ha sido registrado correctamente!**\nLamentamos los inconvenientes. Un representante revisará tu caso y se comunicará contigo al $celular.";
        } else {
            $e = oci_error($stmt);
            $respuestaFinal = "❌ Error al registrar el reclamo: " . $e['message'];
        }
        oci_free_statement($stmt);
    }
    // --- CASO 6: DERIVACIÓN A HUMANO (Tablas CHAT_SESION y CHAT_MENSAJE) ---
    if (isset($jsonDetectado['accion']) && $jsonDetectado['accion'] === 'DERIVAR_HUMANO') {
        $motivo = $jsonDetectado['motivo'] ?? 'Solicitud general de asesor humano';
        $idSesion = null;

        // A. Buscar si el socio ya tiene una sesión abierta
        $sqlCheck = "SELECT ID_SESION FROM SISGODBA.CHAT_SESION WHERE NSA = :nsa AND ESTADO IN ('BOT', 'ESPERA') ORDER BY ID_SESION DESC";
        $stmtCheck = oci_parse($conn, $sqlCheck);
        oci_bind_by_name($stmtCheck, ":nsa", $id_socio);
        @oci_execute($stmtCheck);

        if ($row = oci_fetch_assoc($stmtCheck)) {
            $idSesion = $row['ID_SESION'];
            // Actualizar la sesión existente
            $sqlUpd = "UPDATE SISGODBA.CHAT_SESION SET ESTADO = 'ESPERA', INICIO_ESPERA = SYSDATE WHERE ID_SESION = :idsesion";
            $stmtUpd = oci_parse($conn, $sqlUpd);
            oci_bind_by_name($stmtUpd, ":idsesion", $idSesion);
            
            if (@oci_execute($stmtUpd)) {
                oci_commit($conn); // <--- ¡EL COMMIT SALVADOR QUE FALTABA AQUÍ!
            }
            oci_free_statement($stmtUpd);
        }
        oci_free_statement($stmtCheck);

        // B. Si no tenía sesión, le creamos una nueva
        if (!$idSesion) {
            $sqlId = "SELECT NVL(MAX(ID_SESION), 0) + 1 AS NUEVO_ID FROM SISGODBA.CHAT_SESION";
            $stmtId = oci_parse($conn, $sqlId);
            oci_execute($stmtId); // <-- Quité el @
            $rowId = oci_fetch_assoc($stmtId);
            $idSesion = $rowId['NUEVO_ID'];
            oci_free_statement($stmtId);

            $sqlNew = "INSERT INTO SISGODBA.CHAT_SESION (ID_SESION, NSA, ESTADO, INICIO_ESPERA) VALUES (:idsesion, :nsa, 'ESPERA', SYSDATE)";
            $stmtNew = oci_parse($conn, $sqlNew);
            oci_bind_by_name($stmtNew, ":idsesion", $idSesion);
            oci_bind_by_name($stmtNew, ":nsa", $id_socio);
            
            if (oci_execute($stmtNew)) { // <-- Quité el @ y valido si funciona
                oci_commit($conn); // <-- ¡EL COMMIT SALVADOR! Guarda los datos permanentemente
            } else {
                // Si falla el INSERT, abortamos y le avisamos al usuario (y al desarrollador)
                $e = oci_error($stmtNew);
                $respuestaFinal = "❌ Ocurrió un error al intentar conectarte con un asesor. Por favor intenta más tarde. (Error BD: " . $e['message'] . ")";
                echo json_encode(["respuesta" => $respuestaFinal]);
                exit; 
            }
            oci_free_statement($stmtNew);
        }

        // C. Insertar el mensaje del sistema (Contexto)
        $sqlMsg = "INSERT INTO SISGODBA.CHAT_MENSAJE (ID_MENSAJE, ID_SESION, REMITENTE, MENSAJE) 
                   VALUES ((SELECT NVL(MAX(ID_MENSAJE), 0) + 1 FROM SISGODBA.CHAT_MENSAJE), :idsesion, 'SISTEMA', :mensaje)";
        $stmtMsg = oci_parse($conn, $sqlMsg);
        $mensajeContexto = "🔴 [ALERTA DEL BOT]: El socio ha solicitado hablar con un asesor. Motivo detectado: " . $motivo;
        oci_bind_by_name($stmtMsg, ":idsesion", $idSesion);
        oci_bind_by_name($stmtMsg, ":mensaje", $mensajeContexto);
        
        if(oci_execute($stmtMsg)){ // <-- Quité el @
            oci_commit($conn); // <-- ¡OTRO COMMIT SALVADOR!
        }
        oci_free_statement($stmtMsg);

        // D. Responderle al usuario y mandar la señal a la UI
        $respuestaFinal = "⏳ Entendido. Te estoy transfiriendo con un asesor de la cooperativa para que revise tu caso. Por favor, mantente en línea...";
        $uiAction = "ACTIVAR_CHAT_HUMANO";
    }
}







//-------------------------
// =======================================================
// INTERCEPTOR: SIMULACIÓN DE CUOTAS (Antes Cronograma Simulado)
// =======================================================
if (preg_match('/\[ACCION:SIMULAR_CUOTAS\|TIPO:(.*?)\|MONTO:(.*?)\|CUOTAS:(.*?)\]/', $respuestaFinal, $matches)) {
    $tipoPrestamo = trim($matches[1]);
    $monto = trim($matches[2]);
    $cuotas = trim($matches[3]);

    $urlPdf = "cronograma_pdf.php?tipo=" . urlencode($tipoPrestamo) . "&monto=" . urlencode($monto) . "&cuotas=" . urlencode($cuotas);

    $mensajeAmigable = "Aquí tienes la simulación de cuotas para el préstamo **" . $tipoPrestamo . "** por **S/ " . number_format((float)$monto, 2) . "** a **" . $cuotas . " meses**.\n\n";
    $mensajeAmigable .= "<a href='" . $urlPdf . "' target='_blank' style='display: inline-block; background-color: #21409A; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; font-weight: bold;'>📄 Descargar Simulación PDF</a>";

    $respuestaFinal = preg_replace('/\[ACCION:SIMULAR_CUOTAS(.*?)\]/', $mensajeAmigable, $respuestaFinal);
}

// =======================================================
// INTERCEPTOR: CRONOGRAMA DE PAGOS (Antes Cronograma Real)
// =======================================================
if (preg_match('/\[ACCION:VER_CRONOGRAMA\|PRESTAMO:(.*?)\]/', $respuestaFinal, $matches)) {
    $nombrePrestamo = trim($matches[1]);

    $urlCronogramaReal = "cronograma_real_pdf.php?nsa=" . urlencode($id_socio) . "&prestamo=" . urlencode($nombrePrestamo);

    $mensajeReal = "Aquí tienes tu Cronograma de Pagos detallado para tu préstamo **" . $nombrePrestamo . "**.\n\n";
    $mensajeReal .= "<a href='" . $urlCronogramaReal . "' target='_blank' style='display: inline-block; background-color: #21409A; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; font-weight: bold;'>📅 Descargar Cronograma PDF</a>";

    $respuestaFinal = preg_replace('/\[ACCION:VER_CRONOGRAMA(.*?)\]/', $mensajeReal, $respuestaFinal);
}
// =======================================================
// INTERCEPTOR: VER DETALLE DE UN MES ESPECÍFICO (TEXTO COMPARATIVO)
// =======================================================
if (preg_match('/\[ACCION:VER_MES_ESPECIFICO\|MES:(.*?)\|ANIO:(.*?)\]/', $respuestaFinal, $matches)) {
    $mesSol = str_pad(trim($matches[1]), 2, "0", STR_PAD_LEFT); 
    $anioSol = trim($matches[2]);
    $periodoBuscado = $mesSol . '/' . $anioSol;

    // La Súper Consulta Comparativa ahora es ultraligera gracias a la vista
    $sqlMes = "SELECT * FROM VW_CHATBOT_KARDEX_MENSUAL 
               WHERE NSA = :nsa AND PERIODO = :periodo 
               ORDER BY FECHA_PAGO ASC";
    

    $stmtMes = oci_parse($conn, $sqlMes);
    oci_bind_by_name($stmtMes, ":nsa", $id_socio);
    oci_bind_by_name($stmtMes, ":periodo", $periodoBuscado);
    @oci_execute($stmtMes);

    $mensajeMes = "🗓️ **Detalle comparativo de tus pagos en " . $periodoBuscado . "**:\n\n";
    $hayDatos = false;

    while ($fila = oci_fetch_assoc($stmtMes)) {
        $hayDatos = true;
        $mensajeMes .= "🔹 **" . $fila['FECHA_PAGO'] . " - " . $fila['TIPO_OPERACION'] . "**\n";
        
        if ($fila['TIPO_OPERACION'] == 'Descuento Planilla') {
            // Imprimimos cada concepto solo si existe un monto enviado o descontado mayor a cero
            if ($fila['APORTES_ENV'] > 0 || $fila['APORTES_PAG'] > 0)   
                $mensajeMes .= " • Aportes: Enviado S/ " . number_format((float)$fila['APORTES_ENV'], 2) . " ➡️ Descontado S/ " . number_format((float)$fila['APORTES_PAG'], 2) . "\n";
            
            if ($fila['PREVISION_ENV'] > 0 || $fila['PREVISION_PAG'] > 0) 
                $mensajeMes .= " • Previsión Social: Enviado S/ " . number_format((float)$fila['PREVISION_ENV'], 2) . " ➡️ Descontado S/ " . number_format((float)$fila['PREVISION_PAG'], 2) . "\n";
            
            if ($fila['GASTOS_ENV'] > 0 || $fila['GASTOS_PAG'] > 0) 
                $mensajeMes .= " • Gastos de Procesamiento: Enviado S/ " . number_format((float)$fila['GASTOS_ENV'], 2) . " ➡️ Descontado S/ " . number_format((float)$fila['GASTOS_PAG'], 2) . "\n";
            
            if ($fila['PRESTAMO_ENV'] > 0 || $fila['PRESTAMO_PAG'] > 0)  
                $mensajeMes .= " • Préstamo (Amortización): Enviado S/ " . number_format((float)$fila['PRESTAMO_ENV'], 2) . " ➡️ Descontado S/ " . number_format((float)$fila['PRESTAMO_PAG'], 2) . "\n";
            
            if ($fila['INTERES_ENV'] > 0 || $fila['INTERES_PAG'] > 0)   
                $mensajeMes .= " • Interés de Préstamo: Enviado S/ " . number_format((float)$fila['INTERES_ENV'], 2) . " ➡️ Descontado S/ " . number_format((float)$fila['INTERES_PAG'], 2) . "\n";
            
            if ($fila['REAJUSTE_ENV'] > 0 || $fila['REAJUSTE_PAG'] > 0)   
                $mensajeMes .= " • Reajuste: Enviado S/ " . number_format((float)$fila['REAJUSTE_ENV'], 2) . " ➡️ Descontado S/ " . number_format((float)$fila['REAJUSTE_PAG'], 2) . "\n";
            
            if ($fila['SOBREGIRO_ENV'] > 0 || $fila['SOBREGIRO_PAG'] > 0)   
                $mensajeMes .= " • Interés Sobregiro: Enviado S/ " . number_format((float)$fila['SOBREGIRO_ENV'], 2) . " ➡️ Descontado S/ " . number_format((float)$fila['SOBREGIRO_PAG'], 2) . "\n";
            
            if ($fila['CAMPANAS_ENV'] > 0 || $fila['CAMPANAS_PAG'] > 0)     
                $mensajeMes .= " • Campañas / Rifas: Enviado S/ " . number_format((float)$fila['CAMPANAS_ENV'], 2) . " ➡️ Descontado S/ " . number_format((float)$fila['CAMPANAS_PAG'], 2) . "\n";
            
            if ($fila['GARANTES_ENV'] > 0 || $fila['GARANTES_PAG'] > 0)  
                $mensajeMes .= " • Descuento por Garante: Enviado S/ " . number_format((float)$fila['GARANTES_ENV'], 2) . " ➡️ Descontado S/ " . number_format((float)$fila['GARANTES_PAG'], 2) . "\n";

            // Alerta visual de morosidad/liquidez
            if ($fila['TOTAL_ENV'] > $fila['TOTAL_PAG']) {
                $mensajeMes .= "\n⚠️ *Aviso: En este mes no se logró descontar de tu planilla el total de la cuota enviada (posible falta de liquidez).*";
            }

            $mensajeMes .= "\n📊 **TOTAL ENVIADO A COBRO: S/ " . number_format((float)$fila['TOTAL_ENV'], 2) . "**\n";
            $mensajeMes .= "✅ **TOTAL REAL DESCONTADO: S/ " . number_format((float)$fila['TOTAL_PAG'], 2) . "**\n\n";

        } else {
            // Diseño simple si el pago fue en caja
            $mensajeMes .= "✅ **Total Pagado en Efectivo: S/ " . number_format((float)$fila['TOTAL_PAG'], 2) . "**\n\n";
        }
    }
    oci_free_statement($stmtMes);

    if (!$hayDatos) {
        $mensajeMes = "🗓️ Para el periodo **" . $periodoBuscado . "** no tienes pagos registrados por planilla ni depósitos en ventanilla.";
    } else {
        // AGREGAMOS EL BOTÓN DE DESCARGA PDF SI HAY DATOS
        $urlPdfMes = "./estado_cuenta_mes_pdf.php?nsa=" . urlencode($id_socio) . "&periodo=" . urlencode($periodoBuscado);
        $mensajeMes .= "<a href='" . $urlPdfMes . "' target='_blank' style='display: inline-block; background-color: #21409A; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; font-weight: bold; font-family: Arial, sans-serif; margin-top: 10px;'>📄 Descargar Detalle " . $periodoBuscado . " (PDF)</a>";
    }

    $respuestaFinal = preg_replace('/\[ACCION:VER_MES_ESPECIFICO(.*?)\]/', $mensajeMes, $respuestaFinal);
}





// =======================================================
// INTERCEPTOR: DESCARGAR PDF DE DELEGADOS
// =======================================================
if (strpos($respuestaFinal, '[ACCION:VER_DELEGADOS]') !== false) {

    // Armamos la URL apuntando al nuevo script PDF
    $urlDelegadosPdf = "./delegados_pdf.php?nsa=" . urlencode($id_socio);

    // Diseñamos el mensaje con el botón HTML idéntico al del cronograma
    $mensajeDelegados = "¡Listo! He generado el documento oficial con la información de los delegados asignados a tu área.\n\n";

    $mensajeDelegados .= "<a href='" . $urlDelegadosPdf . "' target='_blank' style='display: inline-block; background-color: #21409A; color: white; padding: 10px 15px; text-decoration: none; border-radius: 5px; font-weight: bold; font-family: Arial, sans-serif; margin-top: 10px;'>📄 Descargar Lista de Delegados PDF</a>";

    // Reemplazamos la etiqueta por el mensaje visual
    $respuestaFinal = str_replace('[ACCION:VER_DELEGADOS]', $mensajeDelegados, $respuestaFinal);
}


//-------------------------------------------------------



// Finalmente, enviamos $respuestaFinal (ya modificada) al frontend
$responseArray = ["respuesta" => $respuestaFinal, "ui_action" => $uiAction];
if (isset($datosSocio)) {
    $responseArray["socio_nsa"] = $datosSocio['nsa'];
    $responseArray["socio_nombre"] = $datosSocio['nombre'];
}

oci_close($conn);

echo json_encode($responseArray);
// ---------------------------------------------------------
// FUNCIÓN CURL (OPTIMIZADA CON SYSTEM INSTRUCTION NATIVO)
// ---------------------------------------------------------

// ---------------------------------------------------------
// FUNCIÓN CURL PARA GOOGLE GEMINI (VERSIÓN LIMPIA)
// ---------------------------------------------------------
function consultarGemini($apiKey, $sistema, $usuario, $historialPrevio)
{
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

    // 1. Array de mensajes de chat
    $contents = [];
    if (!empty($historialPrevio)) {
        foreach ($historialPrevio as $msg) {
            if (isset($msg['role']) && isset($msg['parts'][0]['text'])) {
                $contents[] = ["role" => $msg['role'], "parts" => [["text" => $msg['parts'][0]['text']]]];
            }
        }
    }
    // Añadimos la pregunta actual del usuario
    $contents[] = ["role" => "user", "parts" => [["text" => $usuario]]];

    // 2. Armamos el paquete de datos
    // Fíjate que aquí usamos la variable $sistema, que ya trae el prompt (Público o Privado) listo.
    $data = [
        "systemInstruction" => [
            "parts" => [["text" => $sistema]]
        ],
        "contents" => $contents
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_PROXY, '192.168.10.250:8080'); // Tu Proxy
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 45); // Límite de 45 segundos

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        return "Error de conexión con el servidor IA. Intenta de nuevo. (" . curl_error($ch) . ")";
    }
    curl_close($ch);

    $json = json_decode($response, true);

    if ($httpCode == 429) {
        return "Has llegado al límite del plan de la API. Intenta en un par de minutos.";
    }

    if (isset($json['candidates'][0]['content']['parts'][0]['text'])) {
        return $json['candidates'][0]['content']['parts'][0]['text'];
    } else {
        return "❌ Error API (Código HTTP: $httpCode). Respuesta de Google: " . $response;
    }
}
?>
