<table style="width: 100%; border: none; font-family: 'dejavusanscondensed', sans-serif;">
    <tr>
        <td style="width: 70px; text-align: left; border: none; padding: 4px 6px;">
            <img src="{{ public_path('imagenes/logotiny.png') }}" width="55">
        </td>
        <td style="text-align: center; border: none; padding: 4px 6px;">
            <div style="font-size: 11pt; font-weight: 600; color: #0f172a;">Universidad Nacional del Altiplano de Puno</div>
            <div style="font-size: 9pt; color: #334155;">Vicerrectorado Académico — Dirección de Admisión</div>
            <div style="margin-top: 4px; font-size: 9pt; font-weight: 600; color: #1e293b;">
                Relación de postulantes aptos — {{ $proceso->nombre ?? 'Proceso de Admisión' }}
            </div>
        </td>
        <td style="width: 70px; text-align: right; border: none; padding: 4px 6px;">
            <img src="{{ public_path('imagenes/logoDAD.png') }}" width="60">
        </td>
    </tr>
</table>
<div style="border-bottom: 1.5px solid #1e293b; margin: 6px 0 0;"></div>
