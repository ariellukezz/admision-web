<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; }
        h1 { font-size: 16px; margin-bottom: 4px; }
        p { margin-top: 0; color: #555; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #999; padding: 5px; text-align: left; }
        th { background: #e8eef5; }
    </style>
</head>
<body>
    <h1>Postulantes aptos con inscripción activa</h1>
    <p>Proceso: {{ $proceso }} | Total: {{ $datos->count() }}</p>
    <table>
        <thead>
            <tr>
                <th>Código</th>
                <th>Programa</th>
                <th>Primer apellido</th>
                <th>Segundo apellido</th>
                <th>N° documento</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($datos as $dato)
                <tr>
                    <td>{{ $dato->codigo }}</td>
                    <td>{{ $dato->programa }}</td>
                    <td>{{ $dato->primer_apellido }}</td>
                    <td>{{ $dato->segundo_apellido }}</td>
                    <td>{{ $dato->nro_doc }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">No se encontraron postulantes.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
