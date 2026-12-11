<x-core::layout title="Novo anúncio" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>

    @include('commerce.status')

    @if ($connections->isEmpty())
        <div class="card"><div class="empty">Conecte um marketplace primeiro em <a href="{{ route('commerce.channels') }}">Marketplaces</a>.</div></div>
    @elseif (! $product)
        {{-- Passo 1: escolher o produto --}}
        <form class="card form-grid" method="GET" action="{{ route('commerce.listings.create') }}" style="align-items:end;">
            <div style="grid-column: 1 / -1;"><h3 style="margin:0;">Qual produto vai anunciar?</h3></div>
            <div>
                <label for="produto">Produto</label>
                <select id="produto" name="produto" required>@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
            </div>
            <div><button type="submit">Continuar</button></div>
        </form>
    @else
        {{-- Passo 2: dados do anúncio --}}
        <form method="POST" action="{{ route('commerce.listings.store') }}" class="stack">
            @csrf
            <input type="hidden" name="product_id" value="{{ $product->id }}">
            <div class="card form-grid">
                <div style="grid-column: 1 / -1;"><h3 style="margin:0;">Anúncio de {{ $product->name }}</h3></div>
                <div style="grid-column: 1 / -1;">
                    <label>Onde anunciar (marque uma ou mais contas)</label>
                    @php($base = (int) $product->variants->where('status', 'active')->max('price_cents'))
                    <div class="table-wrap"><table>
                        <thead><tr><th style="width:40px;"></th><th>Conta</th><th>Título até</th><th>Preço no canal (R$)</th></tr></thead>
                        <tbody>
                            @foreach ($connections as $c)
                                @php($suggested = \App\Commerce\Channels\ChannelSync::priceFor($c, $base))
                                <tr>
                                    <td><input type="checkbox" name="connection_ids[]" value="{{ $c->id }}" style="width:auto;" @checked(in_array($c->id, old('connection_ids', $connections->count() === 1 ? [$c->id] : []), true)) aria-label="Anunciar em {{ $c->label() }} {{ $c->name }}"></td>
                                    <td>{{ $c->label() }} · {{ $c->name }}</td>
                                    <td>{{ config("commerce.channels.{$c->channel}.title_max") }} caracteres</td>
                                    <td><input name="prices[{{ $c->id }}]" value="{{ old('prices.'.$c->id, \App\Commerce\Catalog\Money::input($suggested)) }}" inputmode="decimal" style="max-width:140px;" aria-label="Preço no {{ $c->label() }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    <div class="helper">Preço da loja: {{ \App\Commerce\Catalog\Money::format($base) }}. O sugerido de cada conta usa a regra de preço dela (Marketplaces › acréscimo % e valor fixo). O título é cortado no limite de cada canal.</div>
                </div>
                <div style="grid-column: 1 / -1;">
                    <label for="title">Título</label>
                    <input id="title" name="title" value="{{ old('title', $product->name) }}" maxlength="150" required>
                    <div class="helper">Comece pelo que o comprador digita na busca: tipo de produto, marca, modelo, material.</div>
                </div>
                <div>
                    <label for="external_category">Categoria no canal (código, opcional)</label>
                    <input id="external_category" name="external_category" value="{{ old('external_category') }}" maxlength="80">
                    <div class="helper">Vazio: o canal sugere pelo título.</div>
                </div>
                <div style="grid-column: 1 / -1;">
                    <label for="channel_attributes">Atributos do canal (opcional, um por linha: CÓDIGO=valor)</label>
                    <textarea id="channel_attributes" name="channel_attributes" rows="3" maxlength="3000" placeholder="GENDER=Feminino&#10;SIZE_GRID_ID=123456&#10;LISTING_TYPE=gold_pro">{{ old('channel_attributes') }}</textarea>
                    <div class="helper">Quando o canal pedir um dado que falta, ele avisa o código na mensagem de erro. No Mercado Livre: LISTING_TYPE=gold_special (Clássico, padrão) ou gold_pro (Premium); moda pede tabela de medidas (SIZE_GRID_ID).</div>
                </div>
            </div>

            <div class="card">
                <h3 style="margin-top:0;">Variantes no anúncio</h3>
                <div class="table-wrap"><table>
                    <thead><tr><th style="width:40px;"></th><th>Variante</th><th>SKU</th><th style="text-align:right;">Disponível</th></tr></thead>
                    <tbody>
                        @foreach ($product->variants->where('status', 'active') as $v)
                            <tr>
                                <td><input type="checkbox" name="variants[]" value="{{ $v->id }}" checked style="width:auto;" aria-label="Incluir {{ $v->sku }}"></td>
                                <td>{{ $v->label() ?: $product->name }}</td>
                                <td>{{ $v->sku }}</td>
                                <td style="text-align:right;">{{ $available[$v->id] ?? 0 }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                <p class="helper">O SKU vai junto para o canal: é por ele que os pedidos voltam e baixam o estoque certo.</p>
            </div>

            <div style="display:flex;gap:8px;">
                <button type="submit" name="publish" value="1">Salvar e publicar</button>
                <button type="submit" class="secondary">Salvar rascunho</button>
            </div>
        </form>
    @endif
</x-core::layout>
