<?php

namespace App\Commerce\Http;

use App\Commerce\Billing\Plans;
use App\Commerce\Catalog\CatalogService;
use App\Commerce\Catalog\Money;
use App\Commerce\Catalog\Product;
use App\Commerce\Catalog\ProductImage;
use App\Commerce\Inventory\StockService;
use App\Platform\Context\ExecutionContext;
use App\Platform\Files\File;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Cadastro em uma tela, pelo celular: foto, nome, preço e quantidade. O resto fica para depois, se precisar. */
class QuickProductController
{
    public function create(): View
    {
        return view('commerce.products.phone', ['recent' => Product::with(['images.file', 'variants'])->latest()->orderByDesc('id')->limit(6)->get()]);
    }

    public function store(Request $request, CatalogService $catalog, StockService $stock): RedirectResponse
    {
        $limit = Plans::limit(ExecutionContext::current()->organization, 'products');
        if ($limit !== null && Product::where('status', '!=', 'archived')->count() >= $limit) {
            throw ValidationException::withMessages(['name' => "O seu plano permite até {$limit} produtos. Desative algum ou mude de plano em Assinatura."]);
        }
        $data = $request->validate([
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'name' => ['required', 'string', 'max:150'],
            'price' => ['required', 'string', 'max:20'],
            'quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'sizes' => ['nullable', 'string', 'max:300'],
        ], [], ['photo' => 'foto', 'name' => 'nome', 'price' => 'preço', 'quantity' => 'quantidade', 'sizes' => 'tamanhos']);
        $price = Money::toCents($data['price']);
        if (! $price || $price < 0) {
            throw ValidationException::withMessages(['price' => 'Informe o preço de venda, como 49,90.']);
        }

        DB::transaction(function () use ($data, $price, $request, $catalog, $stock) {
            [$names, $values] = filled($data['sizes'] ?? null) ? CatalogService::parseGrid([['name' => 'Tamanho', 'values' => $data['sizes']]]) : [[], []];
            $product = $catalog->create(['name' => trim($data['name']), 'price_cents' => $price, 'status' => 'active'], $names, $values);
            foreach ((int) $data['quantity'] > 0 ? $product->variants()->get() : [] as $variant) {
                $stock->receive($variant, (int) $data['quantity'], 'Cadastro rápido');
            }
            if ($request->hasFile('photo')) {
                $file = File::store($request->file('photo'), 'commerce.product_image', config('commerce.images_disk'), 'commerce/products');
                ProductImage::create(['product_id' => $product->id, 'file_id' => $file->id, 'position' => 0]);
            }
        });

        return redirect()->route('commerce.products.phone')->with('status', trim($data['name']).' está cadastrado. Pode colocar o próximo.');
    }
}
