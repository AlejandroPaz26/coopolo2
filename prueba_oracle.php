<?php
// Mostramos todos los errores en pantalla para no adivinar
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "<h2>Probando conexión a srvcoopolo... 🕵️‍♂️</h2>";

try {
    // 1. Llamamos a tu archivo de conexión
    require 'db.php';
    
    if ($pdo) {
        echo "<h3 style='color: green;'>✅ ¡Conexión a Oracle (srvcoopolo) EXITOSA!</h3>";
        
        // 2. Intentamos leer la tabla de socios 
        // (En Oracle usamos ROWNUM en lugar de LIMIT)
        $sql = "SELECT NSA, CODIGOPERSONA FROM socios WHERE ROWNUM <= 3";
        $stmt = $pdo->query($sql);
        $socios = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "<p>Mostrando 3 socios de prueba desde la base de datos oficial:</p>";
        echo "<pre style='background: #eee; padding: 10px; border-radius: 5px;'>";
        print_r($socios);
        echo "</pre>";
    }

} catch (PDOException $e) {
    echo "<h3 style='color: red;'>❌ Error de Conexión o Consulta</h3>";
    echo "<strong>Detalle técnico:</strong> " . $e->getMessage();
} catch (Exception $e) {
    echo "<h3 style='color: red;'>❌ Error Crítico</h3>";
    echo "<strong>Detalle:</strong> " . $e->getMessage();
}
?>