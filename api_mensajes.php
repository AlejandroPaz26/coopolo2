    <?php
    // api_mensajes.php
    error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
    ini_set('display_errors', 0);

    require 'db.php';
    header("Content-Type: application/json; charset=UTF-8");

    $id_sesion = $_GET['id_sesion'] ?? '';

    if (empty($id_sesion)) {
        echo json_encode(["success" => false, "message" => "Falta ID de sesión"]);
        exit;
    }

    // Buscamos los mensajes de esta sesión específica
    // Quitamos TO_CHAR(FECHA...) porque la columna no existe en tu tabla
    $sql = "SELECT REMITENTE, MENSAJE 
            FROM SISGODBA.CHAT_MENSAJE 
            WHERE ID_SESION = :id_sesion 
            ORDER BY ID_MENSAJE ASC";

    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ":id_sesion", $id_sesion);

    if (!@oci_execute($stmt)) {
        $e = oci_error($stmt);
        echo json_encode(["success" => false, "message" => "Error SQL: " . $e['message']]);
        exit;
    }

    $mensajes = [];
    while ($row = oci_fetch_assoc($stmt)) {
        $mensajes[] = [
            'remitente' => $row['REMITENTE'],
            'texto' => $row['MENSAJE'],
            'hora' => '' // Lo dejamos vacío para que no rompa el diseño JS
        ];
    }

    oci_free_statement($stmt);
    oci_close($conn);

    echo json_encode(["success" => true, "data" => $mensajes]);
    ?>