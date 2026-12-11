<?php

namespace App\Commerce\Http;

use App\Commerce\Catalog\Money;
use App\Commerce\Catalog\Product;
use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\ChannelSync;
use App\Commerce\Channels\Listing;
use App\Commerce\Channels\ListingVariant;
use App\Commerce\Channels\PublishListing;
use App\Commerce\Insights\Export;
use App\Commerce\Inventory\StockService;
use App\Platform\Audit\Audit;
use App\Platform\Context\ExecutionContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anúncios criados no Foxy (docs/09, seção 6.2): um produto pode ter um anúncio por conta de marketplace,
 * com título e preço próprios. O estoque vai sozinho a partir das variantes ligadas.
 */
class ListingController
{
    public function __construct(private ChannelSync $sync) {}

    public function index(Request $request): View|Response
    {
        $filters = $request->validate([
            'conexao' => ['nullable', 'string', 'max:30'],
            'situacao' => ['nullable', Rule::in(array_keys(Listing::STATUSES))],
            'busca' => ['nullable', 'string', 'max:100'],
        ]);

        $listings = Listing::with('connection', 'product.images.file', 'variants')
            ->when($filters['conexao'] ?? null, fn ($q, $c) => $q->where('connection_id', $c))
            ->when($filters['situacao'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['busca'] ?? null, fn ($q, $t) => $q->whereLike('title', '%'.str_replace(['%', '_'], ['\%', '\_'], $t).'%'))
            ->latest();

        if ($format = Export::requested($request)) {
            return (new Export('Anúncios'))
                ->filters(['Situação' => isset($filters['situacao']) ? Listing::STATUSES[$filters['situacao']] : null, 'Busca' => $filters['busca'] ?? null])
                ->section(null, ['Título' => 'text', 'Canal' => 'text', 'Código no canal' => 'text', 'Produto' => 'text', 'Variantes' => 'int', 'Preço' => 'money', 'Situação' => 'text', 'Última sincronização' => 'datetime', 'Erro' => 'text'],
                    $listings->get()->map(fn (Listing $l) => [$l->title, $l->connection->label(), $l->external_id, $l->product->name, $l->variants->count(), $l->price_cents, $l->statusLabel(), $l->synced_at, $l->last_error]))
                ->download($format);
        }

        return view('commerce.listings.index', [
            'listings' => $listings->paginate(30)->withQueryString(),
            'connections' => ChannelConnection::where('status', '!=', 'disconnected')->get(),
            'filters' => $filters,
            'counts' => Listing::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'toLink' => \App\Commerce\Channels\ListingImport::where('state', 'pending')->count(),
        ]);
    }

    public function create(Request $request): View
    {
        $product = $request->query('produto') ? Product::with('variants')->find($request->query('produto')) : null;

        return view('commerce.listings.create', [
            'connections' => ChannelConnection::where('status', 'active')->get(),
            'products' => Product::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'product' => $product,
            'available' => $product ? app(StockService::class)->availability($product->variants) : [],
        ]);
    }

    /**
     * Um anúncio por conta marcada (connection_ids[]; connection_id vale para uma só), com o preço de cada canal
     * (prices[conta], ou o sugerido pela regra da conta) e o título cortado no limite de cada canal.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $ids = array_values(array_filter((array) ($data['connection_ids'] ?? [$data['connection_id'] ?? null])));
        $connections = ChannelConnection::where('status', 'active')->whereIn('id', $ids)->get();
        if ($connections->isEmpty()) {
            throw ValidationException::withMessages(['connection_id' => 'Escolha pelo menos uma conta de marketplace.']);
        }
        $product = Product::where('status', 'active')->findOrFail($data['product_id']);
        $variantIds = $product->variants()->where('status', 'active')->whereIn('id', $data['variants'] ?? [])->pluck('id');
        if ($variantIds->isEmpty()) {
            throw ValidationException::withMessages(['variants' => 'Escolha pelo menos uma variante para o anúncio.']);
        }
        if ($connections->count() === 1) {
            $this->guardTitle($data['title'], $connections->first()->channel);
        }

        $listings = DB::transaction(fn () => $connections->map(function (ChannelConnection $connection) use ($data, $product, $variantIds, $request, $connections) {
            $price = filled($request->input('prices.'.$connection->id)) ? $this->price((string) $request->input('prices.'.$connection->id)) : null;
            $listing = Listing::create([
                'connection_id' => $connection->id, 'product_id' => $product->id, 'title' => self::fitTitle($data['title'], $connection->channel),
                'price_cents' => $price ?? ($data['price_cents'] ?? ChannelSync::priceFor($connection, (int) $product->variants()->whereIn('id', $variantIds)->max('price_cents'))),
                'external_category' => $connections->count() === 1 ? ($data['external_category'] ?? null) : null, 'status' => 'draft',
                'attributes' => self::parseAttributes($data['channel_attributes'] ?? null),
            ]);
            foreach ($variantIds as $id) {
                ListingVariant::create(['listing_id' => $listing->id, 'variant_id' => $id]);
            }
            Audit::record('commerce.listing.created', subject: $listing);

            return $listing;
        }));

        if ($listings->count() === 1) {
            return $request->boolean('publish') ? $this->publish($listings->first())
                : redirect()->route('commerce.listings.edit', $listings->first())->with('status', 'Anúncio salvo como rascunho.');
        }
        if ($request->boolean('publish')) {
            foreach ($listings as $listing) {
                $listing->update(['status' => 'publishing', 'last_error' => null]);
                PublishListing::dispatch(ExecutionContext::current()->organization->getKey(), $listing->id);
            }
        }

        return redirect()->route('commerce.listings')->with('status', $listings->count().' anúncios '.($request->boolean('publish') ? 'sendo publicados' : 'salvos como rascunho').': '
            .$listings->map(fn (Listing $l) => $l->connection->label())->implode(', ').'.');
    }

    /** Título no limite do canal: corta na última palavra inteira. */
    public static function fitTitle(string $title, string $channel): string
    {
        $max = (int) config("commerce.channels.{$channel}.title_max", 255);
        if (mb_strlen($title) <= $max) {
            return $title;
        }
        $cut = mb_substr($title, 0, $max);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space > $max / 2 ? mb_substr($cut, 0, $space) : $cut);
    }

