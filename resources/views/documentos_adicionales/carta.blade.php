<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            size: A4;
            margin: 0;
        }

        body {
            margin: 0;
            color: #000;
            font-family: "DejaVu Serif", serif;
            font-size: 12px;
        }

        .carta {
            padding: 52mm 25mm 20mm;
        }

        .encabezado {
            margin-bottom: 11mm;
            text-align: center;
        }

        h1 {
            margin: 0 0 2mm;
            font-size: 16px;
            text-decoration: underline;
        }

        .subtitulo {
            margin: 0;
            font-size: 11px;
            text-align: center;
        }

        .campo {
            margin: 0 0 5mm;
        }

        .linea {
            display: inline-block;
            height: 12px;
            border-bottom: 1px solid #000;
            vertical-align: bottom;
        }

        .nombre {
            width: 108mm;
        }

        .dni {
            width: 45mm;
        }

        p {
            margin: 0 0 4mm;
            line-height: 1.45;
            text-align: justify;
        }

        .fecha {
            margin-top: 5mm;
            text-align: right;
        }

        .firmas {
            width: 100%;
            margin-top: 16mm;
            border-collapse: collapse;
            text-align: center;
        }

        .firmas td {
            vertical-align: bottom;
        }

        .firma {
            width: 55%;
            padding: 0 8mm 0;
        }

        .firma-linea {
            height: 22mm;
            border-bottom: 1px solid #000;
        }

        .foto-contenedor {
            width: 45%;
        }

        .foto {
            width: 18mm;
            height: 24mm;
            margin: 0 auto 2mm;
            border: 1px solid #000;
        }

        .etiqueta {
            font-size: 10px;
        }
    </style>
</head>
<body>
    <main class="carta">
        <header class="encabezado">
            <h1>CARTA DE COMPROMISO</h1>
            <p class="subtitulo">Cumplimiento del Reglamento General de Admisión</p>
        </header>

        <div class="campo">
            <strong>Apellidos y nombres:</strong>
            <span class="linea nombre"></span>
        </div>
        <div class="campo">
            <strong>DNI N.°:</strong>
            <span class="linea dni"></span>
        </div>

        <p>Señor Director de la Dirección de Admisión:</p>

        <p>
            En mi condición de postulante a la Universidad Nacional del Altiplano – Puno, declaro
            haber leído y conocer las disposiciones establecidas en el Reglamento General de
            Admisión 2027 vigente y aplicable a la convocatoria en la que participo.
        </p>

        <p>
            Asimismo, me comprometo a cumplir estrictamente las disposiciones establecidas en dicho
            reglamento y a abstenerme de realizar cualquier acto que contravenga sus disposiciones
            durante todas las etapas del examen de admisión GENERAL PRIMERA OPORTUNIDAD 2027 - I.
        </p>

        <p>
            Declaro conocer y aceptar las consecuencias y sanciones previstas en el Reglamento
            General de Admisión en caso de incumplimiento.
        </p>

        <p>En señal de conformidad y aceptación, suscribo la presente carta de compromiso.</p>

        <p class="fecha">Puno, ____ de diciembre de 2026.</p>

        <table class="firmas">
            <tr>
                <td class="firma">
                    <div class="firma-linea"></div>
                    <div class="etiqueta">Firma del postulante</div>
                </td>
                <td class="foto-contenedor">
                    <div class="foto"></div>
                    <div class="etiqueta">Huella del postulante</div>
                </td>
            </tr>
        </table>
    </main>
</body>
</html>
