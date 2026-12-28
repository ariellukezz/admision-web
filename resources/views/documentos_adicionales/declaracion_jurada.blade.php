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

        .declaracion {
            padding: 27mm 25mm 18mm;
        }

        .encabezado {
            margin-bottom: 9mm;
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
            margin: 0 0 4mm;
        }

        .linea {
            display: inline-block;
            height: 12px;
            border-bottom: 1px solid #000;
            vertical-align: bottom;
        }

        .nombre {
            width: 120mm;
        }

        .dni {
            width: 50mm;
        }

        .institucion {
            width: 95mm;
        }

        .separador {
            margin: 8mm 0 5mm;
            border-bottom: 1px solid #000;
        }

        .declaracion-titulo {
            margin-bottom: 4mm;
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
            margin-top: 12mm;
            border-collapse: collapse;
            text-align: center;
        }

        .firmas td {
            vertical-align: bottom;
        }

        .firma {
            width: 65%;
            padding: 0 8mm;
        }

        .firma-linea {
            width: 48mm;
            height: 22mm;
            margin: 0 auto;
            border-bottom: 1px solid #000;
        }

        .huella-contenedor {
            width: 35%;
        }

        .huella {
            width: 18mm;
            height: 24mm;
            margin: 0 auto 2mm;
            border: 1px solid #000;
        }

        .etiqueta {
            font-size: 10px;
        }

        .nota {
            margin: 12mm 4mm 0;
            font-size: 10px;
            line-height: 1.35;
            text-align: left;
        }
    </style>
</head>
<body>
    <main class="declaracion">
        <header class="encabezado">
            <h1>DECLARACIÓN JURADA</h1>
            <p class="subtitulo">Conclusión de estudios de educación secundaria</p>
        </header>

        <div class="campo">
            <strong>Apellidos y nombres:</strong>
            <span class="linea nombre"></span>
        </div>
        <div class="campo">
            <strong>DNI N.°:</strong>
            <span class="linea dni"></span>
        </div>
        <div class="campo">
            <strong>Institución Educativa Secundaria:</strong>
            <span class="linea institucion"></span>
        </div>

        <div class="separador"></div>
        <p class="declaracion-titulo"><strong>DECLARO BAJO JURAMENTO:</strong></p>

        <p>
            Que he concluido satisfactoriamente mis estudios de educación secundaria y que, a la
            fecha de mi inscripción, no cuento con el Certificado de Estudios ni con la Constancia
            de Logros de Aprendizaje con las calificaciones actualizadas.
        </p>

        <p>
            En consecuencia, en caso de alcanzar una vacante, me comprometo a presentar el
            Certificado de Estudios original que acredite la conclusión satisfactoria de la
            educación secundaria durante el proceso de control biométrico.
        </p>

        <p>
            Asimismo, declaro conocer y aceptar que, de incumplir con la presentación del referido
            documento, perderé la vacante obtenida en el examen de admisión <strong>PRIMERA OPORTUNIDAD 2027 - I</strong>,
            conforme a lo establecido en el artículo 44 del Reglamento General de Admisión 2027.
        </p>

        <p>
            En señal de conformidad, suscribo la presente Declaración Jurada, asumiendo la
            responsabilidad por la veracidad de la información proporcionada.
        </p>

        <p class="fecha">Puno, ____ de diciembre de 2026.</p>

        <table class="firmas">
            <tr>
                <td class="firma">
                    <div class="firma-linea"></div>
                    <div class="etiqueta">Firma del postulante</div>
                </td>
                <td class="huella-contenedor">
                    <div class="huella"></div>
                    <div class="etiqueta">Huella del postulante</div>
                </td>
            </tr>
        </table>

        <p class="nota">
            <strong>Nota:</strong> En el caso de los postulantes menores de edad, la Declaración
            Jurada deberá contar con la firma del postulante y, adicionalmente, con la firma de su
            padre, madre o apoderado.
        </p>
    </main>
</body>
</html>
