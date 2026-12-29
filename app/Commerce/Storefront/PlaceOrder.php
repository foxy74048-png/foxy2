<?php

namespace App\Commerce\Storefront;

use App\Commerce\Catalog\Money;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderService;
use App\Commerce\Stores\Store;
use App\Platform\Memberships\Membership;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Fecha o carrinho de uma loja. Usado pela loja própria e pela sacola do Commerce da Cidade (uma chamada por loja).
 * Roda sempre no contexto da loja.
 */
class PlaceOrder
{
    public function __construct(private OrderService $orders) {}

    /** O que impede o pedido (null = pode fechar). */
    public function problem(Store $store, Collection $lines, ?string $deliveryKey): ?string
    {
        foreach ($lines as $line) {
            if ($line['quantity'] > $line['available']) {
                return $line['variant']->fullName().': só temos '.$line['available'].' disponível(is). Ajuste o carrinho.';
            }
        }
        $minimum = $store->deliveryOptions()[$deliveryKey ?? '']['min_cents'] ?? 0;

        return $lines->sum('total_cents') < $minimum
            ? 'A entrega da '.$store->name.' é para pedidos a partir de '.Money::format($minimum).'.' : null;
    }

    /** @param array{name: string, phone: string, email?: ?string, document?: ?string, delivery?: ?string, street?: ?string, number?: ?string, complement?: ?string, district?: ?string, city?: ?string, state?: ?string, zip?: ?string, notes?: ?string} $data */
    public function create(Store $store, Collection $lines, array $data, ?string $source = null): Order
    {
        $key = $data['delivery'] ?? '';
        $delivery = $store->deliveryOptions()[$key] ?? null;
        // Retirada não leva endereço, mesmo que a pessoa tenha preenchido para outra loja da sacola.
        $address = $key === 'pickup' || blank($data['street'] ?? null) ? [] : array_filter([
            'street' => $data['street'], 'number' => $data['number'] ?? null, 'complement' => $data['complement'] ?? null,
            'district' => $data['district'] ?? $delivery['zone'] ?? null, 'city' => $data['city'] ?? null, 'state' => $data['state'] ?? null, 'zip' => preg_replace('/\D/', '', (string) ($data['zip'] ?? '')),
        ], fn ($v) => filled($v));
        $notes = trim(implode("\n", array_filter([
            $delivery ? (str_starts_with($delivery['label'], 'Entrega') ? '' : 'Entrega: ').$delivery['label'] : null,
            $address ? 'Endereço: '.implode(' — ', (new Order(['shipping_address' => $address]))->addressLines()) : null,
            ! empty($data['notes']) ? 'Observação do comprador: '.$data['notes'] : null,
        ])));

        return $this->orders->place([
            'channel' => 'loja',
            'only_available' => true, // confere de novo com o saldo travado
            'source' => $source,
            'customer' => array_filter(['name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'] ?? null, 'document' => Buyer::document($data['document'] ?? null), 'city' => $data['city'] ?? null, 'state' => $data['state'] ?? null]),
            'items' => $lines->map(fn ($l) => ['variant' => $l['variant'], 'quantity' => $l['quantity']])->all(),
            'shipping_cents' => $delivery['fee_cents'] ?? 0,
            'shipping_method' => ['pickup' => 'retirada', 'local' => 'local', 'shipping' => 'correios'][strtok($key, '-') ?: ''] ?? null,
            'shipping_address' => ['name' => $data['name'], 'phone' => $data['phone']] + $address + ['district' => $delivery['zone'] ?? null, 'city' => $data['city'] ?? null],
            'payment_method' => 'pix',
            'notes' => $notes ?: null,
        ]);
    }

    /** E-mails do pedido (depois de gravado): dono da loja e comprador. */
    public function notify(Store $store, Order $order, ?string $buyerEmail): void
    {
        if ($store->isDemo()) {
            return;
        }
        $owner = Membership::active()->where('organization_id', $store->organization_id)->where('role', 'owner')->with('user')->first()?->user;
        $owner?->notify(new StorefrontOrderNotification($store->name, $order, route('commerce.orders.show', $order), forOwner: true));
        if ($buyerEmail) {
            Notification::route('mail', $buyerEmail)->notify(new StorefrontOrderNotification($store->name, $order, self::url($store, $order), forOwner: false));
        }
    }

    public static function url(Store $store, Order $order): string
    {
        return URL::signedRoute('commerce.storefront.order', ['slug' => $store->slug, 'order' => $order->id]);
    }
}
