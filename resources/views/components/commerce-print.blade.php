{{-- Página de impressão (lista de separação, etiquetas): sem menu, botão de imprimir que some no papel. --}}
@props(["title" => "", "css" => "", "back" => null, "backLabel" => "Voltar à expedição"])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — Foxy Commerce</title>
    <link rel="stylesheet" href="/core/foxy-core.css">
    <style>
        body { background: #fff; color: #111; padding: 24px; }
        .print-bar { display: flex; gap: 8px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #ccc; padding: 6px 8px; text-align: left; vertical-align: top; }
        .box { display: inline-block; width: 16px; height: 16px; border: 1.5px solid #333; }
        h1 { font-size: 1.3rem; margin: 0 0 4px; }
        h2 { font-size: 1.05rem; margin: 20px 0 6px; }
        {!! $css !!}
        @media print { .print-bar, .no-print { display: none !important; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="print-bar">
        <button type="button" onclick="window.print()">Imprimir</button>
        <a class="button secondary" href="{{ $back ?? route('commerce.fulfillment') }}">{{ $backLabel }}</a>
        @if (session('status'))<span class="alert success" style="margin:0;">{{ session('status') }}</span>@endif
        @if ($errors->any())<span class="alert error" style="margin:0;">{{ $errors->first() }}</span>@endif
    </div>
    {{ $slot }}
</body>
</html>
