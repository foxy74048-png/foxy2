<?php

namespace App\Commerce\Http;

use App\Commerce\Access;
use App\Commerce\Catalog\Category;
use App\Commerce\Catalog\Money;
use App\Commerce\Catalog\Variant;
use App\Commerce\City\Courier;
use App\Commerce\Finance\FinanceService;
use App\Commerce\Insights\Csv;
use App\Commerce\Insights\Export;
use App\Commerce\Insights\FinanceReport;
use App\Commerce\Inventory\StockService;
use App\Commerce\Orders\Customer;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pedidos de todos os canais numa fila só (docs/09, fatia 5). Pedido manual = balcão, WhatsApp, Instagram.
 */
class OrderController
{
    public function __construct(private OrderService $orders) {}

    public function index(Request $request): View|Response
    {
        $filters = $this->filters($request);
        if ($format = Export::requested($request)) {
            return $this->exportAs($filters, $format);
        }

        return view('commerce.orders.index', [
            'orders' => $this->query($filters)->with('customer')->latest('placed_at')->paginate(30)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    /** Planilha (CSV, abre no Excel) com os pedidos dos mesmos filtros da lista. */
    /** Endereço antigo da planilha: continua funcionando. */
    public function export(Request $request): Response
    {
        return $this->exportAs($this->filters($request), 'planilha');
    }

    private function exportAs(array $filters, string $format): Response
    {
        $orders = $this->query($filters)->with('customer', 'invoices')->orderBy('placed_at')->get();

        return (new Export('Pedidos'))
            ->filters([
                'Período' => ! empty($filters['de']) || ! empty($filters['ate']) ? trim(($filters['de'] ?? '…').' a '.($filters['ate'] ?? '…')) : FinanceReport::PERIODS[$filters['periodo'] ?? '90d'],
                'Situação' => isset($filters['status']) ? Order::STATUSES[$filters['status']] : null,
                'Canal' => isset($filters['canal']) ? Order::CHANNELS[$filters['canal']] : null,
                'Nota fiscal' => ['sem' => 'Sem nota', 'com' => 'Com nota'][$filters['nota'] ?? ''] ?? null,
                'Busca' => $filters['busca'] ?? null,
            ])
            ->section(null, ['Pedido' => 'int', 'Data' => 'datetime', 'Canal' => 'text', 'Situação' => 'text', 'Cliente' => 'text', 'Pagamento' => 'text',
                'Subtotal' => 'money', 'Desconto' => 'money', 'Frete' => 'money', 'Taxas do canal' => 'money', 'Total' => 'money', 'Custo' => 'money', 'Lucro bruto' => 'money', 'Nota fiscal' => 'text', 'Chave NF-e' => 'text:planilha', 'Devolvido' => 'money:planilha'],
                $orders->map(fn (Order $o) => [
                    $o->number, $o->placed_at, $o->channelLabel(), $o->statusLabel(), $o->customer?->name, Order::PAYMENT_METHODS[$o->payment_method] ?? null,
                    $o->subtotal_cents, $o->discount_cents, $o->shipping_cents, $o->fee_cents, $o->total_cents, $o->cost_cents, $o->status === 'canceled' ? null : $o->profitCents(),
                    $o->invoices->first()?->number, $o->invoices->first()?->access_key ? "\u{200B}".$o->invoices->first()->access_key : null, (int) $o->returned_cents,
                ]))
            ->download($format);
    }

    public function create(Request $request): View
    {
        $variants = Variant::with('product.category.parent')->where('status', 'active')->whereHas('product', fn ($q) => $q->where('status', 'active'))->orderBy('sku')->limit(3000)->get();
        $available = app(StockService::class)->availability($variants);
        $customers = Customer::known()->withSum(['receivables as open_cents' => fn ($q) => $q->where('status', 'aberto')], 'amount_cents')
            ->withMax('orders as last_order_at', 'placed_at')->orderBy('name')->limit(3000)->get();

        return view('commerce.orders.create', [
            // Escolha por produto e depois tamanho/cor (só o que está ativo no catálogo).
            'products' => $variants->groupBy('product_id')->map(fn ($group) => [
                'name' => $group->first()->product->name,
                'category' => $group->first()->product->category?->fullName(),
                'variants' => $group->sortBy('position')->map(fn (Variant $v) => ['sku' => $v->sku, 'label' => $v->label() ?: 'Único', 'price' => $v->price_cents, 'available' => $available[$v->id] ?? 0])->values(),
            ])->sortBy('name')->values(),
            'customers' => $customers->map(fn (Customer $c) => ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'open' => (int) $c->open_cents,
                'last' => $c->last_order_at ? Carbon::parse($c->last_order_at)->format('d/m/Y') : null])->values(),
            'categories' => Category::with('parent')->orderBy('name')->get(),
            'canCreateProducts' => Access::allows($request->attributes->get('commerce.membership'), 'commerce.catalog.manage')
                && Access::allows($request->attributes->get('commerce.membership'), 'commerce.stock.adjust'),
            'preselectedCustomer' => $request->query('cliente'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(Order::MANUAL_CHANNELS)],
            'customer_id' => ['nullable', 'string', 'max:30'],
            'customer.name' => ['nullable', 'string', 'max:255'],
            'customer.phone' => ['nullable', 'string', 'max:30'],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'items' => ['required', 'array', 'max:100'],
            'items.*.sku' => ['nullable', 'string', 'max:55'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'items.*.price' => ['nullable', 'string', 'max:20'],
            'discount' => ['nullable', 'string', 'max:20'],
            'shipping' => ['nullable', 'string', 'max:20'],
            'paid' => ['nullable', 'boolean'],
            'payment_method' => ['nullable', Rule::in(array_keys(Order::PAYMENT_METHODS))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'shipping_method' => ['nullable', Rule::in(array_diff(array_keys(Order::SHIPPING_METHODS), ['full']))],
            'address' => ['nullable', 'string', 'max:500'],
            'installments' => ['nullable', 'integer', 'min:1', 'max:'.FinanceService::MAX_INSTALLMENTS],
            'first_due' => ['nullable', 'date'],
        ], [], ['channel' => 'canal', 'customer.email' => 'e-mail do cliente', 'installments' => 'parcelas', 'first_due' => 'primeiro vencimento']);

        // Crediário/fiado: a peça sai agora (venda feita) e o valor vira parcelas a receber, no nome da cliente.
        $credit = ($data['payment_method'] ?? null) === 'crediario';
        if ($credit && blank($data['customer_id'] ?? null) && blank($data['customer']['name'] ?? null)) {
            throw ValidationException::withMessages(['customer.name' => 'No crediário, informe a cliente (para cobrar e lembrar das parcelas).']);
        }

        $customerId = filled($data['customer_id'] ?? null) ? Customer::findOrFail($data['customer_id'])->id : null;
        $items = [];
        foreach ($data['items'] as $row) {
            if (blank($row['sku'] ?? null)) {
                continue;
            }
            $variant = Variant::where('sku', Str::upper(trim($row['sku'])))->first()
                ?? throw ValidationException::withMessages(['items' => 'Não achamos o SKU '.$row['sku'].' nesta loja.']);
            $items[] = ['variant' => $variant, 'quantity' => (int) ($row['quantity'] ?? 1), 'unit_price_cents' => Money::toCents($row['price'] ?? null) ?? $variant->price_cents];
        }

        $order = DB::transaction(fn () => tap($this->orders->place([
            'channel' => $data['channel'],
            'customer_id' => $customerId,
            'customer' => $customerId ? null : array_filter($data['customer'] ?? []),
            'items' => $items,
            'discount_cents' => Money::toCents($data['discount'] ?? null) ?? 0,
            'shipping_cents' => Money::toCents($data['shipping'] ?? null) ?? 0,
            'paid' => $credit || (bool) ($data['paid'] ?? false),
            'payment_method' => $data['payment_method'] ?? null,
            'notes' => $data['notes'] ?? null,
            'shipping_method' => $data['shipping_method'] ?? null,
            'shipping_address' => ['text' => $data['address'] ?? null],
        ]), function (Order $order) use ($credit, $data) {
            if ($credit) {
                app(FinanceService::class)->installments([], $order->total_cents, (int) ($data['installments'] ?? 1),
                    Carbon::parse($data['first_due'] ?? today()->addMonth()), $order);
            }
        }));

        return redirect()->route('commerce.orders.show', $order)->with('status', "Pedido #{$order->number} registrado.".($credit ? ' As parcelas estão em Financeiro › A receber.' : ''));
    }

    public function show(Request $request, Order $order): View
    {
        $store = $request->attributes->get('commerce.store');

        return view('commerce.orders.show', [
            'order' => $order->load('items', 'customer', 'fiscalDocuments', 'receivables', 'returns.payable'),
            'couriers' => $order->canCallCourier() && $store->inCity() ? Courier::available($store->city_slug)->get() : collect(),
            'fiscalSettings' => $fiscalSettings = \App\Commerce\Fiscal\FiscalSettings::current(),
            'fiscalProblems' => $fiscalSettings ? app(\App\Commerce\Fiscal\FiscalService::class)->problems($order, $fiscalSettings) : [],
            // Peças para troca: primeiro as do mesmo produto (outro tamanho/cor), depois o resto.
            'swap' => $order->status === 'canceled' ? collect() : Variant::with('product')->where('status', 'active')->orderBy('sku')->limit(3000)->get()
                ->sortBy(fn ($v) => $order->items->pluck('product_id')->contains($v->product_id) ? 0 : 1)->values(),
        ]);
    }

    public function pay(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['payment_method' => ['nullable', Rule::in(array_keys(Order::PAYMENT_METHODS))]]);
        $this->orders->markPaid($order, $data['payment_method'] ?? null);

        return back()->with('status', 'Pagamento confirmado. O estoque foi baixado.');
    }

    public function update(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'tracking_code' => ['nullable', 'string', 'max:60'],
            'payment_method' => ['nullable', Rule::in(array_keys(Order::PAYMENT_METHODS))],
            'discount' => ['nullable', 'string', 'max:20'],
            'shipping' => ['nullable', 'string', 'max:20'],
            'shipping_method' => ['nullable', Rule::in(array_diff(array_keys(Order::SHIPPING_METHODS), ['full']))],
            'address' => ['nullable', 'string', 'max:500'],
            'ship' => ['nullable', 'array'],
            'ship.*' => ['nullable', 'string', 'max:120'],
        ], [], ['notes' => 'observações', 'tracking_code' => 'rastreio', 'discount' => 'desconto', 'shipping' => 'frete', 'shipping_method' => 'forma de envio', 'address' => 'endereço']);

        $changes = ['notes' => $data['notes'] ?? null];
        if ($request->has('shipping_method')) {
            $changes['shipping_method'] = $data['shipping_method'] ?? null;
        }
        if ($request->has('address')) {
            // Endereço digitado substitui só o texto livre; endereço estruturado do marketplace fica.
            $changes['shipping_address'] = array_merge($order->shipping_address ?? [], ['text' => $data['address'] ?? null]);
        }
        if ($request->has('ship')) {
            // Endereço em campos (loja própria e sacola da cidade).
            $ship = array_intersect_key($data['ship'], array_flip(['street', 'number', 'complement', 'district', 'city', 'state', 'zip']));
            $changes['shipping_address'] = array_merge($changes['shipping_address'] ?? $order->shipping_address ?? [], $ship);
        }
        if ($request->has('tracking_code')) {
            $changes['tracking_code'] = $data['tracking_code'] ?? null;
        }
        if ($request->filled('payment_method')) {
            $changes['payment_method'] = $data['payment_method'];
        }
        if ($request->has('discount')) {
            $changes['discount_cents'] = Money::toCents($data['discount'] ?? null) ?? 0;
        }
        if ($request->has('shipping')) {
            $changes['shipping_cents'] = Money::toCents($data['shipping'] ?? null) ?? 0;
        }
        $this->orders->updateDetails($order, $changes);

        return back()->with('status', 'Pedido salvo.');
    }

    /** Troca de peça de um item (tamanho, cor...). */
    public function exchange(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'string', 'max:30'],
            'sku' => ['required', 'string', 'max:55'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'price' => ['nullable', 'string', 'max:20'],
        ], [], ['sku' => 'SKU da peça nova', 'quantity' => 'quantidade']);

