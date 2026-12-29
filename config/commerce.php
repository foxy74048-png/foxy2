<?php

use App\Commerce\Channels\MercadoLivre\MercadoLivreConnector;
use App\Commerce\Channels\Shopee\ShopeeConnector;

/*
| Foxy Commerce (docs/03 e docs/09). Endereço em config/foxy.php (hosts.commerce).
*/
return [

    // Cadastro aberto ao público. Fica fechado até o lançamento; convites de equipe funcionam sempre.
    'signup_open' => (bool) env('FOXY_COMMERCE_SIGNUP_OPEN', false),

    'trial_days' => 14,

    // Onde ficam as fotos de produto: "public" (servidor, exige storage:link) ou "s3" quando o bucket existir (F4).
    'images_disk' => env('COMMERCE_IMAGES_DISK', 'public'),

    /*
    | Planos (docs/09, fatia 2). PREÇOS E LIMITES PROVISÓRIOS até a decisão D-C4 — mudar aqui e no Stripe.
    | stripe_price = id do preço mensal no Stripe (price_...). Limite null = sem limite.
    | No teste grátis valem os limites de "trial_limits".
    */
    'plans' => [
        // Loja de bairro que vende só pelo Commerce da Cidade, pela loja própria e no balcão (sem marketplace).
        'cidade' => [
            'name' => 'Loja da Cidade', 'price_cents' => 3990,
            'stripe_price' => env('COMMERCE_STRIPE_PRICE_CIDADE'),
            'limits' => ['users' => 2, 'products' => 250, 'channels' => 0],
        ],
        'inicial' => [
            'name' => 'Inicial', 'price_cents' => 7900,
            'stripe_price' => env('COMMERCE_STRIPE_PRICE_INICIAL'),
            'limits' => ['users' => 2, 'products' => 300, 'channels' => 1],
        ],
        'profissional' => [
            'name' => 'Profissional', 'price_cents' => 14900,
            'stripe_price' => env('COMMERCE_STRIPE_PRICE_PROFISSIONAL'),
            'limits' => ['users' => 5, 'products' => 2000, 'channels' => 3],
        ],
        'completo' => [
            'name' => 'Completo', 'price_cents' => 24900,
            'stripe_price' => env('COMMERCE_STRIPE_PRICE_COMPLETO'),
            'limits' => ['users' => 15, 'products' => null, 'channels' => null],
        ],
    ],

    /*
    | Pacote de produtos extras: soma em qualquer plano com limite de produtos, sem trocar de plano. Preço por mês e por
    | pacote; no Stripe é um preço mensal separado, com quantidade.
    */
    'product_pack' => ['products' => 150, 'price_cents' => 999, 'stripe_price' => env('COMMERCE_STRIPE_PRICE_PRODUCT_PACK'), 'max' => 20],

    'trial_limits' => ['users' => 5, 'products' => 2000, 'channels' => 3],

    'invitation_days' => 7,

    /*
    | Limite de receita bruta do MEI por ano-calendário e por mês (quem abre no meio do ano). 2027 e 2028: LC 238/2026,
    | arts. 2º e 10. Ano sem linha usa o mais próximo.
    */
    'mei_limits' => [
        2026 => ['year' => 8100000, 'month' => 675000],
        2027 => ['year' => 11000000, 'month' => 916667],
        2028 => ['year' => 14000000, 'month' => 1166667],
    ],

    /*
    | Commerce da Cidade: segmentos das lojas e WhatsApp da Foxy para o lojista pedir para entrar enquanto o
    | cadastro está fechado (vazio = a página diz que a entrada é por convite).
    */
    'segments' => [
        'moda' => 'Moda', 'calcados' => 'Calçados e acessórios', 'infantil' => 'Infantil', 'beleza' => 'Beleza e perfumaria',
        'casa' => 'Casa e decoração', 'moveis' => 'Móveis e eletrodomésticos', 'ferramentas' => 'Material de construção', 'eletronicos' => 'Eletrônicos e celulares',
        'autopecas' => 'Autopeças e acessórios', 'mercado' => 'Mercado e mercearia', 'agro' => 'Agropecuária e jardim', 'pet' => 'Pet', 'presentes' => 'Presentes e papelaria',
        'livros' => 'Livros e material escolar', 'otica' => 'Ótica e relojoaria', 'esportes' => 'Esportes', 'outros' => 'Outros',
    ],

    /*
    | Palavras da busca por segmento, sem acento e no singular. terms = a palavra vale para a loja toda ("sapato" mostra
    | a loja de calçados). may_have = se nenhum produto tiver a palavra, sugere perguntar a essas lojas.
    */
    'segment_words' => [
        'moda' => ['terms' => 'roupa moda vestuario', 'may_have' => 'vestido blusa camisa camiseta calca saia short bermuda jaqueta casaco moletom pijama lingerie cueca meia'],
        'calcados' => ['terms' => 'sapato calcado', 'may_have' => 'tenis sandalia bota chinelo sapatilha salto cinto bolsa mochila carteira'],
        'infantil' => ['terms' => 'infantil crianca bebe', 'may_have' => 'brinquedo boneca carrinho body mamadeira fralda jogo'],
        'beleza' => ['terms' => 'beleza perfumaria cosmetico', 'may_have' => 'perfume maquiagem batom shampoo creme hidratante esmalte sabonete'],
        'casa' => ['terms' => 'decoracao utilidade', 'may_have' => 'vaso tapete cortina almofada panela copo prato toalha lencol manta luminaria abajur'],
        'moveis' => ['terms' => 'movel eletrodomestico', 'may_have' => 'sofa cama colchao mesa cadeira armario guarda geladeira fogao micro ventilador estante'],
        'ferramentas' => ['terms' => 'material construcao ferramenta ferragem obra reforma', 'may_have' => 'cimento areia tijolo telha piso azulejo argamassa tinta pincel rolo cano tubo torneira registro fio cabo tomada lampada disjuntor parafuso prego broca furadeira martelo trena porta janela'],
        'eletronicos' => ['terms' => 'eletronico celular informatica', 'may_have' => 'carregador fone capinha pelicula cabo mouse teclado notebook televisao caixa'],
        'autopecas' => ['terms' => 'autopeca automotivo', 'may_have' => 'pneu bateria oleo filtro pastilha farol lampada palheta retrovisor capacete'],
        'mercado' => ['terms' => 'mercado mercearia alimento', 'may_have' => 'arroz feijao cafe acucar leite queijo doce bebida agua sabao detergente limpeza'],
        'agro' => ['terms' => 'agropecuaria jardim jardinagem', 'may_have' => 'racao adubo semente muda vaso terra mangueira enxada veneno planta'],
        'pet' => ['terms' => 'pet cachorro gato', 'may_have' => 'racao coleira casinha areia brinquedo petisco comedouro'],
        'presentes' => ['terms' => 'presente papelaria', 'may_have' => 'caderno caneta embalagem cartao laco vela caixa'],
        'livros' => ['terms' => 'livro escolar livraria material', 'may_have' => 'caderno lapis caneta mochila estojo dicionario'],
        'otica' => ['terms' => 'otica relojoaria', 'may_have' => 'oculos lente relogio pulseira armacao'],
        'esportes' => ['terms' => 'esporte fitness', 'may_have' => 'bola chuteira bicicleta halter tenis raquete barraca luva'],
        'outros' => ['terms' => '', 'may_have' => ''],
    ],
    // Cidades em preparação: mostram "em breve" até a primeira loja entrar no ar.
    'cities_opening' => ['pocos-de-caldas-mg' => 'Poços de Caldas - MG'],
    'contact_whatsapp' => env('FOXY_COMMERCE_CONTACT_WHATSAPP'),

    // Lembretes de cobrança pelo WhatsApp da loja: pausa entre uma mensagem e outra (segundos), para o número não ser bloqueado.
    'whatsapp_pause_seconds' => [6, 10],

    // Plano de perguntas da raposa (Foxy AI) de cada loja. Ver config/foxy.php (ai.plans).
    'ai_plan' => env('COMMERCE_AI_PLAN', 'ia-250'),

    /*
    | Marketplaces (docs/09, seção 6). connector = classe que implementa ChannelConnector; null = "em breve".
    | title_max = tamanho máximo do título do anúncio no canal.
    */
    'channels' => [
        'mercadolivre' => ['label' => 'Mercado Livre', 'connector' => env('MERCADOLIVRE_CLIENT_ID') ? MercadoLivreConnector::class : null, 'title_max' => 60],
        'shopee' => ['label' => 'Shopee', 'connector' => env('SHOPEE_PARTNER_ID') ? ShopeeConnector::class : null, 'title_max' => 120],
        'magalu' => ['label' => 'Magalu', 'connector' => null, 'title_max' => 150],
        'shein' => ['label' => 'Shein', 'connector' => null, 'title_max' => 150],
    ],

    /*
    | Papéis fixos (docs/09, F1). O dono pode tudo; os outros, só o que está na lista.
    */
    'roles' => [
        'owner' => ['label' => 'Dono(a)', 'permissions' => ['*']],
        'manager' => ['label' => 'Gerente', 'permissions' => [
            'commerce.team.view', 'commerce.store.manage', 'commerce.catalog.view', 'commerce.catalog.manage', 'commerce.stock.view', 'commerce.stock.adjust',
            'commerce.orders.manage', 'commerce.orders.cancel', 'commerce.channels.manage', 'commerce.reports.view', 'commerce.finance.manage',
        ]],
        'attendant' => ['label' => 'Atendente', 'permissions' => [
            'commerce.catalog.view', 'commerce.stock.view', 'commerce.orders.manage',
        ]],
    ],

    // Endereços que não podem virar nome de loja (a loja própria fica em ecommerce.foxy.net.br/{slug}).
    'reserved_slugs' => [
        'app', 'entrar', 'sair', 'cadastro', 'senha', 'convite', 'verificar-email', 'webhooks', 'stripe', 'api',
        'admin', 'console', 'core', 'up', 'loja', 'lojas', 'ajuda', 'suporte', 'termos', 'privacidade', 'foxy', 'cidade', 'cidades', 'commerce-da-cidade',
    ],
];
