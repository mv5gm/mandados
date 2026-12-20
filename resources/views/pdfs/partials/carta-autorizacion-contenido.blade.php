    <table class="cabecera">
        <tr>
            <td class="logo">
                @if ($logo_url)
                    <img src="{{ $logo_url }}" alt="{{ $app_nombre }}">
                @endif
            </td>
            <td>
                <div class="empresa">
                    {{ $app_nombre }}
                    <small>Gestión de encomiendas y mensajería</small>
                </div>
            </td>
        </tr>
    </table>

    <h1>Constancia de Autorización y Mandato de Retiro de Encomienda</h1>

    <table class="meta">
        <tr>
            <td>Ciudad: <span class="etiqueta">{{ $ciudad_agencia }}</span>, Estado: <span class="etiqueta">{{ $estado_agencia }}</span></td>
            <td class="derecha">Fecha: <span class="etiqueta">{{ $fecha }}</span> | Hora: <span class="etiqueta">{{ $hora }}</span></td>
        </tr>
        <tr>
            <td colspan="2">N.º de Orden en Plataforma: <span class="etiqueta">{{ $orden_id }}</span></td>
        </tr>
    </table>

    <p>
        <span class="etiqueta">Señores:</span><br>
        MRW (Mensajeros Radio Worldwide)<br>
        Agencia: <span class="etiqueta">{{ trim($agencia_codigo.' '.$agencia_nombre) }}</span><br>
        Presente.-
    </p>

    <p>
        Yo, <span class="etiqueta">{{ $cliente_nombre }}</span>, mayor de edad, de nacionalidad {{ $cliente_nacionalidad }},
        titular de la Cédula de Identidad N.º <span class="etiqueta">{{ $cliente_cedula ?: 'No indicada' }}</span>
        @if ($cliente_rif) (o RIF <span class="etiqueta">{{ $cliente_rif }}</span>) @endif, con domicilio en {{ $cliente_domicilio }}, número de teléfono {{ $cliente_telefono ?: 'No indicado' }}
        y correo electrónico {{ $cliente_correo ?: 'No indicado' }}, por medio del presente documento y de conformidad
        con lo establecido en los artículos 1.684 y siguientes del Código Civil de la República Bolivariana de Venezuela
        (referentes al Contrato de Mandato), así como la Ley sobre Mensajes de Datos y Firmas Electrónicas,
        <span class="etiqueta">OTORGO AUTORIZACIÓN EXPRESA Y ESPECÍFICA</span> a:
    </p>

    <p>
        <span class="etiqueta">{{ $conductor_nombre }}</span>, mayor de edad, titular de la Cédula de Identidad N.º
        <span class="etiqueta">{{ $conductor_cedula ?: 'No indicada' }}</span>, teléfono {{ $conductor_telefono ?: 'No indicado' }},
        en su carácter de repartidor independiente registrado en la plataforma tecnológica {{ $app_nombre }},
        para que en mi nombre y representación proceda a <span class="etiqueta">RETIRAR</span> la encomienda
        identificada con los siguientes datos:
    </p>

    <table class="datos">
        <tr>
            <td class="titulo">Número de Guía / Tracking MRW</td>
            <td>{{ $tracking_mrw ?: 'No indicado' }}</td>
        </tr>
        <tr>
            <td class="titulo">Remitente (si aplica)</td>
            <td>{{ $remitente ?: 'No aplica' }}</td>
        </tr>
        <tr>
            <td class="titulo">Agencia MRW de Destino</td>
            <td>{{ trim($agencia_codigo.' '.$agencia_nombre) }}</td>
        </tr>
    </table>

    <p>
        Asimismo, autorizo al ciudadano arriba identificado para que firme el comprobante o acuse de recibo
        correspondiente en la taquilla de esa agencia y realice los trámites operativos estrictamente necesarios
        para la entrega física del paquete (incluyendo la verificación del estado exterior del embalaje).
    </p>

    <div class="declaracion">
        <div class="titulo">Declaración de Responsabilidad</div>
        <p style="margin-bottom: 0;">
            El suscrito declara bajo fe de juramento ser el destinatario legítimo de la encomienda antes descrita,
            que su contenido es de lícito comercio conforme a las leyes venezolanas y asume plena responsabilidad
            por cualquier gestión derivada del presente mandato, relevando a MRW de cualquier reclamo posterior
            a la entrega efectiva realizada al autorizado aquí designado.
        </p>
    </div>

    <p>
        Se adjunta al presente documento la copia legible de mi Cédula de Identidad laminada para la debida
        verificación por parte del operador de taquilla.
    </p>

    <p>Sin más a que hacer referencia, se suscribe en señal de conformidad y aceptación:</p>

    <div class="firma">
        <div class="imagen">
            @if ($firma_url)
                <img src="{{ $firma_url }}" alt="Firma del titular">
            @else
                &nbsp;
            @endif
        </div>
        <div class="linea"></div>
        <div class="nombre">{{ $cliente_nombre }}</div>
        <div class="nota">Firma del Titular / Mandante</div>
        <div class="nota">C.I.: {{ $cliente_cedula ?: 'No indicada' }}</div>
    </div>

    <div class="anexo">
        <div class="titulo">Anexo: imagen de la Cédula de Identidad del cliente</div>
        @if ($cedula_url)
            <img src="{{ $cedula_url }}" alt="Cédula de identidad del cliente">
        @else
            <div class="vacio">Imagen de la cédula no disponible en el sistema.</div>
        @endif
    </div>

    <div class="auditoria">
        <div class="titulo">Pie de auditoría electrónica (validez según Ley sobre Mensajes de Datos y Firmas Electrónicas)</div>
        Documento generado electrónicamente a través de {{ $app_nombre }}.<br>
        ID de Transacción: <span class="hash">{{ $transaccion_id }}</span> |
        Fecha/Hora UTC: {{ $timestamp_utc }} |
        IP de Origen: {{ $ip_origen }}<br>
        Hash de Integridad (SHA-256): <span class="hash">{{ $hash_integridad }}</span>
    </div>
