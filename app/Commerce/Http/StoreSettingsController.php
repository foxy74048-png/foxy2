<?php

namespace App\Commerce\Http;

use App\Commerce\Accounts\AccountSync;
use App\Commerce\Catalog\Money;
use App\Commerce\City\Place;
use App\Commerce\Orders\Order;
use App\Commerce\Storefront\PixCode;
use App\Commerce\Stores\SetupGuide;
use App\Commerce\Stores\Store;
use App\Platform\Audit\Audit;
use App\Platform\Context\ExecutionContext;
use App\Platform\Files\File;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Configuração da loja própria (dono e gerente): Pix do lojista, WhatsApp, entrega, cor, logo e publicar.
 */
class StoreSettingsController
{
    public const STATES = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    public function edit(Request $request): View
    {
        return view('commerce.store-settings', [
            'settings' => $request->attributes->get('commerce.store'),
            'steps' => SetupGuide::steps($request->attributes->get('commerce.store')),
            'cityOrders' => Order::where('source', 'cidade')->where('status', '!=', 'canceled')->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $store = $request->attributes->get('commerce.store');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'mode' => ['nullable', 'in:loja,catalogo'],
            'hide_sold_out' => ['nullable', 'boolean'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'about' => ['nullable', 'string', 'max:2000'],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'pix_key' => ['nullable', 'string', 'max:77'],
            'pix_name' => ['nullable', 'string', 'max:25'],
            'pix_city' => ['nullable', 'string', 'max:15'],
            'payment_instructions' => ['nullable', 'string', 'max:1000'],
            'delivery.pickup' => ['nullable', 'boolean'],
            'delivery.pickup_address' => ['nullable', 'string', 'max:255'],
            'delivery.local' => ['nullable', 'boolean'],
            'delivery.local_fee' => ['nullable', 'string', 'max:20'],
            'delivery.local_area' => ['nullable', 'string', 'max:255'],
            'delivery.shipping' => ['nullable', 'boolean'],
            'delivery.shipping_fee' => ['nullable', 'string', 'max:20'],
            'delivery.shipping_note' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'delivery.local_min' => ['nullable', 'string', 'max:20'],
            'delivery.local_zones' => ['nullable', 'string', 'max:5000'],
            'legal_name' => ['nullable', 'required_if_accepted:city.join', 'string', 'max:150'],
            'legal_document' => ['nullable', 'required_if_accepted:city.join', 'string', 'max:20', 'regex:/^\D*(\d\D*){11}$|^[^0-9A-Za-z]*([0-9A-Za-z][^0-9A-Za-z]*){14}$/'],
            'legal_address' => ['nullable', 'required_if_accepted:city.join', 'string', 'max:255'],
            'hours' => ['nullable', 'array'],
            'hours.*.open' => ['nullable', 'required_with:hours.*.close', 'date_format:H:i'],
            'hours.*.close' => ['nullable', 'required_with:hours.*.open', 'date_format:H:i', 'after:hours.*.open'],
            'city.join' => ['nullable', 'boolean'],
            'city.name' => ['nullable', 'required_if_accepted:city.join', 'string', 'max:80', 'regex:/\pL/u'],
            'city.state' => ['nullable', 'required_if_accepted:city.join', Rule::in(self::STATES)],
            'city.segment' => ['nullable', 'required_if_accepted:city.join', Rule::in(array_keys(config('commerce.segments')))],
            'city.neighborhood' => ['nullable', 'string', 'max:80'],
            'city.online_only' => ['nullable', 'boolean'],
            'city.location' => ['nullable', 'string', 'max:500', fn (string $a, mixed $v, \Closure $fail) => Place::parse((string) $v) ? null : $fail('Não entendi o lugar no mapa. Use o botão "Estou na loja agora" ou cole as coordenadas, como -21.7878, -46.5613.')],
            'city.same_day' => ['nullable', 'boolean'],
            'city.same_day_until' => ['nullable', 'required_if_accepted:city.same_day', 'date_format:H:i'],
            'city.same_day_days' => ['nullable', 'required_if_accepted:city.same_day', 'array'],
            'city.same_day_days.*' => ['integer', 'between:1,7'],
        ], [], [
            'city.name' => 'cidade', 'city.state' => 'UF', 'city.segment' => 'segmento', 'city.same_day_until' => 'horário limite da entrega no dia', 'city.same_day_days' => 'dias da entrega no dia', 'city.join' => 'Commerce da Cidade', 'city.same_day' => 'entrega no mesmo dia',
            'legal_name' => 'nome ou razão social', 'legal_document' => 'CNPJ ou CPF', 'legal_address' => 'endereço de quem vende', 'hours.*.open' => 'horário de abrir', 'hours.*.close' => 'horário de fechar',
            'name' => 'nome da loja', 'pix_name' => 'nome do recebedor', 'pix_city' => 'cidade do recebedor', 'primary_color' => 'cor']);

        $d = $data['delivery'] ?? [];
        $store->fill([
            'name' => $data['name'], 'mode' => $data['mode'] ?? $store->mode ?? 'loja', 'hide_sold_out' => (bool) ($data['hide_sold_out'] ?? false), 'whatsapp' => $data['whatsapp'] ?? null, 'about' => $data['about'] ?? null, 'primary_color' => $data['primary_color'] ?? null,
            'pix_key' => isset($data['pix_key']) ? trim($data['pix_key']) : null, 'pix_name' => $data['pix_name'] ?? null, 'pix_city' => $data['pix_city'] ?? null,
            'payment_instructions' => $data['payment_instructions'] ?? null,
            'delivery' => [
                'pickup' => (bool) ($d['pickup'] ?? false), 'pickup_address' => $d['pickup_address'] ?? null,
                'local' => (bool) ($d['local'] ?? false), 'local_fee_cents' => Money::toCents($d['local_fee'] ?? null) ?? 0, 'local_area' => $d['local_area'] ?? null,
                'local_min_cents' => Money::toCents($d['local_min'] ?? null) ?? 0, 'local_zones' => $this->zones($d['local_zones'] ?? null),
                'shipping' => (bool) ($d['shipping'] ?? false), 'shipping_fee_cents' => Money::toCents($d['shipping_fee'] ?? null) ?? 0, 'shipping_note' => $d['shipping_note'] ?? null,
            ],
        ]);

        foreach (['legal_name', 'legal_document', 'legal_address'] as $field) {
            if ($request->has($field)) {
                $store->{$field} = $data[$field] ?? null;
            }
        }
        if ($request->has('hours')) {
            $store->opening_hours = collect($data['hours'] ?? [])->only(range(1, 7))->filter(fn (array $h) => filled($h['open'] ?? null))->all() ?: null;
        }

        if (isset($data['city']['join'])) {
            $this->fillCity($store, $data['city']);
        }

        if ($request->hasFile('logo')) {
            $old = $store->logo;
            $store->logo_file_id = File::store($request->file('logo'), 'commerce.store_logo', config('commerce.images_disk'), 'commerce/logo')->id;
            $old?->purge();
        }

        // Mudou para um modo que não fecha (ex.: loja com carrinho sem Pix): sai do ar até completar.
        $problem = $store->isPublished() ? $store->publishProblem() : null;
        if ($problem) {
            $store->published_at = null;
        }
        $store->save();
        AccountSync::sync(ExecutionContext::current()->organization);
        Audit::record('commerce.store.updated', subject: $store);

        return back()->with('status', $problem ? 'Loja salva e tirada do ar. '.$problem : 'Loja salva.');
    }

    /**
     * Taxa por bairro, uma por linha: "Centro, Vila Cruz = 5,00".
     *
     * @return array<int, array{name: string, fee_cents: int}>
     */
    private function zones(?string $text): array
    {
        $zones = [];
        foreach (preg_split('/\R/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) as $line) {
            if (trim($line) === '') {
                continue;
            }
            [$names, $fee] = array_pad(explode('=', $line, 2), 2, '');
            $names = array_filter(array_map('trim', explode(',', $names)), fn ($n) => Str::slug($n) !== '');
            $cents = Money::toCents($fee);
            if ($names === [] || $cents === null || $cents < 0) {
                throw ValidationException::withMessages(['delivery.local_zones' => 'Taxa por bairro: não entendi a linha "'.Str::limit(trim($line), 60).'". Escreva assim: Centro, Vila Cruz = 5,00']);
            }
            foreach ($names as $name) {
                $zones[Str::slug($name)] = ['name' => Str::limit($name, 60, ''), 'fee_cents' => $cents];
            }
        }

        return array_values($zones);
    }

    /**
     * Commerce da Cidade: entrar (ou trocar de cidade, ou pedir de novo depois de uma recusa) passa pela aprovação
     * do Foxy Admin; sair vale na hora e guarda os dados.
     */
    private function fillCity(Store $store, array $c): void
    {
        $name = trim(preg_replace('/\s+/', ' ', (string) ($c['name'] ?? '')));
        $slug = $name !== '' && ! empty($c['state']) ? Str::slug($name).'-'.Str::lower($c['state']) : null;
        $status = match (true) {
            ! $c['join'] => null,
            $store->city_status === 'approved' && $store->city_slug === $slug => 'approved',
            default => 'pending',
        };

        // Só mexe no lugar se o campo veio no formulário. Quem vende de casa fica guardado com cerca de 1 km de folga.
        if (array_key_exists('location', $c)) {
            [$lat, $lng] = Place::parse((string) $c['location']) ?? [null, null];
            $digits = empty($c['online_only']) ? 6 : 2;
            $store->fill(['latitude' => $lat === null ? null : round($lat, $digits), 'longitude' => $lng === null ? null : round($lng, $digits)]);
        }
        $store->fill([
            'city_status' => $status, 'city_note' => null, 'city_slug' => $slug, 'city_name' => $name ?: null, 'city_state' => $c['state'] ?? null,
            'segment' => $c['segment'] ?? null, 'neighborhood' => $c['neighborhood'] ?? null, 'online_only' => (bool) ($c['online_only'] ?? false),
            'same_day' => ! empty($c['same_day']) ? ['until' => $c['same_day_until'], 'days' => array_values(array_map('intval', $c['same_day_days']))] : null,
        ]);
    }

    /** Menu simples (o essencial) ou completo. Vale para a loja toda. */
    public function menu(Request $request): RedirectResponse
    {
        $request->attributes->get('commerce.store')->update(['simple_menu' => $request->boolean('simple')]);

        return back();
    }

    /** Cartaz de balcão com QR Code da loja, para imprimir. */
    public function poster(Request $request): View
    {
        $store = $request->attributes->get('commerce.store');
        $url = route('commerce.storefront.home', $store->slug);

        return view('commerce.store-poster', ['store' => $store, 'url' => $url, 'qr' => PixCode::qrSvg($url)]);
    }

    public function publish(Request $request): RedirectResponse
    {
        $store = $request->attributes->get('commerce.store');
        $publish = $request->boolean('publish');

        if ($publish && $problem = $store->publishProblem()) {
            throw ValidationException::withMessages(['publish' => $problem]);
        }

        $store->update(['published_at' => $publish ? ($store->published_at ?? now()) : null]);
        AccountSync::sync(ExecutionContext::current()->organization);
        Audit::record($publish ? 'commerce.store.published' : 'commerce.store.unpublished', subject: $store);

        return back()->with('status', $publish ? 'Loja publicada.' : 'Loja tirada do ar.');
    }
}
