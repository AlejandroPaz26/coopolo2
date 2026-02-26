<?php
// cronograma_pdf.php - SIMULADOR INTELIGENTE (Auto-Aprende de la BD)
define('FPDF_FONTPATH', 'fpdf186/font/');
require('fpdf186/fpdf.php');
require('db.php');

// 1. Recibimos los datos que el bot recolectó
$tipoPrestamo = $_GET['tipo'] ?? '';
$montoSol     = (float)($_GET['monto'] ?? 0);
$numCuotas    = (int)($_GET['cuotas'] ?? 1);

if (empty($tipoPrestamo) || $montoSol <= 0 || $numCuotas <= 0) {
    die("Error: Faltan datos para la simulación.");
}

// =======================================================================
// 2. EL CLONADOR: Buscar el último préstamo real de este tipo para copiar sus reglas
// =======================================================================
$sqlConfig = "SELECT * FROM (
                SELECT SP.TASAINTERES, SP.CONDICION, SP.FORMADEGRAVAMEN, SP.DEGRAVAMEN, 
                       SP.DIASPAGO, SP.PERIODOGRACIA, SP.TIPOCUOTA, 
                       NVL(PD.TIPOINTERES, 2) AS TIPO_INTERES_REAL
                FROM SISGODBA.VHD_SEGUIMIENTOPRESTAMOS S
                JOIN SISGODBA.SOLICITUDPRESTAMO SP 
                  ON S.NUMEROCUENTA = SP.NUMEROCUENTA 
                 AND S.PERIODO = SP.PERIODO 
                 AND S.NUMEROSOLICITUD = SP.NUMEROSOLICITUD
                LEFT JOIN SISGODBA.PRESTAMODETALLE PD 
                  ON SP.PERIODO = PD.PERIODOSOLICITUD 
                 AND SP.NUMEROSOLICITUD = PD.NUMEROSOLICITUD
                WHERE UPPER(S.PRESTAMO) LIKE UPPER(:nom_prestamo)
                ORDER BY S.FECHASOLICITUD DESC
             ) WHERE ROWNUM = 1";

$stmtConfig = oci_parse($conn, $sqlConfig);
$likeNom = "%" . $tipoPrestamo . "%";
oci_bind_by_name($stmtConfig, ":nom_prestamo", $likeNom);
oci_execute($stmtConfig);
$config = oci_fetch_assoc($stmtConfig);
oci_free_statement($stmtConfig);

// =======================================================================
// 3. ASIGNAR VARIABLES (Si es un préstamo nuevo sin historial, usa valores por defecto)
// =======================================================================
// ¡Aquí está la magia! Ya no adivinamos si es Tipo 1 o 2, la BD nos lo dice.
$tipoInteres = (int)($config['TIPO_INTERES_REAL'] ?? 2); // Por defecto 2 (Al rebatir) para evitar montos abusivos
$tasaInteres = (float)($config['TASAINTERES'] ?? 1.5);   // Tasa por defecto si no encuentra historial
$condicion   = (int)($config['CONDICION'] ?? 1);
$formaDegra  = (int)($config['FORMADEGRAVAMEN'] ?? 2);
$degra       = (float)($config['DEGRAVAMEN'] ?? 0);
$diasPago    = (int)($config['DIASPAGO'] ?? 30);
$gracia      = (int)($config['PERIODOGRACIA'] ?? 0);
$tipoCuota   = (int)($config['TIPOCUOTA'] ?? 2);

$tipoTarifa  = 2; // Siempre Porcentaje
$nCuota      = 1;
$fechaInicio = date('d/m/Y');

// =======================================================================
// 4. EJECUTAR LA CALCULADORA (Con los datos clonados)
// =======================================================================
$sqlCalc = "BEGIN IM\$_CRONOGRAMA.TRAMA(P_TipoInteres => :tipo_interes, P_Condicion => :condicion, P_Fecha => TO_DATE(:fecha_prog, 'DD/MM/YYYY'), P_Monto => :monto, P_NumeroCuotas => :cuotas, P_TipoTarifa => :tipo_tarifa, P_Tarifa => :tarifa, P_FormaDegravamen => :forma_degra, P_Degravamen => :degra, P_DiasPago => :dias_pago, P_PeriodoGracia => :gracia, P_TipoCuota => :tipo_cuota, pNCuota => :n_cuota, P_Primero => LAST_DAY(ADD_MONTHS(TO_DATE(:fecha_prog2, 'DD/MM/YYYY'), 1)), pNumeroCuota => :out_num, pFechaCancelacion => :out_fecha, pInteres => :out_int, pReajuste => :out_reaj, pAmortizacion => :out_amor, pMontoCuota => :out_monto_cuota, pSaldo => :out_saldo); END;";

$stmtC = oci_parse($conn, $sqlCalc);
oci_bind_by_name($stmtC, ":tipo_interes", $tipoInteres);
oci_bind_by_name($stmtC, ":condicion", $condicion);
oci_bind_by_name($stmtC, ":fecha_prog", $fechaInicio); 
oci_bind_by_name($stmtC, ":fecha_prog2", $fechaInicio);
oci_bind_by_name($stmtC, ":monto", $montoSol);
oci_bind_by_name($stmtC, ":cuotas", $numCuotas);
oci_bind_by_name($stmtC, ":tipo_tarifa", $tipoTarifa);
oci_bind_by_name($stmtC, ":tarifa", $tasaInteres);
oci_bind_by_name($stmtC, ":forma_degra", $formaDegra);
oci_bind_by_name($stmtC, ":degra", $degra);
oci_bind_by_name($stmtC, ":dias_pago", $diasPago);
oci_bind_by_name($stmtC, ":gracia", $gracia);
oci_bind_by_name($stmtC, ":tipo_cuota", $tipoCuota);
oci_bind_by_name($stmtC, ":n_cuota", $nCuota);

// Variables OUT
oci_bind_by_name($stmtC, ":out_num", $out_num, 8000);
oci_bind_by_name($stmtC, ":out_fecha", $out_fecha, 8000);
oci_bind_by_name($stmtC, ":out_int", $out_int, 8000);
oci_bind_by_name($stmtC, ":out_reaj", $out_reaj, 8000);
oci_bind_by_name($stmtC, ":out_amor", $out_amor, 8000);
oci_bind_by_name($stmtC, ":out_monto_cuota", $out_monto_cuota, 8000);
oci_bind_by_name($stmtC, ":out_saldo", $out_saldo, 8000);
@oci_execute($stmtC);

$arrNum = explode('@', rtrim($out_num, '@'));
$arrFec = explode('@', rtrim($out_fecha, '@'));
$arrInt = explode('@', rtrim($out_int, '@'));
$arrAmo = explode('@', rtrim($out_amor, '@'));
$arrMonto = explode('@', rtrim($out_monto_cuota, '@'));
$arrSaldo = explode('@', rtrim($out_saldo, '@'));

// ... (AQUÍ DEBAJO CONTINÚA TU CÓDIGO FPDF NORMAL PARA DIBUJAR LA TABLA) ...