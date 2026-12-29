<?php

namespace App\Commerce\Privacy;

use App\Commerce\City\Review;
use App\Commerce\Consignment\Consignment;
use App\Commerce\Finance\Payable;
use App\Commerce\Finance\Receivable;
use App\Commerce\Finance\WhatsAppMessage;
use App\Commerce\Orders\Customer;
use App\Commerce\Orders\Order;
use App\Commerce\Returns\OrderReturn;
use App\Platform\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cliente da loja que pede para apagar os dados (LGPD, art. 18). Some tudo que identifica a pessoa; a venda fica com
 * valores e itens, porque a loja precisa dela no financeiro e nos impostos. A nota fiscal já emitida é guardada por lei
 * (art. 16, I) e não muda.
 */
class CustomerEraser
{
    public const NAME = 'Cliente removido';

    /** O que ainda depende dos dados da pessoa (null = pode apagar). */
    public function pending(Customer $customer): ?string
    {
        $orders = Order::where('customer_id', $customer->id);

        return match (true) {
            (clone $orders)->whereNotIn('status', ['completed', 'canceled'])->exists() => 'Há pedido em andamento. Conclua ou cancele antes.',
            OrderReturn::whereIn('order_id', (clone $orders)->select('id'))->where(fn ($q) => $q->where('status', 'requested')
                ->orWhereHas('payable', fn ($p) => $p->where('status', 'aberto')))->exists() => 'Há devolução para resolver ou dinheiro para devolver.',
            Receivable::open()->where('customer_id', $customer->id)->exists() => 'Há conta em aberto. Receba ou cancele antes.',
            Consignment::where('customer_id', $customer->id)->where('status', 'aberta')->exists() => 'Há maleta com a pessoa. Faça o acerto antes.',
            default => null,
        };
    }

    public function erase(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {
            $customer = Customer::lockForUpdate()->findOrFail($customer->id);
            if ($customer->erased_at) {
                return;
            }
            if ($reason = $this->pending($customer)) {
                throw ValidationException::withMessages(['erase' => $reason]);
            }

            $orders = Order::where('customer_id', $customer->id)->pluck('id');
            Order::whereIn('id', $orders)->update(['shipping_address' => null, 'notes' => null]);
            Review::whereIn('order_id', $orders)->update(['author' => 'Cliente']);
            Payable::whereIn('id', OrderReturn::whereIn('order_id', $orders)->whereNotNull('payable_id')->select('payable_id'))->update(['supplier' => self::NAME]);
            OrderReturn::whereIn('order_id', $orders)->update(['pix_key' => null, 'reason' => null, 'answer' => null]);
            Receivable::where('customer_id', $customer->id)->update(['notes' => null]);
            Consignment::where('customer_id', $customer->id)->update(['notes' => null]);
            WhatsAppMessage::where('customer_id', $customer->id)->delete();
            $customer->forceFill([
                'name' => self::NAME, 'email' => null, 'phone' => null, 'document' => null, 'city' => null, 'state' => null, 'notes' => null,
                'portal_token' => null, 'erased_at' => now(),
            ])->save();
            Audit::record('commerce.customer.erased', subject: $customer);
        });
    }
}