    public function edit(Listing $listing): View
    {
        $listing->load('connection', 'product', 'variants.variant');

        return view('commerce.listings.edit', [
            'listing' => $listing,
            'available' => app(StockService::class)->availability($listing->variants->pluck('variant')),
        ]);
    }

    public function update(Request $request, Listing $listing): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'price' => ['required', 'string', 'max:20'],
            'external_category' => ['nullable', 'string', 'max:80'],
            'channel_attributes' => ['nullable', 'string', 'max:3000'],
        ], [], ['title' => 'título', 'price' => 'preço', 'external_category' => 'categoria no canal']);
        $this->guardTitle($data['title'], $listing->connection->channel);
        $price = $this->price($data['price']);

        $listing->update(['title' => $data['title'], 'price_cents' => $price, 'external_category' => $data['external_category'] ?? null, 'attributes' => self::parseAttributes($data['channel_attributes'] ?? null)]);
        if (in_array($listing->status, ['active', 'paused'], true)) {
            $this->sync->update($listing);
        }

        return back()->with($listing->last_error ? 'error' : 'status', $listing->last_error ? 'Salvo no Foxy, mas o canal recusou: '.$listing->last_error : 'Anúncio salvo.');
    }

    public function publish(Listing $listing): RedirectResponse
    {
        if (! in_array($listing->status, ['draft', 'error'], true)) {
            throw ValidationException::withMessages(['status' => 'Este anúncio já foi publicado.']);
        }
        if (! $listing->connection->isActive()) {
            throw ValidationException::withMessages(['status' => 'A conta do '.$listing->connection->label().' não está conectada.']);
        }

        $listing->update(['status' => 'publishing', 'last_error' => null]);
        PublishListing::dispatch(ExecutionContext::current()->organization->getKey(), $listing->id);

        return redirect()->route('commerce.listings.edit', $listing)->with('status', 'Publicando no '.$listing->connection->label().'. Em alguns instantes a situação muda aqui.');
    }

    /** Rascunho (ou que deu erro ao publicar) ainda não existe no canal: pode ser apagado. Publicado se pausa. */
    public function destroy(Listing $listing): RedirectResponse
    {
        if (! in_array($listing->status, ['draft', 'error'], true) || $listing->external_id) {
            throw ValidationException::withMessages(['status' => 'Anúncio que já está no canal não se apaga: use "Pausar".']);
        }

        DB::transaction(function () use ($listing) {
            $listing->variants()->delete();
            $listing->delete();
        });
        Audit::record('commerce.listing.deleted', metadata: ['title' => $listing->title]);

        return redirect()->route('commerce.listings')->with('status', 'Rascunho de anúncio apagado.');
    }

    public function pause(Request $request, Listing $listing): RedirectResponse
    {
        $paused = $request->boolean('paused');
        if (! in_array($listing->status, $paused ? ['active'] : ['paused'], true)) {
            throw ValidationException::withMessages(['status' => 'Ação não disponível para "'.$listing->statusLabel().'".']);
        }
        $this->sync->pause($listing, $paused);

        return back()->with('status', $paused ? 'Anúncio pausado.' : 'Anúncio reativado.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'connection_id' => ['required_without:connection_ids', 'nullable', 'string', 'max:30'],
            'connection_ids' => ['nullable', 'array', 'max:20'],
            'connection_ids.*' => ['string', 'max:30'],
            'prices' => ['nullable', 'array'],
            'prices.*' => ['nullable', 'string', 'max:20'],
            'product_id' => ['required', 'string', 'max:30'],
            'title' => ['required', 'string', 'max:255'],
            'price' => ['required_without:connection_ids', 'nullable', 'string', 'max:20'],
            'external_category' => ['nullable', 'string', 'max:80'],
            'channel_attributes' => ['nullable', 'string', 'max:3000'],
            'variants' => ['nullable', 'array'],
            'variants.*' => ['string', 'max:30'],
        ], [], ['connection_id' => 'conta do marketplace', 'product_id' => 'produto', 'title' => 'título', 'price' => 'preço']);
        $data['price_cents'] = filled($data['price'] ?? null) ? $this->price($data['price']) : null;

        return $data;
    }

    /** "GENDER=Feminino" por linha → ['GENDER' => 'Feminino']. Linhas sem "=" são ignoradas. */
    public static function parseAttributes(?string $text): ?array
    {
        $attributes = [];
        foreach (preg_split('/?
/', (string) $text) as $line) {
            if (str_contains($line, '=')) {
                [$key, $value] = array_map('trim', explode('=', $line, 2));
                if ($key !== '' && $value !== '') {
                    $attributes[strtoupper($key)] = mb_substr($value, 0, 255);
                }
            }
        }

        return $attributes ?: null;
    }

    private function price(string $value): int
    {
        $price = Money::toCents($value);
        if (! $price || $price <= 0) {
            throw ValidationException::withMessages(['price' => 'Preço inválido. Use, por exemplo, 89,90.']);
        }

        return $price;
    }

    private function guardTitle(string $title, string $channel): void
    {
        $max = config("commerce.channels.{$channel}.title_max", 255);
        if (mb_strlen($title) > $max) {
            throw ValidationException::withMessages(['title' => "O título passa do limite do canal ({$max} caracteres)."]);
        }
    }
}
