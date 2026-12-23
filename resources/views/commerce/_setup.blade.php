{{-- Lista do que falta para vender (SetupGuide::steps). --}}
@php($required = array_filter($steps, fn ($s) => ! $s['optional']))
@php($done = count(array_filter($required, fn ($s) => $s['done'])))
<div class="card" style="margin-bottom:16px;">
    <div class="section-title"><h3 style="margin:0;">{{ $done === count($required) ? 'Sua loja está pronta para vender' : 'Falta pouco para vender' }}</h3><span class="helper">{{ $done }} de {{ count($required) }} feitos</span></div>
    <div style="height:8px;border-radius:99px;background:var(--border);overflow:hidden;margin:8px 0 12px;" role="progressbar" aria-valuenow="{{ $done }}" aria-valuemin="0" aria-valuemax="{{ count($required) }}" aria-label="Etapas feitas"><div style="height:100%;background:var(--primary);width:{{ round(100 * $done / count($required)) }}%;"></div></div>
    <div style="display:grid;gap:10px 20px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));">
        @foreach ($steps as $s)
            <a href="{{ $s['url'] }}" style="display:flex;gap:10px;text-decoration:none;color:inherit;align-items:flex-start;">
                <span aria-hidden="true" style="flex:0 0 22px;height:22px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:700;{{ $s['done'] ? 'background:#1f7a45;color:#fff;' : 'border:2px solid var(--border);' }}">{{ $s['done'] ? '✓' : '' }}</span>
                <span><strong>{{ $s['label'] }}</strong>{{ $s['optional'] ? ' (opcional)' : '' }}<span class="helper" style="display:block;">{{ $s['done'] ? 'Feito' : $s['hint'] }}</span></span>
            </a>
        @endforeach
    </div>
</div>
