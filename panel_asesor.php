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
    </style>
</head>

<body>

    <div class="sidebar">
        <div class="sidebar-header">Socios en Espera 🕒</div>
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
        <div class="chat-input">
            <input type="text" id="inputAsesor" placeholder="Escribe tu mensaje aquí..." disabled onkeypress="verificarEnter(event)">
            <button id="btnEnviar" disabled onclick="enviarMensaje()">Enviar</button>
        </div>
    </div>

    <script>
        let sesionActiva = null;
        let intervaloMensajes;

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
        async function cargarSociosEnEspera() {
            try {
                const resp = await fetch('api_sesiones.php');
                const data = await resp.json();
                const contenedor = document.getElementById('contenedor-socios');

                if (data.data.length === 0) {
                    contenedor.innerHTML = '<div class="mensaje-info">No hay socios en espera. 🎉</div>';
                    return;
                }

                let html = '';
                data.data.forEach(socio => {
                    const activo = sesionActiva === socio.id_sesion ? 'activo' : '';
                    html += `
                        <div class="socio-item ${activo}" onclick='seleccionarSocio(${socio.id_sesion}, "${socio.nombre}", "${socio.nsa}")'>
                            <div class="socio-nombre">${socio.nombre}</div>
                            <div class="socio-nsa">NSA: ${socio.nsa} | Sesión: #${socio.id_sesion}</div>
                        </div>`;
                });
                contenedor.innerHTML = html;
            } catch (e) {}
        }

        // 2. Al hacer clic en un socio
        function seleccionarSocio(id_sesion, nombre, nsa) {
            sesionActiva = id_sesion;
            document.getElementById('header-chat').textContent = `Atendiendo a: ${nombre} (NSA: ${nsa})`;
            document.getElementById('inputAsesor').disabled = false;
            document.getElementById('btnEnviar').disabled = false;
            document.getElementById('inputAsesor').focus();
            document.getElementById('btnCerrarTicket').style.display = 'block';

            cargarSociosEnEspera(); // Refrescar color de seleccionado

            // Cargar mensajes inmediatamente y luego cada 3 segundos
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
        setInterval(cargarSociosEnEspera, 5000); // Refrescar cola cada 5s
    </script>
</body>

</html>