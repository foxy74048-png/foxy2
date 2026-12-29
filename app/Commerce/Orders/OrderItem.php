<?php

namespace App\Commerce\Orders;

use App\Commerce\Catalog\Variant;
use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item com snapshot (nome, SKU, preço e custo da hora da venda): mudar o catálogo não muda o passado.
 */
class OrderItem extends Model
{
    use BelongsToOrganization, HasUlids;

    public $timestamps = false;

    protected $table = 'commerce_order_items';

    protected $fillable = ['order_id', 'variant_id', 'product_id', 'sku', 'name', 'quantity', 'unit_price_cents', 'unit_cost_cents', 'total_cents', 'returned_quantity'];

    /** Peças que ficaram com o comprador. */
    public function remaining(): int
    {
        return $this->quantity - (int) $this->returned_quantity;
    }

    public function netCents(): int
    {
        return $this->total_cents - $this->unit_price_cents * (int) $this->returned_quantity;
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(\App\Commerce\Catalog\Product::class);
    }
}
