<x-core::layout title="Cadastro rápido" product="Foxy Commerce" :subtitle="$currentStore->name">
    <x-slot:nav>@include('commerce.nav')</x-slot:nav>
    <x-slot:actions><a class="button secondary" href="{{ route('commerce.products.create') }}">Cadastro completo</a></x-slot:actions>
    @include('commerce.status')
    <form method="POST" action="{{ route('commerce.products.phone.store') }}" enctype="multipart/form-data" class="card" style="max-width:560px;display:grid;gap:16px;" id="quick-form">
        @csrf
        <p style="margin:0;">Tire a foto, escreva o nome, o preço e quantos você tem. O produto já fica à venda.</p>
        <label for="photo" style="display:flex;align-items:center;justify-content:center;aspect-ratio:4/3;border:2px dashed var(--border);border-radius:14px;cursor:pointer;overflow:hidden;background:var(--surface-alt);">
            <span id="photo-hint" style="font-weight:600;">Tocar para tirar ou escolher a foto</span>
            <img id="photo-preview" alt="Foto escolhida" hidden style="width:100%;height:100%;object-fit:contain;">
        </label>
        <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-shrink style="position:absolute;opacity:0;width:1px;height:1px;">
        <div><label for="name">Nome do produto</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="150" placeholder="Ex.: Tênis branco feminino" autocomplete="off"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
            <div><label for="price">Preço (R$)</label><input id="price" name="price" value="{{ old('price') }}" required maxlength="20" inputmode="decimal" placeholder="49,90" autocomplete="off"></div>
            <div><label for="quantity">Quantos você tem</label><input id="quantity" type="number" name="quantity" value="{{ old('quantity', 1) }}" required min="0" max="100000" inputmode="numeric"></div>
        </div>
        <div><label for="sizes">Tamanhos (se tiver)</label><input id="sizes" name="sizes" value="{{ old('sizes') }}" maxlength="300" placeholder="36, 37, 38" autocomplete="off"><div class="helper">Separe com vírgula. A quantidade acima vale para cada tamanho.</div></div>
        <button type="submit" style="width:100%;">Salvar e cadastrar outro</button>
    </form>
    @if ($recent->isNotEmpty())
        <h3 style="margin:24px 0 8px;">Últimos cadastrados</h3>
        <div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));max-width:900px;">
            @foreach ($recent as $p)
                <a class="card" href="{{ route('commerce.products.edit', $p->id) }}" style="padding:10px;text-decoration:none;color:inherit;">
                    @if ($url = $p->images->first()?->file?->url())<img src="{{ $url }}" alt="" loading="lazy" style="width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px;">@else<div class="helper" style="aspect-ratio:1;display:flex;align-items:center;justify-content:center;background:var(--surface-alt);border-radius:8px;">sem foto</div>@endif
                    <strong style="display:block;margin-top:6px;overflow-wrap:anywhere;">{{ $p->name }}</strong><span class="helper">{{ \App\Commerce\Catalog\Money::format($p->variants->min('price_cents')) }}</span>
                </a>
            @endforeach
        </div>
    @endif
    @include('commerce._shrink')
    <script>
    document.getElementById('photo').addEventListener('shrunk', function () {
        var img = document.getElementById('photo-preview'), file = this.files[0];
        if (img.src) URL.revokeObjectURL(img.src);
        img.hidden = !file; document.getElementById('photo-hint').hidden = !!file;
        if (file) img.src = URL.createObjectURL(file); else img.removeAttribute('src');
    });
    document.getElementById('quick-form').addEventListener('submit', function () { var b = this.querySelector('button[type=submit]'); setTimeout(function () { b.disabled = true; b.textContent = 'Salvando...'; }, 0); });
    </script>
</x-core::layout>
