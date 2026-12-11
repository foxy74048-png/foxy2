<?php

namespace App\Commerce\Http;

use App\Commerce\Catalog\Product;
use App\Commerce\Channels\ChannelConnection;
use App\Commerce\Channels\Channels;
use App\Commerce\Channels\ImportChannelListings;
use App\Commerce\Channels\ImportsListings;
use App\Commerce\Channels\ListingImport;
use App\Commerce\Channels\ListingImporter;
use App\Commerce\Insights\Export;
use App\Platform\Context\ExecutionContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trazer os anúncios que o lojista já tem no canal e ligar os que não se ligaram sozinhos (docs/09, seção 14).
 */
class ListingImportController
{
    public function __construct(private ListingImporter $importer) {}

    public function start(Request $request, ChannelConnection $connection): RedirectResponse
    {
        $data = $request->validate(['stock_source' => ['required', Rule::in(['foxy', 'canal'])]], [], ['stock_source' => 'estoque que vale']);
        if (! $connection->isActive() || ! Channels::available($connection->channel) || ! Channels::connector($connection->channel) instanceof ImportsListings) {
            throw ValidationException::withMessages(['channel' => 'Esta conta não está pronta para trazer os anúncios.']);
        }

        ImportChannelListings::dispatch(ExecutionContext::current()->organization->getKey(), $connection->id, $data['stock_source']);

        return redirect()->route('commerce.listings.imports')->with('status', 'Trazendo os anúncios do '.$connection->label().'. Os que têm SKU igual ao do Foxy já se ligam sozinhos; os outros aparecem aqui para ligar.');
    }

    public function index(Request $request): View|Response
    {
        $filters = $request->validate(['conexao' => ['nullable', 'string', 'max:30'], 'situacao' => ['nullable', Rule::in(array_keys(ListingImport::STATES))]]);
        $imports = ListingImport::with('connection')
            ->where('state', $filters['situacao'] ?? 'pending')
            ->when($filters['conexao'] ?? null, fn ($q, $c) => $q->where('connection_id', $c))
            ->orderBy('title');

        if ($format = Export::requested($request)) {
            return (new Export('Anúncios para ligar'))
                ->section(null, ['Anúncio' => 'text', 'Canal' => 'text', 'Código no canal' => 'text', 'Variações' => 'text', 'Preço' => 'money', 'No ar' => 'int', 'Situação' => 'text'],
                    $imports->get()->map(fn (ListingImport $i) => [$i->title, $i->connection->label(), $i->external_id,
                        collect($i->variations)->map(fn ($v) => ListingImporter::variationLabel($v))->implode('; '), $i->price_cents,
                        collect($i->variations)->sum('quantity'), ListingImport::STATES[$i->state]]))
                ->download($format);
        }

        return view('commerce.listings.imports', [
            'imports' => $imports->paginate(30)->withQueryString(),
            'connections' => ChannelConnection::where('status', '!=', 'disconnected')->get(),
            'products' => Product::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'counts' => ListingImport::selectRaw('state, count(*) as total')->groupBy('state')->pluck('total', 'state'),
            'filters' => $filters,
        ]);
    }

    public function link(Request $request, ListingImport $import): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'max:30'],
            'stock_source' => ['required', Rule::in(['foxy', 'canal'])],
        ], [], ['product_id' => 'produto', 'stock_source' => 'estoque que vale']);
        $this->guardPending($import);
        $product = Product::where('status', 'active')->findOrFail($data['product_id']);

        $listing = $this->importer->linkToProduct($import, $product, $data['stock_source']);

        return back()->with('status', "\"{$listing->title}\" ligado a {$product->name}.");
    }

    public function create(ListingImport $import): RedirectResponse
    {
        $this->guardPending($import);
        $listing = $this->importer->createProduct($import);

        return back()->with('status', "Produto criado a partir de \"{$listing->title}\", com o estoque que estava no ar.");
    }

    public function ignore(ListingImport $import): RedirectResponse
    {
        $this->guardPending($import);
        $import->update(['state' => 'ignored']);

        return back()->with('status', 'Anúncio ignorado: o Foxy não mexe nele.');
    }

    private function guardPending(ListingImport $import): void
    {
        if ($import->state !== 'pending') {
            throw ValidationException::withMessages(['product_id' => 'Este anúncio já foi resolvido.']);
        }
    }
}
