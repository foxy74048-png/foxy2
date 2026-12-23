<x-storefront::city-layout title="Sua loja não precisa fechar — Commerce da Cidade" description="Venda pela internet para a sua própria cidade, com ou sem ponto físico. Sem comissão por venda.">
    <h1>O movimento caiu por causa da internet? Sua loja pode vender por ela também.</h1>
    <p style="max-width:680px;">No Commerce da Cidade, as lojas daqui aparecem juntas num catálogo só. A pessoa procura, encontra na sua loja e recebe em casa, sem esperar dias por uma encomenda de longe.</p>

    <h2>O que você tem e o site grande não tem</h2>
    <div class="stores">
        <div class="card"><strong>Chega no mesmo dia</strong><div class="muted">Você diz até que horas aceita pedido, e a loja aparece no filtro "Entrega hoje".</div></div>
        <div class="card"><strong>Atendimento de gente</strong><div class="muted">O cliente fala com você no WhatsApp, tira dúvida e combina a troca aqui perto.</div></div>
        <div class="card"><strong>O dinheiro é seu</strong><div class="muted">O pagamento vai direto para a sua conta. A mensalidade é fixa, sem comissão por venda.</div></div>
    </div>

    <h2>Vai fechar o ponto, ou já fechou?</h2>
    <div class="card" style="max-width:680px;">Dá para continuar atendendo seus clientes só pela internet. Marque "só online" e a loja aparece assim no catálogo. O nome, o CNPJ ou CPF e o endereço de quem vende continuam no rodapé da sua loja, porque a lei exige. Você guarda os produtos onde puder e entrega na cidade.</div>

    <h2>Como entrar</h2>
    <ol style="max-width:680px;">
        <li>Cadastre os produtos com foto, preço e quantidade.</li>
        <li>Escolha: pedido pelo WhatsApp, ou carrinho com Pix.</li>
        <li>Em Loja própria, preencha quem vende e marque "Aparecer no Commerce da Cidade". A Foxy confere os dados e libera.</li>
        <li>Mande o link para os clientes que você já tem.</li>
    </ol>

    @if (config('commerce.signup_open'))
        <a class="btn" href="{{ route('commerce.signup') }}">Criar minha loja ({{ config('commerce.trial_days') }} dias grátis)</a>
    @elseif ($contact !== '')
        <a class="btn" href="https://wa.me/{{ strlen($contact) <= 11 ? '55'.$contact : $contact }}?text={{ rawurlencode('Olá! Tenho uma loja e quero participar do Commerce da Cidade.') }}" target="_blank" rel="noopener">Quero participar</a>
    @else
        <p class="muted">Nesta fase, a entrada das lojas é por convite.</p>
    @endif
</x-storefront::city-layout>
