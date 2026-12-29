<x-storefront::city-layout title="Privacidade — Commerce da Cidade" description="Quais dados o Commerce da Cidade usa, para quê, por quanto tempo e como pedir para ver ou apagar.">
    <div class="card" style="max-width:760px;line-height:1.7;">
        <h1>Privacidade</h1>
        <p>Este aviso explica como os seus dados são usados no Commerce da Cidade, como manda a Lei Geral de Proteção de Dados (LGPD, Lei 13.709/2018). Vale desde 29/12/2026.</p>

        <h2>Quem cuida dos dados</h2>
        <p>O Commerce da Cidade é da <strong>Foxy</strong>, responsável pelos pedidos em "Peça às lojas", pelos entregadores e pelas contas dos lojistas. Quando você <strong>compra</strong>, a responsável pelos dados do pedido é <strong>a loja</strong>: a Foxy só guarda e processa em nome dela. Cada loja tem o próprio aviso de privacidade no rodapé.</p>

        <h2>Quais dados e para quê</h2>
        <ul>
            <li><strong>Só navegar:</strong> não pedimos cadastro. Usamos um cookie para a sacola e a cidade continuarem na tela. Não usamos cookies de propaganda nem de rastreamento.</li>
            <li><strong>Perto de mim:</strong> só se você tocar no botão e permitir. A localização é arredondada (cerca de 100 metros), fica só na sua visita e não vai para as lojas.</li>
            <li><strong>Comprar:</strong> nome, WhatsApp, endereço e, se você quiser, e-mail e CPF para a nota. Vão só para as lojas em que você comprou.</li>
            <li><strong>Peça às lojas:</strong> nome, WhatsApp, bairro e o que você procura. As lojas aprovadas da cidade veem, porque você aceitou que elas respondam.</li>
            <li><strong>Avaliar uma loja:</strong> aparecem só o primeiro nome, a nota e o comentário.</li>
            <li><strong>Entregador ou frete:</strong> nome, CPF ou CNPJ, WhatsApp e veículos. Só a Foxy vê o documento. O nome e o WhatsApp aparecem para as lojas aprovadas e, só se você marcar, para os moradores.</li>
            <li><strong>Lojista:</strong> nome, e-mail, senha embaralhada (ninguém consegue ler) e os dados da loja. O nome, o CNPJ ou CPF, o endereço e o contato de quem vende ficam públicos porque a lei do comércio eletrônico exige (Decreto 7.962/2013).</li>
        </ul>
        <p>Usamos os dados para fazer o que você pediu, cumprir a lei e proteger o sistema contra fraude. Onde há uma caixa para marcar, usamos com a sua permissão, e você pode voltar atrás. <strong>Não vendemos os seus dados.</strong></p>

        <h2>Quem mais recebe</h2>
        <p>Empresas que fazem o sistema funcionar: hospedagem e cópias de segurança (Amazon Web Services, em São Paulo), envio de e-mail (Google), cobrança da mensalidade do lojista (Stripe) e a assistente de inteligência artificial que o lojista pode usar para consultar a própria loja (Anthropic). As três últimas podem processar dados fora do Brasil. O WhatsApp é do Meta e segue as regras dele.</p>

        <h2>Por quanto tempo</h2>
        <ul>
            <li>Peça às lojas: vale {{ \App\Commerce\City\CityRequest::DAYS }} dias e é apagado {{ \App\Commerce\City\CityRequest::KEEP_DAYS }} dias depois.</li>
            <li>Entregador: até você apagar. Cadastro não aprovado some em {{ \App\Commerce\Privacy\Retention::REFUSED_COURIER_DAYS }} dias.</li>
            <li>Chave Pix para devolução: apagada {{ \App\Commerce\Privacy\Retention::PIX_DAYS }} dias depois de tudo resolvido.</li>
            <li>Pedidos e notas: pelo tempo que a loja precisa guardar por lei.</li>
        </ul>

        <h2>Seus direitos</h2>
        <p>Você pode pedir para saber quais dados temos, corrigir, apagar, levar uma cópia ou retirar uma permissão. Não custa nada.</p>
        <ul>
            <li>Sobre uma <strong>compra</strong>: fale com a loja, pelo WhatsApp que está na página dela.</li>
            <li>Pedido em "Peça às lojas" e cadastro de entregador: você mesmo apaga, no endereço que recebeu ao enviar.</li>
            <li>Para o resto, ou se a loja não responder: fale com a Foxy @if ($contact)pelo <a href="https://wa.me/{{ strlen($contact) <= 11 ? '55' : '' }}{{ $contact }}?text={{ rawurlencode('Olá! Quero falar sobre os meus dados no Commerce da Cidade.') }}" rel="noopener" target="_blank">WhatsApp</a>@else pelo site foxy.net.br @endif.</li>
        </ul>
        <p>Se não ficar satisfeito com a resposta, você também pode reclamar na Autoridade Nacional de Proteção de Dados (ANPD).</p>
    </div>
</x-storefront::city-layout>
