<?php
// Muestra errores en pantalla si falla
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h1>Prueba de Conexión Oracle</h1>";

// TUS DATOS (Cámbialos con cuidado)
$username = "sisgodba";      // El que te dio sistemas
$password = "srvcoop";   // La clave
$host     = "192.168.10.51";   // La IP de la base de datos
$port     = "1521";            // Puerto
$sid      = "ORCL";            // OJO: Pregunta a TI si es 'ORCL', 'XE', o cuál es el 'SID'.

// Cadena de conexión especial para Oracle 10g/11g
$tns = "(DESCRIPTION =
    (ADDRESS = (PROTOCOL = TCP)(HOST = $host)(PORT = $port))
    (CONNECT_DATA =
      (SID = $sid)
    )
  )";

echo "Intentando conectar a: $host con SID: $sid ...<br>";

// Intentar conectar
$conn = oci_connect($username, $password, $tns);

if (!$conn) {
    $e = oci_error();
    echo "<h2 style='color:red'>❌ Error de Conexión:</h2>";
    echo $e['message'];
} else {
    echo "<h2 style='color:green'>✅ ¡ÉXITO! Conexión Establecida</h2>";
    echo "Versión del Servidor: " . oci_server_version($conn);
    oci_close($conn);
}
?>
