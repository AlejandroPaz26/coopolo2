<?php
// 1. Recibir los datos que manda el chatbot (n8n)
$cip_socio = $_POST['cip']; // Ej: '134454'
$anio_solicitado = $_POST['anio']; // Ej: '2025'

// 2. Preparar tu Súper Consulta SQL
// (Nota: Usamos :cip y :anio como variables seguras para evitar inyecciones SQL)
$sql = "
WITH KARDEX_VIRTUAL AS (
    SELECT 
        TRUNC(MES, 'MM') AS FECHA_MES_EXACTO,
        TO_CHAR(MES, 'MM') AS NUM_MES,
        TO_CHAR(MES, 'YYYY') AS ANIO,
        SUM(CASE WHEN TBLORDEN IN (0, 40) THEN MONTO1 ELSE 0 END) AS APORTES,
        SUM(CASE WHEN TBLORDEN = 7 THEN MONTO1 ELSE 0 END) AS PRESTAMO,
        0 AS CONSUMO, 0 AS EDUCACION, 0 AS VIVIENDA, 0 AS ASISTE,
        SUM(CASE WHEN TBLORDEN = 7 THEN MONTO2 ELSE 0 END) AS INTERES_IGV,
        SUM(CASE WHEN TBLORDEN = 0 THEN MONTO2 ELSE 0 END) AS PREVISION_SOCIAL,
        SUM(CASE WHEN TBLORDEN NOT IN (0, 7, 40) THEN MONTO1 ELSE 0 END) AS OTROS,
        SUM(MONTO1 + MONTO2 + MONTO3 + MONTO4 + MONTO5) AS TOTAL
    FROM SISGODBA.ENVIO03
    WHERE CIP = :cip
    GROUP BY TRUNC(MES, 'MM'), TO_CHAR(MES, 'MM'), TO_CHAR(MES, 'YYYY')

    UNION ALL

    SELECT 
        TRUNC(FECHA, 'MM') AS FECHA_MES_EXACTO,
        TO_CHAR(FECHA, 'MM') AS NUM_MES,
        TO_CHAR(FECHA, 'YYYY') AS ANIO,
        0, 0, 0, 0, 0, 0, 0, 0,
        CAJA AS OTROS, CAJA AS TOTAL
    FROM SISGODBA.PAGOSCAJA
    WHERE CIP = :cip AND CAJA > 0
)
SELECT 
    NUM_MES || '/' || ANIO AS PERIODO,
    SUM(APORTES) AS APORTES, SUM(PRESTAMO) AS PRESTAMO,
    SUM(CONSUMO) AS CONSUMO, SUM(EDUCACION) AS EDUCACION,
    SUM(VIVIENDA) AS VIVIENDA, SUM(ASISTE) AS ASISTE,
    SUM(INTERES_IGV) AS INTERES_IGV, SUM(OTROS) AS OTROS,
    SUM(PREVISION_SOCIAL) AS PREVISION_SOCIAL, SUM(TOTAL) AS TOTAL
FROM KARDEX_VIRTUAL
WHERE ANIO = :anio
GROUP BY NUM_MES, ANIO, FECHA_MES_EXACTO
ORDER BY FECHA_MES_EXACTO ASC;
";

// 3. Ejecutar la consulta en Oracle (Ejemplo usando PDO)
$stmt = $conexion->prepare($sql);
$stmt->bindParam(':cip', $cip_socio);
$stmt->bindParam(':anio', $anio_solicitado);
$stmt->execute();
$resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 4. Aquí usas tu librería de PDF (FPDF o TCPDF) para dibujar la tabla
// Haces un foreach($resultados as $fila) y vas pintando las 12 filas...

// 5. Guardas el PDF y devuelves la URL al chatbot
echo json_encode(['url_pdf' => 'https://tu-servidor.com/pdfs/resumen_2025.pdf']);
?>