        $line = $order->items()->findOrFail($data['item_id']);
        $new = Variant::where('sku', strtoupper(trim($data['sku'])))->first()
            ?? throw ValidationException::withMessages(['exchange' => 'Não achamos o SKU '.$data['sku'].' nesta loja.']);
        $this->orders->exchangeItem($order, $line, $new, (int) $data['quantity'], Money::toCents($data['price'] ?? null));

        return back()->with('status', 'Troca registrada: a peça devolvida voltou ao estoque e a nova saiu.');
    }

    public function advance(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'string'], 'tracking_code' => ['nullable', 'string', 'max:60']]);
        $this->orders->advance($order, $data['status'], $data['tracking_code'] ?? null);

        return back()->with('status', 'Pedido agora está "'.$order->statusLabel().'".');
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->orders->cancel($order, $data['reason'] ?? null);

        return back()->with('status', 'Pedido cancelado. As peças voltaram ao estoque.');
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'periodo' => ['nullable', Rule::in(array_keys(FinanceReport::PERIODS))],
            'de' => ['nullable', 'date'],
            'ate' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(array_keys(Order::STATUSES))],
            'canal' => ['nullable', Rule::in(array_keys(Order::CHANNELS))],
            'busca' => ['nullable', 'string', 'max:100'],
            'nota' => ['nullable', 'in:sem,com'],
        ]);
    }

    private function query(array $filters)
    {
        [$from, $to] = FinanceReport::range($filters['periodo'] ?? '90d', $filters['de'] ?? null, $filters['ate'] ?? null);

        return Order::query()
            ->whereBetween('placed_at', [$from, $to])
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['canal'] ?? null, fn ($q, $c) => $q->where('channel', $c))
            ->when(($filters['nota'] ?? null) === 'sem', fn ($q) => $q->sold()->whereDoesntHave('invoices'))
            ->when(($filters['nota'] ?? null) === 'com', fn ($q) => $q->whereHas('invoices'))
            ->when($filters['busca'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($q) => $q->where('number', ctype_digit($term) ? (int) $term : 0)
                    ->orWhereLike('external_id', $like)
                    ->orWhereHas('customer', fn ($c) => $c->whereLike('name', $like)->orWhereLike('phone', $like)));
            });
    }
}
