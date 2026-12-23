{{-- "Perto de mim": o lugar vai por POST e fica só na sessão, arredondado. $city = null na lista de cidades. --}}
@php($isDemo = $city === \App\Commerce\Commerce::DEMO_CITY)
<form class="near" method="POST" action="{{ route('commerce.city.place') }}" id="near" @if ($isDemo) data-demo @endif>
    @csrf
    @if ($city)<input type="hidden" name="city" value="{{ $city }}">@endif
    <input type="hidden" name="lat"><input type="hidden" name="lng">
    @if ($place)
        <span id="near-label">Lojas a até</span>
        <span class="chips" role="group" aria-labelledby="near-label">
            @foreach (\App\Commerce\City\Place::RADIUS as $km)<button name="km" value="{{ $km }}" @class(['on' => $place->km === $km]) @if ($place->km === $km) aria-current="true" @endif>{{ $km }} km</button>@endforeach
        </span>
        <button class="link" formaction="{{ route('commerce.city.place.forget') }}">Ver a cidade toda</button>
    @else
        <button class="btn light" type="submit">Ver lojas perto de mim</button>
        <span class="muted" id="near-note" role="status">Seu lugar serve só para medir a distância. As lojas não recebem.</span>
        <script>
        document.getElementById('near').addEventListener('submit', function (e) {
            var f = this, note = document.getElementById('near-note');
            if (f.dataset.demo !== undefined || f.lat.value) return;
            e.preventDefault();
            if (!navigator.geolocation) { note.textContent = 'Este aparelho não informa a localização. Escolha a cidade ou busque pelo nome.'; return; }
            note.textContent = 'Procurando...';
            navigator.geolocation.getCurrentPosition(function (p) {
                f.lat.value = p.coords.latitude.toFixed(3); f.lng.value = p.coords.longitude.toFixed(3); f.submit();
            }, function () { note.textContent = 'A localização está desligada para esta página. Ligue nas configurações do navegador ou veja as lojas pela cidade.'; }, { timeout: 12000, maximumAge: 300000 });
        });
        </script>
    @endif
</form>
