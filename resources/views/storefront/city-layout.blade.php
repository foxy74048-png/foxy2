@props(['title', 'description', 'city' => null, 'q' => '', 'bag' => null, 'noindex' => false])
{{-- Commerce da Cidade: visual da Foxy (não o de uma loja), roxo sóbrio. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @if ($noindex)<meta name="robots" content="noindex">@endif
    <meta name="description" content="{{ $description }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Commerce da Cidade">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <style>
        :root { --brand: #4c3a9e; --ink: #1d1b26; --muted: #5f5e69; --line: #e2e1e8; --bg: #f7f7f9; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: var(--bg); line-height: 1.5; }
        a { color: var(--brand); }
        .wrap { max-width: 1120px; margin: 0 auto; padding: 0 16px; }
        header { background: #fff; border-bottom: 1px solid var(--line); }
        header .wrap { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; padding-top: 14px; padding-bottom: 14px; }
        .brand { font-weight: 700; font-size: 1.15rem; color: var(--ink); text-decoration: none; }
        .brand small { display: block; font-weight: 400; color: var(--muted); font-size: .85rem; }
        .search { flex: 1 1 280px; display: flex; gap: 8px; }
        select { font: inherit; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px; width: 100%; background: #fff; }
        input { font: inherit; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px; width: 100%; background: #fff; }
        .btn { display: inline-block; background: var(--brand); color: #fff; border: 0; border-radius: 10px; padding: 11px 20px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn:hover { filter: brightness(.92); }
        main { padding: 24px 0 48px; }
        h1 { font-size: 1.7rem; line-height: 1.25; margin: 0 0 8px; } h2 { font-size: 1.2rem; margin: 32px 0 12px; }
        .muted { color: var(--muted); font-size: .9rem; }
        .chips { display: flex; gap: 8px; flex-wrap: wrap; margin: 16px 0; }
        .chips a { padding: 6px 14px; border: 1px solid var(--line); border-radius: 999px; background: #fff; text-decoration: none; color: var(--ink); font-size: .9rem; }
        .chips a.on { background: var(--brand); border-color: var(--brand); color: #fff; }
        .stores { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); }
        .grid { display: grid; gap: 16px; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 14px; padding: 16px; color: inherit; text-decoration: none; display: block; }
        .store { display: flex; gap: 12px; align-items: flex-start; }
        .store .logo { flex: 0 0 52px; height: 52px; border-radius: 12px; display: flex; align-items: center; justify-content: center; overflow: hidden; color: #fff; font-weight: 700; font-size: 1.3rem; }
        .store .logo img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
        .tag { display: inline-block; background: #e6f4ea; color: #14532d; border-radius: 999px; padding: 1px 10px; font-size: .8rem; font-weight: 600; margin-top: 4px; }
        .tile { padding: 0; overflow: hidden; }
        .tile .ph { aspect-ratio: 1; background: #ecebf1; display: flex; align-items: center; justify-content: center; color: var(--muted); }
        .tile .ph img { width: 100%; height: 100%; object-fit: cover; }
        .tile .info { padding: 10px 12px; }
        .price { font-weight: 700; }
        footer { border-top: 1px solid var(--line); padding: 20px 0; color: var(--muted); font-size: .85rem; background: #fff; }
    </style>
</head>
<body>
<header>
    <div class="wrap">
        <a class="brand" href="{{ $city ? route('commerce.city.show', $city) : route('commerce.city.index') }}">Commerce da Cidade<small>as lojas daqui, na sua casa</small></a>
        @if ($city)
            <form class="search" method="GET" action="{{ route('commerce.city.show', $city) }}"><input name="q" value="{{ $q }}" maxlength="80" placeholder="O que você procura?" aria-label="Buscar nas lojas da cidade"><button class="btn" type="submit">Buscar</button></form>
            <a href="{{ route('commerce.city.bag', $city) }}">Sacola{{ $bag ? ' ('.$bag.')' : '' }}</a>
        @endif
    </div>
</header>
<main><div class="wrap">{{ $slot }}</div></main>
<footer>
    <div class="wrap">
        Cada loja vende, recebe e entrega por conta própria. O pagamento vai direto para a loja.
        <div style="margin-top:6px;"><a href="{{ route('commerce.city.index') }}">Outras cidades</a> · <a href="{{ route('commerce.city.how') }}">Como funciona</a> · <a href="{{ route('commerce.city.merchants') }}">Tenho uma loja</a> · <a href="{{ route('commerce.city.courier.create') }}">Faço entregas e fretes</a> · Feito com Foxy Commerce</div>
    </div>
</footer>
</body>
</html>
