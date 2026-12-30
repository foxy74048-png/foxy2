<x-core::plain title="Verificação em duas etapas" product="Foxy Admin">
    <div>
        <h2 style="margin:0 0 4px">Verificação em duas etapas</h2>
        @if ($mode === 'challenge')
            <p class="muted" style="margin:0">Digite os 6 números do Foxy Admin no aplicativo de códigos do celular.</p>
        @elseif ($mode === 'setup')
            <p class="muted" style="margin:0">Além da senha, você vai usar um código do celular. Leva 2 minutos.</p>
        @else
            <p class="muted" style="margin:0">✅ Ligada. O código é pedido cada vez que você entra.</p>
        @endif
    </div>

    @if ($mode === 'setup')
        <ol style="margin:0;padding-left:20px;line-height:1.7">
            <li>Abra o <b>Google Authenticator</b> (ou outro aplicativo de códigos) no celular.</li>
            <li>Toque em <b>+</b> e leia este QR Code.</li>
            <li>Digite abaixo os 6 números que aparecerem.</li>
        </ol>
        <img src="{{ $qr }}" alt="QR Code da verificação" style="width:220px;margin:0 auto;display:block">
        <p class="muted" style="margin:0">Sem câmera? Digite esta chave no aplicativo: <b style="overflow-wrap:anywhere">{{ $secret }}</b></p>
    @endif

    @if ($mode === 'enabled' && $codes)
        <div class="alert">
            <b>Guarde agora estes códigos de recuperação no seu gerenciador de senhas.</b> Eles não aparecem de novo. Sem o celular, cada um serve uma vez.
            <pre style="margin:10px 0 0;line-height:1.7">{{ implode("\n", $codes) }}</pre>
        </div>
        <a class="button" href="{{ route('admin.dashboard') }}">Já guardei, continuar</a>
    @else
        @if ($mode === 'enabled')
            <p style="margin:0">Restam <b>{{ $left }}</b> códigos de recuperação. Para trocar todos por novos, digite o código do aplicativo.</p>
        @endif
        <form method="POST" action="{{ route('staff.two-factor') }}" class="stack">
            @csrf
            <div>
                <label for="code">Código</label>
                <input id="code" name="code" maxlength="20" required autofocus autocomplete="one-time-code">
            </div>
            @error('code')<div class="alert error">{{ $message }}</div>@enderror
            <button type="submit">{{ ['challenge' => 'Entrar', 'setup' => 'Ligar verificação', 'enabled' => 'Gerar códigos novos'][$mode] }}</button>
        </form>
        @if ($mode === 'challenge')<p class="muted" style="margin:0">Sem o celular? Digite um dos códigos de recuperação.</p>@endif
    @endif

    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="secondary">Sair</button></form>
</x-core::plain>
