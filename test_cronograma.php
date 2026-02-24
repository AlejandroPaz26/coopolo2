<?php
// 1. INCLUYE TU CONEXIÓN AQUÍ (Cambia esto por tu archivo real de conexión)
  
require 'db.php';


echo "<h2>Prueba de Cronograma en Oracle</h2>";

// 2. DATOS SIMULADOS (Lo que luego nos dará Gemini y la tabla SYST902)
$montoSolicitado = 2000;
$numeroCuotas = 12;

// Datos de la SYST902 (Ejemplo para préstamo normal)
$tipoTarifa = 2; // 2 suele ser porcentaje
$tarifa = 1.5;   // 1.5% mensual
$formaDegravamen = 2; 
$degravamen = 0;
$diasPago = 30;  // 30 días
$periodoGracia = 0;

// Tus números confirmados
$tipoInteres = 1;
$condicion = 1; 
$tipoCuota = 2;
$nCuota = 1;

// 3. PREPARAR LA LLAMADA AL PAQUETE PL/SQL
 // 3. PREPARAR LA LLAMADA AL PAQUETE PL/SQL (En una sola línea para evitar errores ocultos)
$sql = "BEGIN IM\$_CRONOGRAMA.TRAMA(P_TipoInteres => :tipo_interes, P_Condicion => :condicion, P_Fecha => SYSDATE, P_Monto => :monto, P_NumeroCuotas => :cuotas, P_TipoTarifa => :tipo_tarifa, P_Tarifa => :tarifa, P_FormaDegravamen => :forma_degra, P_Degravamen => :degra, P_DiasPago => :dias_pago, P_PeriodoGracia => :gracia, P_TipoCuota => :tipo_cuota, pNCuota => :n_cuota, P_Primero => ADD_MONTHS(SYSDATE, 1), pNumeroCuota => :out_num, pFechaCancelacion => :out_fecha, pInteres => :out_int, pReajuste => :out_reaj, pAmortizacion => :out_amor, pMontoCuota => :out_monto_cuota, pSaldo => :out_saldo); END;";

$stmt = oci_parse($conn, $sql);

// 4. VINCULAR VARIABLES DE ENTRADA
oci_bind_by_name($stmt, ":tipo_interes", $tipoInteres);
oci_bind_by_name($stmt, ":condicion", $condicion);
oci_bind_by_name($stmt, ":monto", $montoSolicitado);
oci_bind_by_name($stmt, ":cuotas", $numeroCuotas);
oci_bind_by_name($stmt, ":tipo_tarifa", $tipoTarifa);
oci_bind_by_name($stmt, ":tarifa", $tarifa);
oci_bind_by_name($stmt, ":forma_degra", $formaDegravamen);
oci_bind_by_name($stmt, ":degra", $degravamen);
oci_bind_by_name($stmt, ":dias_pago", $diasPago);
oci_bind_by_name($stmt, ":gracia", $periodoGracia);
oci_bind_by_name($stmt, ":tipo_cuota", $tipoCuota);
oci_bind_by_name($stmt, ":n_cuota", $nCuota);

// 5. VINCULAR VARIABLES DE SALIDA (Le damos tamaño 4000 para que soporte textos largos)
oci_bind_by_name($stmt, ":out_num", $out_num, 4000);
oci_bind_by_name($stmt, ":out_fecha", $out_fecha, 4000);
oci_bind_by_name($stmt, ":out_int", $out_int, 4000);
oci_bind_by_name($stmt, ":out_reaj", $out_reaj, 4000);
oci_bind_by_name($stmt, ":out_amor", $out_amor, 4000);
oci_bind_by_name($stmt, ":out_monto_cuota", $out_monto_cuota, 4000);
oci_bind_by_name($stmt, ":out_saldo", $out_saldo, 4000);

// 6. EJECUTAR Y MOSTRAR RESULTADOS
if (@oci_execute($stmt)) {
    echo "<h3>¡Cálculo exitoso! Respuesta de Oracle:</h3>";
    echo "<b>Cuotas:</b> " . $out_num . "<br><br>";
    echo "<b>Fechas:</b> " . $out_fecha . "<br><br>";
    echo "<b>Monto a Pagar:</b> " . $out_monto_cuota . "<br><br>";
    echo "<b>Saldo Restante:</b> " . $out_saldo . "<br><br>";
    
    // Aquí es donde la magia pasa: convertimos el texto en un array real de PHP
    $arrayCuotas = explode('@', rtrim($out_num, '@'));
    $arrayMontos = explode('@', rtrim($out_monto_cuota, '@'));
    
    echo "<h3>Ejemplo de cómo lo leeremos en PHP:</h3>";
    for ($i = 0; $i < count($arrayCuotas); $i++) {
        echo "Cuota N° " . $arrayCuotas[$i] . " -> S/ " . $arrayMontos[$i] . "<br>";
    }
    
} else {
    $e = oci_error($stmt);
    echo "❌ Error en Oracle: " . $e['message'];
}

oci_free_statement($stmt);
?>