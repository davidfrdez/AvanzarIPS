<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invitación al portal – Avanzar IPS</title>
</head>
<body style="margin:0;padding:32px 16px;background:#eef0f8;font-family:Arial,sans-serif;color:#1f2937;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;padding:32px;">
        <h1 style="font-size:20px;margin:0 0 16px;color:#4f46e5;">Portal de Avanzar IPS</h1>
        <p style="margin:0 0 12px;line-height:1.5;">Avanzar IPS te invitó a su portal de pacientes y responsables. Allí podrás ver las próximas citas, los consentimientos que firmaste y radicar peticiones, quejas, reclamos, sugerencias o felicitaciones.</p>
        <p style="margin:0 0 8px;line-height:1.5;">Tu código de activación es:</p>
        <p style="font-family:'Courier New',monospace;font-size:28px;letter-spacing:6px;font-weight:bold;margin:0 0 16px;">{{ $codigo }}</p>
        <p style="margin:0 0 16px;line-height:1.5;">Entra a <a href="{{ $url }}" style="color:#4f46e5;">{{ $url }}</a>, escribe este correo, el código y la contraseña que quieras usar.</p>
        <p style="margin:0;font-size:13px;color:#6b7280;line-height:1.5;">El código vence y solo admite unos pocos intentos. Si no esperabas esta invitación, ignora este correo; nadie podrá entrar sin el código.</p>
    </div>
</body>
</html>
