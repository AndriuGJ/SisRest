<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ticket para imprimir</title>
    <style>
        :root { color-scheme: light; }
        body { margin: 0; background: #fff; color: #18181b; }
        .acciones { position: sticky; top: 0; display: flex; justify-content: center; background: #fff; border-bottom: 1px solid #e4e4e7; padding: .75rem; }
        button { padding: .6rem .9rem; border: 0; border-radius: .5rem; background: #166534; color: #fff; font: 600 .875rem system-ui, sans-serif; cursor: pointer; }
        .ticket { box-sizing: border-box; width: {{ $ancho }}mm; max-width: 100%; margin: auto; padding: 4mm; text-align: center; }
        .ticket img { display: block; max-width: 100%; margin: 0 auto 2mm; }
        pre { margin: 0; font: 7pt/1.4 monospace; text-align: left; white-space: pre-wrap; overflow-wrap: anywhere; }
        @if ($esPdf ?? false)
            @page { margin: 4mm; }
            .ticket { width: auto; padding: 0; }
            .ticket img { max-height: 69pt; }
            .ticket img.logo { max-height: 45pt; }
            pre { white-space: pre; font: 7pt/10pt Courier, monospace; }
        @else
            @page { size: {{ $ancho }}mm 210mm; margin: 3mm; }
        @endif
        @media print {
            .acciones { display: none; }
            .ticket { width: auto; padding: 0; }
        }
    </style>
</head>
<body>
    @unless ($esPdf ?? false)
    <div class="acciones"><button id="imprimir-ticket" type="button">Imprimir desde el navegador</button></div>
    @endunless
    <main class="ticket">
        @if ($logo)
            <img class="logo" src="{{ $logo }}" alt="Logo" width="64">
        @endif
        <pre>{{ $texto }}</pre>
        @if ($qr)
            <img src="{{ $qr }}" alt="Código QR del comprobante" width="92" height="92">
        @endif
    </main>
    @unless ($esPdf ?? false)
    <script>
        document.getElementById('imprimir-ticket').addEventListener('click', () => window.print());

        @if (request()->boolean('auto'))
            window.addEventListener('load', () => {
                if (window === window.parent) return;

                const intento = 'sisrest:impresion:' + window.location.pathname;
                try {
                    if (sessionStorage.getItem(intento)) return;
                    sessionStorage.setItem(intento, '1');
                } catch {
                    // El navegador puede bloquear el almacenamiento de sesión.
                }

                window.print();
            }, { once: true });
        @endif
    </script>
    @endunless
</body>
</html>
