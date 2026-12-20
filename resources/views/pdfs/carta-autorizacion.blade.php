<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cartas de Autorización de Retiro de Encomienda</title>
    <style>
        @page {
            margin: 2cm 2.2cm;
        }

        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 11px;
            line-height: 1.5;
            color: #1f2937;
        }

        .cabecera {
            width: 100%;
            border-bottom: 2px solid #0d6efd;
            padding-bottom: 10px;
            margin-bottom: 18px;
        }

        .cabecera td {
            vertical-align: middle;
        }

        .cabecera .logo {
            width: 70px;
        }

        .cabecera .logo img {
            max-width: 64px;
            max-height: 64px;
        }

        .cabecera .empresa {
            font-size: 17px;
            font-weight: bold;
            letter-spacing: 0.5px;
            color: #0b3a86;
        }

        .cabecera .empresa small {
            display: block;
            font-size: 9px;
            font-weight: normal;
            letter-spacing: 1.5px;
            color: #64748b;
            text-transform: uppercase;
        }

        h1 {
            font-size: 13px;
            text-align: center;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 0 0 16px;
            color: #0b3a86;
        }

        .meta {
            width: 100%;
            margin-bottom: 14px;
            font-size: 10.5px;
        }

        .meta td {
            padding: 2px 0;
        }

        .meta .derecha {
            text-align: right;
        }

        p {
            margin: 0 0 9px;
            text-align: justify;
        }

        .etiqueta {
            font-weight: bold;
        }

        .datos {
            width: 100%;
            margin: 10px 0 12px;
            border-collapse: collapse;
        }

        .datos td {
            padding: 3px 6px;
            border: 1px solid #cbd5e1;
        }

        .datos td.titulo {
            background: #eef2ff;
            font-weight: bold;
            width: 32%;
            color: #0b3a86;
        }

        .declaracion {
            border-left: 3px solid #0d6efd;
            background: #f8fafc;
            padding: 8px 10px;
            margin: 12px 0;
        }

        .declaracion .titulo {
            font-weight: bold;
            text-transform: uppercase;
            font-size: 10.5px;
            color: #0b3a86;
            margin-bottom: 4px;
        }

        .firma {
            margin-top: 26px;
            text-align: center;
            page-break-inside: avoid;
        }

        .firma .imagen {
            height: 70px;
            margin-bottom: 4px;
        }

        .firma .imagen img {
            max-height: 70px;
            max-width: 220px;
        }

        .firma .linea {
            width: 260px;
            margin: 0 auto 4px;
            border-top: 1px solid #334155;
        }

        .firma .nombre {
            font-weight: bold;
        }

        .firma .nota {
            font-size: 9px;
            color: #64748b;
        }

        .anexo {
            margin-top: 22px;
            border: 1px dashed #94a3b8;
            padding: 8px;
            text-align: center;
            page-break-inside: avoid;
        }

        .anexo .titulo {
            font-size: 9.5px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #475569;
            margin-bottom: 6px;
        }

        .anexo img {
            max-height: 190px;
            max-width: 100%;
        }

        .anexo .vacio {
            height: 110px;
            line-height: 110px;
            color: #94a3b8;
            font-size: 9.5px;
        }

        .auditoria {
            margin-top: 18px;
            padding-top: 8px;
            border-top: 1px solid #cbd5e1;
            font-size: 8.5px;
            color: #64748b;
            text-align: justify;
        }

        .auditoria .titulo {
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 3px;
        }

        .auditoria .hash {
            word-break: break-all;
            font-family: "DejaVu Sans Mono", monospace;
        }
    </style>
</head>
<body>
@foreach ($cartas as $carta)
    <div class="carta"@if (! $loop->last) style="page-break-after: always;"@endif>
        @include('pdfs.partials.carta-autorizacion-contenido', $carta)
    </div>
@endforeach
</body>
</html>
