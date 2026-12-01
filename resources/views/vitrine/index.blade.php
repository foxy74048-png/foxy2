@php
    $studio = rtrim(config('foxy.products.studio_url'), '/');
    $founderCode = config('foxy.products.founder_code');
    // Preços dos planos do Foxy Studio. Fonte: Admin do Studio → Planos (o Core não lê o banco do Studio):
    // mudou lá, mudar aqui. Conferido em 26/11/2026.
    $plans = [
        ['name' => 'Essencial', 'price' => '29,90', 'who' => 'Para quem está começando sozinha', 'items' => ['350 clientes e 600 agendamentos por mês', 'Agenda online e lembrete no WhatsApp (300/mês)', 'Anamnese, formulários e financeiro']],
        ['name' => 'Profissional', 'price' => '39,90', 'who' => 'O mais escolhido por autônomas', 'items' => ['Clientes e agendamentos sem limite', 'WhatsApp: 600 mensagens/mês', 'Tudo do Essencial + cobranças recorrentes e pacotes'], 'featured' => true],
        ['name' => 'Crescimento', 'price' => '59,90', 'who' => 'Para quem divide o espaço', 'items' => ['Até 2 pessoas na equipe, já no preço', 'Tudo sem limite: serviços, fichas, formulários', 'WhatsApp: 1.000 mensagens/mês']],
        ['name' => 'Equipe', 'price' => '139,90', 'who' => 'Clínica e studio com equipe', 'items' => ['Até 5 pessoas na equipe, já no preço', 'Turmas e aulas com vagas (pilates, yoga)', 'WhatsApp: 3.000 mensagens/mês']],
    ];
    // Depoimentos REAIS, com autorização da profissional (nunca inventar). Vazio = a seção não aparece.
    // Formato: ['texto' => '...', 'nome' => 'Ana Souza', 'quem' => 'Esteticista em Campinas']
    $testimonials = [];
    $faq = [
        ['q' => 'Dá para receber o sinal ou o pagamento por Pix pelo sistema?', 'a' => 'O dinheiro vai direto para a sua conta, pelo seu Pix ou maquininha, sem passar por nós e sem taxa da Foxy. O Foxy Studio registra o pagamento, mostra quem está devendo e lembra a cliente com uma mensagem gentil.'],
        ['q' => 'Já uso outro sistema ou uma planilha. Vou perder o que tenho?', 'a' => 'Não. A gente faz a mudança para você, sem custo: traz sua agenda, seus clientes e suas fichas. Você não digita nada de novo.'],
        ['q' => 'Não sou boa com tecnologia. É difícil?', 'a' => 'Não é. Funciona no celular e no computador, sem instalar nada, e a raposa (nossa assistente) responde suas dúvidas na hora. Se preferir, montamos sua agenda junto com você numa chamada de 15 minutos.'],
        ['q' => 'O lembrete sai do meu WhatsApp?', 'a' => 'Sim, você conecta o seu número e as confirmações e lembretes saem sozinhos, com o seu nome. Você escolhe o que quer ligar.'],
        ['q' => 'Os dados e as fichas das minhas clientes ficam seguros?', 'a' => 'Cada conta é separada, só você e quem você liberar veem as fichas, temos backup diário e você baixa uma cópia de tudo quando quiser. A assistente de IA não lê anamnese, evolução, fotos nem CPF.'],
        ['q' => 'Preciso de cartão para testar? E se eu quiser cancelar?', 'a' => 'Não precisa de cartão para começar: são 16 dias grátis para testar tudo, e você só assina se fizer sentido. Não tem fidelidade nem multa: cancela quando quiser.'],
    ];
    $foxes = [
        ['id' => 'lud', 'name' => 'Lud', 'jeito' => 'Acolhedora e paciente', 'fala' => 'Vamos juntos: abra a Agenda, clique no atendimento e escolha "Remarcar".'],
        ['id' => 'chico', 'name' => 'Chico', 'jeito' => 'Objetivo e direto', 'fala' => 'Hoje: 6 atendimentos. Primeiro às 9h, com a Ana.'],
        ['id' => 'lobinho', 'name' => 'Lobinho', 'jeito' => 'Animado e leve', 'fala' => 'Bora! 3 clientes estão sumidos há 60 dias — escrevo um convite? 🙂'],
        ['id' => 'ayla', 'name' => 'Ayla', 'jeito' => 'Formal e cuidadosa', 'fala' => 'O valor em aberto é de R$ 320,00, da cliente Carla. Deseja que eu sugira uma mensagem?'],
    ];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Foxy Studio — agenda online, lembrete no WhatsApp e anamnese pelo celular</title>
    <meta name="description" content="Para estética, unhas, terapias e bem-estar: a cliente marca sozinha pelo seu link, recebe lembrete no WhatsApp e chega com a ficha assinada. 16 dias grátis, sem fidelidade.">
    <meta property="og:title" content="Pare de perder cliente por falta — Foxy Studio">
    <meta property="og:description" content="Agenda online, lembrete automático no WhatsApp, anamnese e termo assinados pelo celular e o financeiro do mês numa tela só. 16 dias grátis.">
    <meta property="og:image" content="{{ url('/core/brand/logo.png') }}">
    <link rel="icon" href="/favicon.ico">
    <style>
        :root { --primary: #5b3fd1; --primary-dark: #4527a0; --ink: #1f1b2d; --muted: #6b6880; --night: #221a33; --bg: #f5f5f8; --line: rgba(91, 63, 209, 0.16); --soft: rgba(91, 63, 209, 0.08); }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; font: 16px/1.6 "Segoe UI", Inter, Arial, sans-serif; color: var(--ink); background: #fff; }
        a { color: inherit; }
        .wrap { max-width: 1120px; margin: 0 auto; padding: 0 24px; }
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 13px 22px; border-radius: 12px; background: var(--primary); color: #fff; text-decoration: none; font-weight: 600; border: 1px solid var(--primary); }
        .btn:hover { background: var(--primary-dark); }
        .btn.ghost { background: transparent; color: var(--primary-dark); border-color: var(--line); }
        .btn.ghost:hover { background: var(--soft); }
        .btn.light { background: #fff; color: var(--night); border-color: #fff; }
        .eyebrow { text-transform: uppercase; letter-spacing: 0.18em; font-size: 12px; font-weight: 700; color: var(--primary); }
        h1, h2, h3 { line-height: 1.15; margin: 0 0 12px; }
        h1 { font-size: clamp(34px, 5vw, 56px); letter-spacing: -0.02em; }
        h2 { font-size: clamp(26px, 3.4vw, 38px); letter-spacing: -0.01em; }
        h3 { font-size: 20px; }
        p { margin: 0 0 12px; }
        .muted { color: var(--muted); }

        header.top { position: sticky; top: 0; z-index: 10; background: rgba(255, 255, 255, 0.92); backdrop-filter: blur(8px); border-bottom: 1px solid var(--line); }
        header.top .wrap { display: flex; align-items: center; gap: 24px; height: 68px; }
        .brand { display: flex; align-items: center; gap: 10px; text-decoration: none; font-family: Georgia, Cambria, serif; letter-spacing: 0.22em; font-size: 20px; font-weight: 600; color: var(--night); }
        .brand img { width: 38px; height: 38px; }
        nav.links { display: flex; gap: 22px; margin-left: auto; font-size: 15px; }
        nav.links a { text-decoration: none; color: var(--muted); }
        nav.links a:hover { color: var(--ink); }
        .top-cta { display: flex; gap: 10px; }
        .top-cta .btn { padding: 9px 16px; font-size: 14px; }
        @media (max-width: 860px) { nav.links { display: none; } .top-cta { margin-left: auto; } .top-cta .ghost { display: none; } }

        .hero { background: radial-gradient(1200px 500px at 80% -10%, rgba(139, 108, 245, 0.18), transparent), linear-gradient(180deg, #fbfaff, #fff); padding: 72px 0 56px; }
        .hero .wrap { display: grid; grid-template-columns: 1.15fr 0.85fr; gap: 40px; align-items: center; }
        .hero p.lead { font-size: 19px; color: var(--muted); max-width: 560px; }
        .hero .ctas { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 22px; }
        .hero .note { margin-top: 14px; font-size: 14px; color: var(--muted); }
        .hero-art { position: relative; aspect-ratio: 1; max-width: 420px; justify-self: center; width: 100%; }
        .hero-art .logo { position: absolute; inset: 12%; width: 76%; filter: drop-shadow(0 24px 40px rgba(34, 26, 51, 0.25)); }
        .hero-art .fox { position: absolute; width: 26%; border-radius: 50%; background: #fff; box-shadow: 0 12px 30px rgba(34, 26, 51, 0.18); }
        @media (max-width: 860px) { .hero .wrap { grid-template-columns: 1fr; } .hero-art { max-width: 300px; } }

        section { padding: 72px 0; }
        section.alt { background: var(--bg); }
        .head { max-width: 720px; margin-bottom: 36px; }
        .grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        .grid4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; }
        .grid2 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }
        @media (max-width: 960px) { .grid3, .grid4 { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 620px) { .grid3, .grid4, .grid2 { grid-template-columns: 1fr; } }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 20px; padding: 26px; display: flex; flex-direction: column; gap: 10px; }
        .card ul { margin: 4px 0 8px; padding-left: 20px; color: var(--muted); }
        .card ul li { margin: 3px 0; }
        .card .actions { margin-top: auto; display: flex; gap: 10px; flex-wrap: wrap; padding-top: 8px; }
        .tag { align-self: flex-start; font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 999px; background: var(--soft); color: var(--primary-dark); }
        .tag.soon { background: #fff7ed; color: #9a3412; }
        .product-icon { width: 48px; height: 48px; border-radius: 14px; background: var(--soft); display: grid; place-items: center; font-size: 24px; }

        .fox-card { text-align: center; align-items: center; }
        .fox-card img { width: 120px; height: 120px; }
        .fox-card .fala { font-size: 14px; background: var(--bg); border-radius: 14px; padding: 10px 12px; color: var(--ink); }

        .feature { display: flex; gap: 14px; align-items: flex-start; }
        .feature .ic { flex: 0 0 auto; width: 40px; height: 40px; border-radius: 12px; background: var(--soft); display: grid; place-items: center; font-size: 20px; }
        .feature h3 { font-size: 17px; margin-bottom: 4px; }
        .feature p { color: var(--muted); font-size: 15px; margin: 0; }

        .band { background: var(--night); color: #fff; border-radius: 28px; padding: 48px; display: grid; grid-template-columns: 1fr auto; gap: 24px; align-items: center; }
        .band p { color: rgba(255, 255, 255, 0.75); }
        @media (max-width: 760px) { .band { grid-template-columns: 1fr; padding: 32px; } }

        .calc { display: grid; grid-template-columns: 1fr 1.2fr; gap: 28px; align-items: center; }
        .calc-fields { display: grid; gap: 16px; }
        .calc-fields label { display: grid; gap: 6px; font-weight: 600; font-size: 15px; }
        .calc-fields input { font: inherit; font-size: 20px; padding: 10px 14px; border: 1px solid var(--line); border-radius: 12px; width: 100%; }
        .calc-fields input:focus { outline: 2px solid var(--primary); border-color: var(--primary); }
        .calc-result { background: var(--bg); border-radius: 16px; padding: 22px; }
        .calc-big { font-size: clamp(34px, 5vw, 48px); font-weight: 800; color: #b42318; line-height: 1.1; margin: 4px 0; }
        .calc-big small { font-size: 16px; font-weight: 500; color: var(--muted); }
        @media (max-width: 760px) { .calc { grid-template-columns: 1fr; } }
        ul.checks { list-style: none; padding: 0; margin: 4px 0 0; }
        ul.checks li { padding: 8px 0 8px 30px; position: relative; border-bottom: 1px solid var(--line); color: var(--ink); }
        ul.checks li:last-child { border-bottom: 0; }
        .before ul.checks li::before { content: "✕"; position: absolute; left: 4px; color: #b42318; font-weight: 700; }
        .after { border: 2px solid var(--primary); }
        .after ul.checks li::before { content: "✓"; position: absolute; left: 4px; color: #15803d; font-weight: 700; }
        .step { position: relative; }
        .step-n { width: 36px; height: 36px; border-radius: 50%; background: var(--primary); color: #fff; display: grid; place-items: center; font-weight: 800; }
        .step img { width: 100%; height: 260px; object-fit: cover; object-position: top; border-radius: 12px; border: 1px solid var(--line); margin-top: auto; }

        footer { border-top: 1px solid var(--line); padding: 36px 0; color: var(--muted); font-size: 14px; }
        footer .wrap { display: flex; flex-wrap: wrap; gap: 18px; justify-content: space-between; align-items: center; }
        footer nav { display: flex; gap: 18px; flex-wrap: wrap; }
        footer a { text-decoration: none; }
        footer a:hover { color: var(--ink); }
    </style>
</head>
<body>
    <header class="top">
        <div class="wrap">
            <a class="brand" href="/"><img src="/core/brand/logo.png" alt="">FOXY</a>
            <nav class="links" aria-label="Seções">
                <a href="#como-funciona">Como funciona</a>
                <a href="#para-voce">Para você</a>
                <a href="#precos">Preços</a>
                <a href="#duvidas">Dúvidas</a>
                <a href="#raposa">A raposa</a>
                <a href="#seguranca">Segurança</a>
            </nav>
            <div class="top-cta">
                <a class="btn ghost" href="{{ $studio }}/entrar">Entrar</a>
                <a class="btn" href="{{ $studio }}/cadastro">Começar grátis</a>
            </div>
        </div>
    </header>

    <main>
        <section class="hero">
            <div class="wrap">
                <div>
                    <div class="eyebrow">Foxy Studio · para estética, beleza, terapias e bem-estar</div>
                    <h1>Pare de perder cliente por falta e de responder “tem horário?” o dia inteiro.</h1>
                    <p class="lead">A cliente marca sozinha pelo seu link, recebe o lembrete no WhatsApp na véspera e chega com a ficha preenchida e assinada. Você só atende.</p>
                    <div class="ctas">
                        <a class="btn" href="{{ $studio }}/cadastro">Testar 16 dias grátis</a>
                        <a class="btn ghost" href="#conta">Quanto eu perco com faltas?</a>
                    </div>
                    <p class="note">Sem fidelidade e sem multa. Já usa outro sistema? A gente traz seus dados para você. A Foxy cuida do resto.</p>
                </div>
                <div class="hero-art" aria-hidden="true">
                    <img class="logo" src="/core/brand/logo.png" alt="">
                    <img class="fox" src="/core/assistants/facetas/lud.svg" alt="" style="left:-4%; top:6%;">
                    <img class="fox" src="/core/assistants/facetas/chico.svg" alt="" style="right:-4%; top:2%;">
                    <img class="fox" src="/core/assistants/facetas/ayla.svg" alt="" style="left:2%; bottom:0;">
                    <img class="fox" src="/core/assistants/facetas/lobinho.svg" alt="" style="right:0; bottom:4%;">
                </div>
            </div>
        </section>

        <section id="conta" class="alt">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">Faça a conta</div>
                    <h2>Quanto as faltas custam para você?</h2>
                    <p class="muted">A maioria das faltas é esquecimento, não descaso. Coloque os seus números e veja.</p>
                </div>
                <div class="calc card">
                    <div class="calc-fields">
                        <label>Valor médio do seu atendimento (R$)
                            <input type="number" id="calc-valor" min="0" step="5" value="120" inputmode="decimal">
                        </label>
                        <label>Faltas por semana
                            <input type="number" id="calc-faltas" min="0" step="1" value="1" inputmode="numeric">
                        </label>
                    </div>
                    <div class="calc-result" aria-live="polite">
                        <div class="muted">Você deixa de receber cerca de</div>
                        <div class="calc-big"><span id="calc-mes">R$ 480</span><small>/mês</small></div>
                        <div class="muted"><span id="calc-ano">R$ 5.760</span> por ano.</div>
                        <p style="margin:12px 0 0;">Se o lembrete no WhatsApp evitar <strong>só metade</strong> dessas faltas, você recupera <strong id="calc-metade">R$ 240</strong> por mês. O plano Profissional custa <strong>R$ 39,90</strong>.</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="antes-depois">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">A sua semana</div>
                    <h2>Antes e depois do Foxy Studio</h2>
                </div>
                <div class="grid2">
                    <div class="card before">
                        <h3>😩 Hoje</h3>
                        <ul class="checks">
                            <li>Responde “tem horário?” no WhatsApp entre um atendimento e outro, até no domingo</li>
                            <li>A cliente esquece, falta, e o horário fica vazio</li>
                            <li>Ficha de papel que molha, some e ninguém entende a letra</li>
                            <li>Não sabe de cabeça quanto entrou no mês nem quem está devendo</li>
                            <li>Cliente que não volta e você nem percebe</li>
                        </ul>
                    </div>
                    <div class="card after">
                        <h3>😌 Com o Foxy Studio</h3>
                        <ul class="checks">
                            <li>A cliente vê os horários livres no seu link e marca sozinha, a qualquer hora</li>
                            <li>Confirmação e lembrete saem sozinhos no WhatsApp na véspera</li>
                            <li>Anamnese e termo respondidos e assinados pelo celular, antes de ela chegar</li>
                            <li>Quanto entrou no dia e no mês, e quem ainda está devendo, numa tela só</li>
                            <li>Terminou o atendimento, já marca o retorno em um clique</li>
                        </ul>
                    </div>
                </div>
            </div>
        </section>

        <section id="como-funciona" class="alt">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">Como funciona</div>
                    <h2>Em 3 passos, sem instalar nada</h2>
                </div>
                <div class="grid3">
                    <article class="card step">
                        <span class="step-n">1</span>
                        <h3>Você coloca o link na bio</h3>
                        <p class="muted">Seu site profissional com o botão de agendar, no Instagram e no WhatsApp.</p>
                        <img src="{{ $studio }}/landing-meusite-shot.webp" alt="Página de agendamento de uma profissional" loading="lazy">
                    </article>
                    <article class="card step">
                        <span class="step-n">2</span>
                        <h3>A cliente marca e preenche</h3>
                        <p class="muted">Escolhe o horário, responde a ficha e assina o termo pelo celular.</p>
                        <img src="{{ $studio }}/landing-contrato-shot.webp" alt="Termo assinado pelo celular da cliente" loading="lazy">
                    </article>
                    <article class="card step">
                        <span class="step-n">3</span>
                        <h3>Você atende com tudo pronto</h3>
                        <p class="muted">O lembrete já foi, a ficha está aberta no atendimento e o pagamento fica registrado.</p>
                        <img src="{{ $studio }}/landing-agenda-shot.webp" alt="Agenda do Foxy Studio" loading="lazy">
                    </article>
                </div>
                <div style="margin-top:28px; text-align:center;">
                    <a class="btn" href="{{ $studio }}/cadastro">Testar 16 dias grátis</a>
                </div>
            </div>
        </section>

        <section id="para-voce">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">Para você</div>
                    <h2>Feito para o seu tipo de atendimento</h2>
                    <p class="muted">A cliente responde a ficha pelo link, já marca o horário e recebe o lembrete no WhatsApp. Quando ela chega, a ficha está aberta no atendimento.</p>
                </div>
                <div class="grid3">
                    <article class="card">
                        <div class="product-icon">✨</div>
                        <h3>Estética</h3>
                        <ul>
                            <li>Anamnese e termo de consentimento com assinatura, pelo celular da cliente</li>
                            <li>Fotos de antes e depois e evolução de cada sessão</li>
                            <li>Pacotes de sessões, orçamento e intervalo de preparo entre atendimentos</li>
                        </ul>
                    </article>
                    <article class="card">
                        <div class="product-icon">💅</div>
                        <h3>Unhas e beleza</h3>
                        <ul>
                            <li>Link de agendar no Instagram e no WhatsApp, com os horários livres à vista</li>
                            <li>Lembrete e confirmação automáticos: menos falta e menos mensagem para responder</li>
                            <li>Quanto entrou no dia e no mês, e quem ainda está devendo</li>
                        </ul>
                    </article>
                    <article class="card">
                        <div class="product-icon">🌿</div>
                        <h3>Terapias, pilates e yoga</h3>
                        <ul>
                            <li>Ficha de evolução e diário de cada sessão, só para quem você liberar</li>
                            <li>Turmas e aulas com vagas, que a aluna marca sozinha</li>
                            <li>Formulário de acolhimento antes da primeira sessão, já ligado ao atendimento</li>
                        </ul>
                    </article>
                </div>
            </div>
        </section>

        @if (count($testimonials))
            <section id="depoimentos">
                <div class="wrap">
                    <div class="head">
                        <div class="eyebrow">Quem já usa</div>
                        <h2>O que dizem as profissionais</h2>
                    </div>
                    <div class="grid3">
                        @foreach ($testimonials as $t)
                            <figure class="card" style="margin:0;">
                                <blockquote style="margin:0;">“{{ $t['texto'] }}”</blockquote>
                                <figcaption class="muted" style="font-size:14px;"><strong>{{ $t['nome'] }}</strong> · {{ $t['quem'] }}</figcaption>
                            </figure>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        <section id="precos" class="alt">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">Preços</div>
                    <h2>Preço claro, sem surpresa</h2>
                    <p class="muted">16 dias grátis para testar tudo. Sem fidelidade e sem multa para cancelar. A equipe já vem no plano: não cobramos por profissional até o limite de cada um.</p>
                </div>
                @if ($founderCode)
                    <div class="card" style="border:2px solid var(--primary); margin-bottom:20px; display:flex; gap:16px; align-items:center; flex-wrap:wrap; justify-content:space-between;">
                        <div>
                            <span class="tag">Parceira Fundadora</span>
                            <h3 style="margin:8px 0 4px;">As primeiras 20 assinantes pagam o Profissional por R$ 29,90 por mês, para sempre</h3>
                            <p class="muted" style="margin:0;">Use o código <strong>{{ $founderCode }}</strong> ao assinar. Em troca, só pedimos sua opinião: uma conversa rápida por mês para o Foxy Studio ficar do seu jeito.</p>
                        </div>
                        <a class="btn" href="{{ $studio }}/cadastro">Quero ser Fundadora</a>
                    </div>
                @endif
                <div class="grid4">
                    @foreach ($plans as $plan)
                        <article class="card" @if (! empty($plan['featured'])) style="border:2px solid var(--primary);" @endif>
                            @if (! empty($plan['featured']))<span class="tag">Mais escolhido</span>@endif
                            <h3 style="margin:6px 0 0;">{{ $plan['name'] }}</h3>
                            <div class="muted" style="font-size:14px;">{{ $plan['who'] }}</div>
                            <div style="font-size:30px; font-weight:800; margin:10px 0;">R$ {{ $plan['price'] }}<span class="muted" style="font-size:14px; font-weight:500;">/mês</span></div>
                            <ul>
                                @foreach ($plan['items'] as $item)<li>{{ $item }}</li>@endforeach
                            </ul>
                            <div class="actions"><a class="btn {{ empty($plan['featured']) ? 'ghost' : '' }}" href="{{ $studio }}/cadastro">Testar grátis</a></div>
                        </article>
                    @endforeach
                </div>
                <p class="muted" style="margin-top:14px; font-size:14px;">Também temos o <strong>Entrada</strong> (R$ 12,90, para começar bem pequeno) e o <strong>Clínica</strong> (R$ 239,90, até 12 pessoas na equipe). Todos com a raposa, a assistente de IA da Foxy.</p>

                <div class="card" style="margin-top:20px; display:flex; gap:16px; align-items:center; flex-wrap:wrap;">
                    <div class="product-icon" style="margin:0;">🚚</div>
                    <div style="flex:1; min-width:240px;">
                        <h3 style="margin:0 0 4px;">Já usa outro sistema? A gente faz a mudança para você</h3>
                        <p class="muted" style="margin:0;">Trazemos sua agenda, seus clientes e suas fichas da planilha ou do sistema antigo, sem custo. Você não perde nada e não precisa digitar de novo.</p>
                    </div>
                    <a class="btn ghost" href="{{ $studio }}/cadastro">Começar e pedir a mudança</a>
                </div>
            </div>
        </section>

        <section id="duvidas">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">Dúvidas</div>
                    <h2>Perguntas que todo mundo faz antes de começar</h2>
                </div>
                <div class="grid2">
                    @foreach ($faq as $item)
                        <div class="card">
                            <h3 style="font-size:17px; margin:0;">{{ $item['q'] }}</h3>
                            <p class="muted" style="margin:0;">{{ $item['a'] }}</p>
                        </div>
                    @endforeach
                </div>
                <div style="margin-top:28px;">
                    <a class="btn" href="{{ $studio }}/cadastro">Testar 16 dias grátis</a>
                </div>
            </div>
        </section>

        <section id="raposa" class="alt">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">Foxy AI</div>
                    <h2>Escolha a sua raposa</h2>
                    <p class="muted">Quatro jeitos de conversar, a mesma precisão. Cada pessoa da equipe escolhe a sua, dá um nome se quiser e escolhe o estilo do desenho. Elas nascem da mesma geometria do logo da Foxy.</p>
                </div>
                <div class="grid4">
                    @foreach ($foxes as $fox)
                        <div class="card fox-card">
                            <img src="/core/assistants/facetas/{{ $fox['id'] }}.svg" alt="Raposa {{ $fox['name'] }}" loading="lazy">
                            <h3 style="margin:0;">{{ $fox['name'] }}</h3>
                            <div class="muted" style="font-size:14px;">{{ $fox['jeito'] }}</div>
                            <div class="fala">“{{ $fox['fala'] }}”</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <section id="porque">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">Por que a Foxy</div>
                    <h2>Feita para o dia a dia de quem atende</h2>
                </div>
                <div class="grid2">
                    <div class="feature"><div class="ic">🎯</div><div><h3>Pensada para saúde, beleza e bem-estar</h3><p>Anamnese, evolução, pacotes, retorno, antes e depois: o vocabulário e as telas do seu negócio, sem adaptar sistema genérico.</p></div></div>
                    <div class="feature"><div class="ic">💬</div><div><h3>WhatsApp que trabalha por você</h3><p>Confirmação, lembrete, aniversário e cobrança gentil saem sozinhos — você escolhe o que liga.</p></div></div>
                    <div class="feature"><div class="ic">🔗</div><div><h3>Tudo conectado</h3><p>Do primeiro contato pelo seu site ao histórico financeiro: o agendamento vira atendimento, o atendimento vira cobrança, a cobrança vira relatório.</p></div></div>
                    <div class="feature"><div class="ic">🦊</div><div><h3>IA com responsabilidade</h3><p>A raposa consulta só o que cada pessoa já pode ver e nunca muda nada sozinha. Você no controle, sempre.</p></div></div>
                    <div class="feature"><div class="ic">📱</div><div><h3>No computador e no celular</h3><p>Funciona no navegador e vai para a tela do celular como um app, sem instalar nada.</p></div></div>
                    <div class="feature"><div class="ic">🤝</div><div><h3>Gente de verdade no suporte</h3><p>Dúvida que a raposa não resolve vai para a nossa equipe, pelo chat de suporte dentro do sistema.</p></div></div>
                </div>
            </div>
        </section>

        <section id="seguranca" class="alt">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">Segurança e LGPD</div>
                    <h2>Os dados dos seus clientes são seus</h2>
                </div>
                <div class="grid3">
                    <div class="card"><h3>🔒 Cada conta isolada</h3><p class="muted">Seus dados ficam separados dos de qualquer outra conta, e cada pessoa da equipe vê só o que você liberar.</p></div>
                    <div class="card"><h3>🩺 Saúde protegida</h3><p class="muted">A raposa não lê fichas de anamnese, evolução, fotos nem CPF. Conversas com a IA são apagadas automaticamente.</p></div>
                    <div class="card"><h3>📦 Seus dados, quando quiser</h3><p class="muted">Cópia completa dos seus dados a qualquer momento, com backups diários e exclusão quando pedir.</p></div>
                </div>
            </div>
        </section>

        <section id="produtos">
            <div class="wrap">
                <div class="head">
                    <div class="eyebrow">Produtos</div>
                    <h2>Um ecossistema, cada produto no seu papel</h2>
                    <p class="muted">Comece pelo que você precisa hoje. Os produtos da Foxy conversam entre si, com a mesma conta e o mesmo cuidado com os seus dados.</p>
                </div>
                <div class="grid2">
                    <article class="card">
                        <div class="product-icon">📅</div>
                        <span class="tag">Disponível</span>
                        <h3>Foxy Studio</h3>
                        <p class="muted">A gestão completa de quem atende com hora marcada.</p>
                        <ul>
                            <li>Agenda online com confirmação e lembrete no WhatsApp</li>
                            <li>Ficha do cliente, anamnese e contrato com assinatura</li>
                            <li>Financeiro, cobranças, orçamentos e estoque</li>
                            <li>Equipe com permissões e site profissional</li>
                        </ul>
                        <div class="actions">
                            <a class="btn" href="{{ $studio }}/cadastro">Testar grátis</a>
                            <a class="btn ghost" href="{{ $studio }}/">Conhecer</a>
                        </div>
                    </article>
                    <article class="card">
                        <div class="product-icon">🦊</div>
                        <span class="tag">Dentro do Foxy Studio</span>
                        <h3>Foxy AI</h3>
                        <p class="muted">A raposa: uma assistente que entende o sistema e os seus números.</p>
                        <ul>
                            <li>Tira dúvidas de uso e explica erros na hora</li>
                            <li>"Quem me deve?", "Quem eu atendo hoje?", "Como foi meu mês?"</li>
                            <li>Escreve lembretes e mensagens para você revisar e enviar</li>
                            <li>Só lê e sugere: quem decide e envia é você</li>
                        </ul>
                        <div class="actions">
                            <a class="btn ghost" href="#raposa">Conhecer as raposas</a>
                        </div>
                    </article>
                </div>
                <p class="muted" style="margin-top:14px; font-size:14px;">Estamos construindo o <strong>Foxy Commerce</strong>, para vender produtos e pacotes. Quem já usa o Foxy Studio fica sabendo primeiro.</p>
            </div>
        </section>

        <section>
            <div class="wrap">
                <div class="band">
                    <div>
                        <h2 style="color:#fff;">Comece hoje pelo Foxy Studio</h2>
                        <p>Crie sua conta em minutos, traga seus clientes de planilha ou de outro sistema e veja a raposa trabalhando com você.</p>
                    </div>
                    <div style="display:flex; gap:12px; flex-wrap:wrap;">
                        <a class="btn light" href="{{ $studio }}/cadastro">Começar grátis</a>
                        <a class="btn ghost" style="color:#fff; border-color:rgba(255,255,255,0.3);" href="{{ $studio }}/entrar">Já tenho conta</a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer>
        <div class="wrap">
            <div>© {{ now()->year }} Foxy · tecnologia para quem cuida de gente</div>
            <nav aria-label="Rodapé">
                <a href="{{ $studio }}/">Foxy Studio</a>
                <a href="#raposa">Foxy AI</a>
                <a href="{{ $studio }}/privacidade">Privacidade</a>
                <a href="{{ $studio }}/entrar">Entrar</a>
            </nav>
        </div>
    </footer>
    <script>
        (function () {
            var valor = document.getElementById('calc-valor'), faltas = document.getElementById('calc-faltas');
            if (!valor || !faltas) return;
            var brl = function (n) { return 'R$ ' + Math.round(n).toLocaleString('pt-BR'); };
            var conta = function () {
                var v = Math.max(0, parseFloat(valor.value) || 0), f = Math.max(0, parseFloat(faltas.value) || 0);
                var mes = v * f * 4;
                document.getElementById('calc-mes').textContent = brl(mes);
                document.getElementById('calc-ano').textContent = brl(mes * 12);
                document.getElementById('calc-metade').textContent = brl(mes / 2);
            };
            valor.addEventListener('input', conta);
            faltas.addEventListener('input', conta);
            conta();
        })();
    </script>
</body>
</html>
