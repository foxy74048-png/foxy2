<x-core::layout title="Marketplaces" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>

    @include('commerce.status')
    @if (session('error'))<div class="alert error" style="margin-bottom:16px;">{{ session('error') }}</div>@endif

    <p class="muted" style="margin-top:0;">Conecte a conta de vendedor de cada marketplace. Depois, crie os anúncios em <a href="{{ route('commerce.listings') }}">Anúncios</a>: o estoque vai sozinho e os pedidos entram em Pedidos.
        @if ($limit === 0) Seu plano não inclui marketplaces. Para conectar, mude em Assinatura.@elseif ($limit !== null) Seu plano permite {{ $limit }} conta(s) conectada(s).@endif</p>

    <div class="grid cards">
        @foreach ($channels as $key => $channel)
            @php($list = $connections->get($key, collect())->where('status', '!=', 'disconnected'))
            <div class="card stack">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                    <h3 style="margin:0;">{{ $channel['label'] }}</h3>
                    @if (! \App\Commerce\Channels\Channels::available($key))<span class="badge">em breve</span>@elseif ($list->isNotEmpty())<span class="badge success">conectado</span>@endif
                </div>
                @foreach ($list as $c)
                    <div style="border-top:1px solid var(--border);padding-top:10px;">
                        <strong>{{ $c->name ?? $c->external_account_id }}</strong>
                        <span @class(['badge', 'success' => $c->isActive(), 'danger' => ! $c->isActive()])>{{ \App\Commerce\Channels\ChannelConnection::STATUSES[$c->status] ?? $c->status }}</span>
                        <div class="helper">{{ $c->listings_count }} anúncio(s) · última conferência {{ $c->last_synced_at?->diffForHumans() ?? 'ainda não' }}</div>
                        @if ($c->last_error)<div class="alert error" style="margin-top:8px;font-size:.85rem;">{{ $c->last_error }}</div>@endif
                        @php($s = $c->settings ?? [])
                        @if (! empty($s['stock_check']['at']))<div class="helper">Saldo no ar conferido {{ \Illuminate\Support\Carbon::parse($s['stock_check']['at'])->diffForHumans() }}{{ ($s['stock_check']['fixed'] ?? 0) ? ' · '.$s['stock_check']['fixed'].' variação(ões) corrigida(s)' : ' · tudo igual' }}.</div>@endif
                        @if ($c->isActive())
                            <form method="POST" action="{{ route('commerce.channels.stock', $c) }}" class="form-grid" style="margin-top:8px;align-items:end;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));">
                                @csrf
                                <div><label for="buffer-{{ $c->id }}">Margem de segurança</label><input id="buffer-{{ $c->id }}" name="stock_buffer" type="number" min="0" value="{{ $s['stock_buffer'] ?? 0 }}"></div>
                                <div><label for="max-{{ $c->id }}">Máximo no canal</label><input id="max-{{ $c->id }}" name="stock_max" type="number" min="0" value="{{ $s['stock_max'] ?? '' }}" placeholder="sem máximo"></div>
                                <div><label for="markup-{{ $c->id }}">Acréscimo no preço (%)</label><input id="markup-{{ $c->id }}" name="price_markup_percent" inputmode="decimal" value="{{ $s['price_markup_percent'] ?? 0 }}"></div>
                                <div><label for="add-{{ $c->id }}">+ valor fixo (R$)</label><input id="add-{{ $c->id }}" name="price_add" inputmode="decimal" value="{{ \App\Commerce\Catalog\Money::input($s['price_add_cents'] ?? 0) }}"></div>
                                <div><label for="payout-{{ $c->id }}" style="display:flex;gap:6px;align-items:center;"><input id="payout-{{ $c->id }}" type="checkbox" name="payout_receivables" value="1" @checked(! empty($s['payout_receivables']))> Lançar o repasse no A receber</label></div>
                                <div><label for="pdays-{{ $c->id }}">Dias até o repasse</label><input id="pdays-{{ $c->id }}" name="payout_days" type="number" min="0" max="120" value="{{ $s['payout_days'] ?? 30 }}"></div>
                                <div><button type="submit" class="secondary">Salvar regra</button></div>
                            </form>
                            <div class="helper">Margem 1 = mostra 1 a menos que o disponível (protege de vender o último em dois canais). Máximo = nunca mostra mais que isso. Acréscimo e valor fixo sugerem o preço dos anúncios novos (ex.: 15% + R$ 6,00 para cobrir a taxa do canal). Repasse: cada venda paga entra no Financeiro › A receber com o valor que o canal vai pagar (total − taxa), vencendo nos dias informados; dê baixa quando o dinheiro cair.</div>
                            @if (\App\Commerce\Channels\Channels::available($key) && \App\Commerce\Channels\Channels::connector($key) instanceof \App\Commerce\Channels\ImportsListings)
                                <form method="POST" action="{{ route('commerce.channels.import', $c) }}" style="margin-top:10px;border-top:1px dashed var(--border);padding-top:10px;">
                                    @csrf
                                    <strong>Trazer os anúncios que já existem</strong>
                                    <div class="helper">Os que têm o mesmo SKU do Foxy se ligam sozinhos; os outros vão para "Anúncios › Para ligar".</div>
                                    <label style="display:flex;gap:6px;align-items:center;font-weight:400;"><input type="radio" name="stock_source" value="canal" style="width:auto;" @checked(! $hasStock)> Usar o estoque que está no ar (o Foxy iguala; bom na primeira vez)</label>
                                    <label style="display:flex;gap:6px;align-items:center;font-weight:400;"><input type="radio" name="stock_source" value="foxy" style="width:auto;" @checked($hasStock)> Usar o estoque do Foxy (vai para o anúncio)</label>
                                    <button type="submit" class="secondary" style="margin-top:6px;">Trazer anúncios do {{ $channel['label'] }}</button>
                                    @if (! empty($s['listing_import']['at']))<div class="helper">Última vez {{ \Illuminate\Support\Carbon::parse($s['listing_import']['at'])->diffForHumans() }}@isset($s['listing_import']['linked']): {{ $s['listing_import']['linked'] }} ligado(s), {{ $s['listing_import']['pending'] }} para ligar.@endisset @if (! empty($s['listing_import']['error']))<span style="color:var(--danger-text);">{{ $s['listing_import']['error'] }}</span>@endif</div>@endif
                                </form>
                            @endif
                        @endif
                        <form method="POST" action="{{ route('commerce.channels.disconnect', $c) }}" style="margin-top:8px;" onsubmit="return confirm('Desconectar esta conta? Os anúncios ficam pausados no Foxy.');">
                            @csrf<button type="submit" class="secondary">Desconectar</button>
                        </form>
                    </div>
                @endforeach
                @if (\App\Commerce\Channels\Channels::available($key))
                    <form method="POST" action="{{ route('commerce.channels.connect', $key) }}">
                        @csrf<button type="submit" @class(['secondary' => $list->isNotEmpty()])>{{ $list->isEmpty() ? 'Conectar '.$channel['label'] : 'Conectar outra conta' }}</button>
                    </form>
                @else
                    <p class="helper" style="margin:0;">A ligação com o {{ $channel['label'] }} está sendo construída.</p>
                @endif
            </div>
        @endforeach
    </div>
</x-core::layout>
