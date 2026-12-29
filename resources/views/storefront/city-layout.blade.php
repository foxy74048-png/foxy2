@props(['title', 'description', 'city' => null, 'q' => '', 'bag' => null, 'noindex' => false])
{{-- Commerce da Cidade: visual da Foxy (não o de uma loja), roxo sóbrio. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @if ($noindex || $city === \App\Commerce\Commerce::DEMO_CITY)<meta name="robots" content="noindex">@endif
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
        textarea { font: inherit; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px; width: 100%; background: #fff; resize: vertical; }
        select { font: inherit; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px; width: 100%; background: #fff; }
        input { font: inherit; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px; width: 100%; background: #fff; }
        .btn { display: inline-block; background: var(--brand); color: #fff; border: 0; border-radius: 10px; padding: 11px 20px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn:hover { filter: brightness(.92); }
        main { padding: 24px 0 48px; }
        h1 { font-size: 1.7rem; line-height: 1.25; margin: 0 0 8px; } h2 { font-size: 1.2rem; margin: 32px 0 12px; }
        .muted { color: var(--muted); font-size: .9rem; }
        .chips { display: flex; gap: 8px; flex-wrap: wrap; margin: 16px 0; }
        .chips a { padding: 6px 14px; border: 1px solid var(--line); border-radius: 999px; background: #fff; text-decoration: none; color: var(--ink); font-size: .9rem; }
        .near { display: flex; gap: 8px 14px; flex-wrap: wrap; align-items: center; margin: 0 0 12px; }
        .near .chips { margin: 0; }
        .chips button { padding: 6px 14px; border: 1px solid var(--line); border-radius: 999px; background: #fff; color: var(--ink); font: inherit; font-size: .9rem; cursor: pointer; }
        .btn.light { background: #fff; color: var(--brand); border: 1px solid var(--brand); }
        .link { background: none; border: 0; padding: 6px 0; font: inherit; color: var(--brand); text-decoration: underline; cursor: pointer; }
        .item { display: flex; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--line); flex-wrap: wrap; }
        .item img { width: 56px; height: 56px; object-fit: cover; border-radius: 8px; flex: none; }
        .item .what { flex: 1 1 160px; min-width: 0; overflow-wrap: anywhere; }
        .item input { width: 76px; padding: 8px; }
        button:focus-visible, .btn:focus-visible { outline: 3px solid var(--brand); outline-offset: 2px; }
        .chips button.on, .chips a.on { background: var(--brand); border-color: var(--brand); color: #fff; }
        .stores { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); }
        .grid { display: grid; gap: 16px; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 14px; padding: 16px; color: inherit; text-decoration: none; display: block; }
        .store { display: flex; gap: 12px; align-items: flex-start; }
        .store .logo { flex: 0 0 52px; height: 52px; border-radius: 12px; display: flex; align-items: center; justify-content: center; overflow: hidden; color: #fff; font-weight: 700; font-size: 1.3rem; }
        .store .logo img { width: 100%; height: 100%; object-fit: contain; background: #fff; }
        .tag { display: inline-block; background: #e6f4ea; color: #14532d; border-radius: 999px; padding: 1px 10px; font-size: .8rem; font-weight: 600; margin-top: 4px; }
        .tile { padding: 0; overflow: hidden; }
        .hero { background: var(--brand); color: #fff; border-radius: 18px; padding: 28px; margin-bottom: 20px; }
        .hero h1 { font-size: clamp(1.5rem, 4vw, 2.1rem); }
        .hero p { margin: 0; max-width: 640px; }
        .hero ul { list-style: none; margin: 18px 0 0; padding: 0; display: grid; gap: 10px 24px; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); font-size: .95rem; }
        .hero li strong { display: block; }
        .shop { display: flex; flex-direction: column; gap: 12px; }
        .photos { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-top: auto; }
        .photos img { width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: 8px; display: block; }
        .filters { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin: 0 0 8px; }
        .filters label { display: flex; gap: 8px; align-items: center; white-space: nowrap; }
        .filters input, .filters select { width: auto; padding: 7px 10px; }
        .filters input { max-width: 110px; }
        .filters .btn { padding: 8px 16px; }
        .ask { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px 24px; margin-top: 32px; }
        .card a:focus-visible, a.card:focus-visible, .chips a:focus-visible { outline: 3px solid var(--brand); outline-offset: 2px; }
        a.card:hover { border-color: var(--brand); }
        .tile .ph { aspect-ratio: 1; background: #ecebf1; display: flex; align-items: center; justify-content: center; color: var(--muted); }
        .tile .ph img { width: 100%; height: 100%; object-fit: cover; }
        .tile .info { padding: 10px 12px; }
        .price { font-weight: 700; }
        @media (max-width: 600px) {
            /* No celular as lojas aparecem logo: filtros numa linha que desliza com o dedo. */
            main { padding-top: 16px; }
            .hero { padding: 18px; margin-bottom: 14px; }
            .hero ul { display: none; }
            .chips { flex-wrap: nowrap; overflow-x: auto; margin: 12px -16px; padding: 3px 16px; scrollbar-width: none; }
            .chips a, .chips button { flex: none; }
            .near .chips { margin: 0 -16px; max-width: 100vw; }
            h2 { margin-top: 20px; }
        }
        footer { border-top: 1px solid var(--line); padding: 20px 0; color: var(--muted); font-size: .85rem; background: #fff; }
    </style>
</head>
<body>
@if ($city === \App\Commerce\Commerce::DEMO_CITY)<div role="note" style="background:#fff3cd;color:#5c4400;text-align:center;padding:8px 16px;font-size:.9rem;"><strong>Demonstração.</strong> Lojas e produtos fictícios. Não pague e não use seus dados reais.</div>@endif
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
        <div style="margin-top:6px;"><a href="{{ route('commerce.city.index') }}">Outras cidades</a> · <a href="{{ route('commerce.city.how') }}">Como funciona</a> · <a href="{{ route('commerce.city.privacy') }}">Privacidade</a> · <a href="{{ route('commerce.city.merchants') }}">Tenho uma loja</a> · <a href="{{ route('commerce.city.courier.create') }}">Faço entregas e fretes</a> · Feito com Foxy Commerce</div>
    </div>
</footer>
</body>
</html>
