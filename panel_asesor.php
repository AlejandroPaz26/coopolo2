<?php
session_start();
// Rescatamos el nombre, si no hay, le ponemos "Asesor" por defecto
$nombre_asesor_actual = $_SESSION["nombre"] ?? 'Asesor';
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Atención - Polo Jimenez</title>
    <style>
        * {
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            margin: 0;
            display: flex;
            height: 100vh;
            background-color: #f4f7f6;
        }

        .sidebar {
            width: 300px;
            background-color: #fff;
            border-right: 1px solid #ddd;
            display: flex;
            flex-direction: column;
        }

        .sidebar-header {
            background-color: #21409A;
            color: white;
            padding: 20px;
            text-align: center;
            font-weight: bold;
        }

        .lista-socios {
            flex: 1;
            overflow-y: auto;
            padding: 10px;
        }

        .socio-item {
            padding: 15px;
            border-bottom: 1px solid #eee;
            cursor: pointer;
            border-radius: 5px;
            transition: 0.2s;
        }

        .socio-item:hover {
            background-color: #f0f4ff;
        }

        .socio-item.activo {
            background-color: #e0e7ff;
            border-left: 4px solid #21409A;
        }

        .socio-nombre {
            font-weight: bold;
            font-size: 14px;
            color: #333;
        }

        .socio-nsa {
            font-size: 12px;
            color: #777;
            margin-top: 5px;
        }

        .chat-area {
            flex: 1;
            display: flex;
            flex-direction: column;
            background-color: #e5ddd5;
        }

        .chat-header {
            background-color: #f0f0f0;
            padding: 20px;
            font-weight: bold;
            border-bottom: 1px solid #ccc;
            color: #333;
        }

        .chat-messages {
            flex: 1;
            padding: 20px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        /* Estilos de los Mensajes */
        .burbuja {
            max-width: 60%;
            padding: 10px 15px;
            border-radius: 10px;
            font-size: 14px;
            line-height: 1.4;
            position: relative;
        }

        .hora {
            font-size: 10px;
            color: #888;
            text-align: right;
            display: block;
            margin-top: 5px;
        }

        .msg-socio {
            background-color: #fff;
            align-self: flex-start;
            border-top-left-radius: 0;
        }

        .msg-asesor {
            background-color: #dcf8c6;
            align-self: flex-end;
            border-top-right-radius: 0;
        }

        .msg-sistema {
            background-color: #ffcccc;
            align-self: center;
            text-align: center;
            font-weight: bold;
            border-radius: 5px;
            width: 80%;
        }

        .chat-input {
            padding: 15px;
            background-color: #f0f0f0;
            display: flex;
            gap: 10px;
        }

        .chat-input input {
            flex: 1;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 20px;
            outline: none;
        }

        .chat-input button {
            background-color: #21409A;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 20px;
            cursor: pointer;
            font-weight: bold;
        }

        .chat-input button:hover {
            background-color: #173078;
        }

        .mensaje-info {
            text-align: center;
            color: #666;
            font-style: italic;
            margin-top: 50px;
        }

        .socio-item.abandonado {
            background-color: #f3e5f5; /* Fondo morado clarito */
            border-left: 4px solid #9c27b0; /* Borde morado fuerte */
        }
    </style>
</head>

<body>

<div class="sidebar">
        
        <div class="sidebar-header">
            <div style="font-size: 12px; font-weight: normal; margin-bottom: 8px; color: #a5d8ff; text-align: left;">
                👤 <?php echo $nombre_asesor_actual; ?>
            </div>
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <span>Socios en Espera 🕒</span>
                <div id="icono-estado" title="Activo" style="width: 15px; height: 15px; background-color: #28a745; border-radius: 50%;"></div>
            </div>
        </div>

        <div class="lista-socios" id="contenedor-socios">
            <div class="mensaje-info">Cargando cola...</div>
        </div>
        
    </div>

    <div class="chat-area">
        <div class="chat-header" style="display: flex; justify-content: space-between; align-items: center;">
            <span id="header-chat">Selecciona un socio de la lista para atenderlo</span>
            <button id="btnCerrarTicket" style="background-color: #dc3545; color: white; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer; font-weight: bold; display: none;" onclick="cerrarTicket()">Terminar Chat ✖</button>
        </div>
        <div class="chat-messages" id="caja-mensajes">
            <div class="mensaje-info">Aquí aparecerá la conversación del socio.</div>
        </div>
        <div class="chat-input" id="area-input-normal">
            <input type="text" id="inputAsesor" placeholder="Escribe tu mensaje aquí..." disabled onkeypress="verificarEnter(event)">
            <button id="btnEnviar" disabled onclick="enviarMensaje()">Enviar</button>
        </div>
        <div id="area-mensaje-abandonado" style="display: none; padding: 15px; background-color: #f3e5f5; text-align: center; color: #9c27b0; border-top: 1px solid #ccc;">
            ⚠️ El socio se retiró del chat de espera.<br>
            <strong>Por favor, comunicarse inmediatamente con el socio al número: <span id="telefono-socio" style="font-size: 18px; text-decoration: underline;"></span></strong>
        </div>
    </div>

    <script>
        let sesionActiva = null;
        let intervaloMensajes;
        let tiempoInactivo = 0;
        const limiteInactividad = 0.5;

        // Resetea el contador cada vez que el asesor mueve el mouse o teclea

        window.onload = resetearInactividad;
        window.onmousemove = resetearInactividad;
        window.onkeypress = resetearInactividad;


        function resetearInactividad() {
            tiempoInactivo = 0;
            document.getElementById("icono-estado").style.backgroundColor = "#28a745"; // Verde (Activo)
            // Opcional: Enviar un AJAX rápido al backend diciendo "Estoy vivo"
        }

        // Un reloj invisible que cuenta los minutos
        setInterval(function() {
            tiempoInactivo++;
            if (tiempoInactivo >= limiteInactividad) {
                document.getElementById("icono-estado").style.backgroundColor = "#ccc"; // Gris (Inactivo)
            }
        }, 60000); // Se ejecuta cada 1 minuto
                // 5. Cerrar el ticket actual
        async function cerrarTicket() {
            if (!sesionActiva) return;
            if (!confirm("¿Estás seguro de que resolviste el caso y quieres cerrar este chat?")) return;

            try {
                await fetch('api_cerrar_sesion.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id_sesion: sesionActiva })
                });

                // Limpiamos la pantalla del asesor
                sesionActiva = null;
                document.getElementById('header-chat').textContent = "Selecciona un socio de la lista para atenderlo";
                document.getElementById('btnCerrarTicket').style.display = 'none';
                document.getElementById('caja-mensajes').innerHTML = '<div class="mensaje-info">Chat finalizado.</div>';
                document.getElementById('inputAsesor').disabled = true;
                document.getElementById('btnEnviar').disabled = true;
                
                // Paramos la lectura y refrescamos la cola
                if (intervaloMensajes) clearInterval(intervaloMensajes);
                cargarSociosEnEspera();
                
            } catch (e) {
                alert("Error al cerrar el ticket.");
            }
        }

        // 1. Cargar cola de la izquierda
        // 1. Cargar cola de la izquierda (AHORA CON DETECTOR DE ERRORES)
        async function cargarSociosEnEspera() {
            const contenedor = document.getElementById('contenedor-socios');
            try {
                const resp = await fetch('api_sesiones.php');
                const data = await resp.json();

                // NUEVO: Si PHP nos avisa que Oracle falló, lo pintamos de rojo en la pantalla
                if (data.success === false) {
                    contenedor.innerHTML = `<div class="mensaje-info" style="color: red; font-weight: bold;">❌ Error de BD: <br>${data.message}</div>`;
                    return;
                }

                // NUEVO: Si "data.data" no existe, evitamos que el panel colapse
                if (!data.data || data.data.length === 0) {
                    contenedor.innerHTML = '<div class="mensaje-info">No hay socios en espera. 🎉</div>';
                    return;
                }

                
                let html = '';
                data.data.forEach(socio => {
                    const activo = sesionActiva === socio.id_sesion ? 'activo' : '';
                    const claseAbandonado = socio.estado === 'ABANDONADO' ? 'abandonado' : '';
                    const etiquetaCronometro = socio.estado === 'ABANDONADO' ? 'Rendido' : '00:00';

                    html += `
                        <div class="socio-item ${activo} ${claseAbandonado}" data-inicio-espera="${socio.inicio_espera}" data-estado="${socio.estado}" onclick='seleccionarSocio(${socio.id_sesion}, "${socio.nombre}", "${socio.nsa}", "${socio.estado}", "${socio.telefono}")'>
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div class="socio-nombre">${socio.nombre}</div>
                                <div class="cronometro" style="font-weight: bold; color: ${socio.estado === 'ABANDONADO' ? '#9c27b0' : '#d9534f'}; font-size: 12px;">${etiquetaCronometro}</div>
                            </div>
                            
                            <div class="socio-nsa" style="margin-top: 8px;">
                                <strong>NSA:</strong> ${socio.nsa} | 📱 <strong>${socio.telefono}</strong><br>
                                <span style="font-size: 11px; color: #555;">🕒 Llegada: ${socio.hora_llegada}</span><br>
                                <span style="font-size: 10px; color: #888;">Sesión: #${socio.id_sesion} ${socio.estado === 'ABANDONADO' ? '⚠️' : ''}</span>
                            </div>
                        </div>`;
                });
                contenedor.innerHTML = html;
            } catch (e) {
                // Si PHP devuelve un error fatal (como un error 500), lo capturamos aquí
                contenedor.innerHTML = `<div class="mensaje-info" style="color: red;">❌ Fallo de conexión con api_sesiones.php.<br>Revisa que el archivo no tenga errores de sintaxis.</div>`;
                console.error("Error crítico:", e);
            }
        }

        
        
        // 2. Al hacer clic en un socio
        async function seleccionarSocio(id_sesion, nombre, nsa, estado, telefono) {
            
            // --- NUEVO: INTENTO DE BLOQUEO DE TICKET ---
            try {
                const respTicket = await fetch('api_tomar_chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id_sesion: id_sesion })
                });
                const dataTicket = await respTicket.json();

                // Si falló (porque otro compañero le dio clic primero)
                if (!dataTicket.success) {
                    alert(dataTicket.message); // Sale la alerta
                    return; // Cortamos la función aquí, NO le abrimos el chat
                }
            } catch (e) {
                console.error("Error al reclamar ticket", e);
            }
            // -------------------------------------------

            sesionActiva = id_sesion;
            
            // Pasamos la variable de PHP a Javascript
            const miNombre = "<?php echo $nombre_asesor_actual; ?>";

            document.getElementById('header-chat').innerHTML = `<b>Tú (${miNombre})</b> estás atendiendo a: ${nombre} <span style="color:#666; font-size:12px;">(NSA: ${nsa})</span>`;

            document.getElementById('btnCerrarTicket').style.display = 'block';

            // LÓGICA DE BLOQUEO SI ABANDONÓ
            if (estado === 'ABANDONADO') {
                document.getElementById('area-input-normal').style.display = 'none';
                document.getElementById('area-mensaje-abandonado').style.display = 'block';
                document.getElementById('telefono-socio').textContent = telefono;
            } else {
                document.getElementById('area-input-normal').style.display = 'flex';
                document.getElementById('area-mensaje-abandonado').style.display = 'none';
                document.getElementById('inputAsesor').disabled = false;
                document.getElementById('btnEnviar').disabled = false;
                document.getElementById('inputAsesor').focus();
            }

            cargarSociosEnEspera(); // Refrescar color de seleccionado

            cargarMensajes();
            if (intervaloMensajes) clearInterval(intervaloMensajes);
            intervaloMensajes = setInterval(cargarMensajes, 3000);
        }

        // 3. Leer los mensajes de Oracle
        async function cargarMensajes() {
            if (!sesionActiva) return;
            try {
                const resp = await fetch(`api_mensajes.php?id_sesion=${sesionActiva}`);
                const data = await resp.json();
                const caja = document.getElementById('caja-mensajes');

                let html = '';
                data.data.forEach(msg => {
                    let clase = 'msg-socio';
                    if (msg.remitente === 'ASESOR') clase = 'msg-asesor';
                    if (msg.remitente === 'SISTEMA') clase = 'msg-sistema';

                    html += `
                    <div class="burbuja ${clase}">
                        ${msg.texto}
                        <span class="hora">${msg.hora || ''}</span>
                    </div>`;
                });

                // Solo hacemos scroll hacia abajo si hay mensajes nuevos
                const alFondo = caja.scrollHeight - caja.scrollTop === caja.clientHeight;
                caja.innerHTML = html;
                if (alFondo) caja.scrollTop = caja.scrollHeight;

            } catch (e) {}
        }
        // Supongamos que tu backend te devuelve la variable 'inicio_espera' en formato timestamp o segundos
        // Convierte los segundos brutos a formato MM:SS
        function formatearTiempo(segundosTotales) {
            let minutos = Math.floor(segundosTotales / 60);
            let segundos = segundosTotales % 60;
            return minutos.toString().padStart(2, '0') + ":" + segundos.toString().padStart(2, '0');
        }

        
        
        // Calcula el tiempo real por cada socio en la lista
        function actualizarCronometros() {
            let chatsPendientes = document.querySelectorAll('.socio-item');
            
            chatsPendientes.forEach(chat => {
                let inicioStr = chat.getAttribute('data-inicio-espera');
                let estadoSocio = chat.getAttribute('data-estado');

                // Si no tiene fecha, lo saltamos
                if (!inicioStr || inicioStr === "undefined" || inicioStr === "null") return;

                let tiempoInicio = new Date(inicioStr).getTime();
                let ahora = new Date().getTime();
                let segundosEsperando = Math.floor((ahora - tiempoInicio) / 1000);
                
                // Si hay desfase de relojes, no bajamos de cero
                if (segundosEsperando < 0) {
                    segundosEsperando = 0;
                }

                // SOLO calculamos colores y tiempos si NO está abandonado
                if (estadoSocio !== 'ABANDONADO') {
                    chat.querySelector('.cronometro').innerText = formatearTiempo(segundosEsperando);

                    if (segundosEsperando >= 45) {
                        chat.style.backgroundColor = "#ffcccc"; // Rojo peligro
                    } else if (!chat.classList.contains('activo')) {
                        chat.style.backgroundColor = ""; // Color normal
                    }
                }
            });
        }
            // Ejecutar esto cada segundo para que el cronómetro se mueva en vivo
            setInterval(actualizarCronometros, 1000);

        // 4. Enviar mensaje del Asesor
        async function enviarMensaje() {
            const input = document.getElementById('inputAsesor');
            const texto = input.value.trim();
            if (!texto || !sesionActiva) return;

            input.value = ''; // Limpiamos la caja

            try {
                await fetch('api_guardar_mensaje.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        id_sesion: sesionActiva,
                        mensaje: texto
                    })
                });
                cargarMensajes(); // Refrescamos para ver nuestro propio mensaje
            } catch (e) {
                alert("Error al enviar mensaje");
            }
        }

        function verificarEnter(e) {
            if (e.key === 'Enter') enviarMensaje();
        }

        // Iniciar
        cargarSociosEnEspera();
        setInterval(cargarSociosEnEspera, 10000); // Refrescar cola cada 10s
    </script>
</body>

</html>