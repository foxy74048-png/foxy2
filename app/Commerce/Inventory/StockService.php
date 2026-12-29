<?php

namespace App\Commerce\Inventory;

use App\Commerce\Catalog\KitComponent;
use App\Commerce\Catalog\Variant;
use App\Platform\Context\ExecutionContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Única porta para mexer no estoque (docs/09, seção 5). Trava a linha do saldo, grava o movimento e, depois
 * da transação, avisa quem precisa saber (StockChanged). Kit não tem saldo: o movimento vai para cada peça.
 */
class StockService
{
    /** @var array<string, string[]> organização => variantes mudadas, para avisar uma vez só no fim */
    private array $pending = [];

    public function receive(Variant $variant, int $quantity, ?string $reason = null): void
    {
        $this->guardNotKit($variant, 'dar entrada');
        $this->apply($variant, 'entrada', $this->positive($quantity), 0, null, $reason);
    }

    public function remove(Variant $variant, int $quantity, ?string $reason = null): void
    {
        $this->guardNotKit($variant, 'dar saída');
        $this->apply($variant, 'saida', -$this->positive($quantity), 0, null, $reason);
    }

    /** Contagem física: o saldo passa a ser o número contado; o movimento guarda a diferença. */
    public function count(Variant $variant, int $counted, ?string $reason = null): void
    {
        $this->guardNotKit($variant, 'contar');
        if ($counted < 0) {
            throw ValidationException::withMessages(['quantity' => 'A contagem não pode ser negativa.']);
        }

        DB::transaction(function () use ($variant, $counted, $reason) {
            $level = $this->lockedLevel($variant);
            $this->apply($variant, 'ajuste', $counted - $level->on_hand, 0, null, $reason);
        });
    }

    /** Venda: baixa o físico; se vinha de reserva (loja própria), solta a reserva junto. */
    public function sell(Variant $variant, int $quantity, ?string $orderId = null, bool $fromReservation = false): void
    {
        $quantity = $this->positive($quantity);
        $this->apply($variant, 'venda', -$quantity, $fromReservation ? -$quantity : 0, $orderId);
    }

    /** Devolve ao estoque (pedido cancelado depois da baixa, ou devolução do cliente). */
    public function restock(Variant $variant, int $quantity, ?string $orderId = null, string $type = 'cancelamento'): void
    {
        $this->apply($variant, in_array($type, ['cancelamento', 'devolucao', 'troca'], true) ? $type : 'cancelamento', $this->positive($quantity), 0, $orderId);
    }

    /** Acerto ligado a um pedido (peça que voltou com defeito vira perda). Vale também para kit: mexe em cada peça. */
    public function correct(Variant $variant, int $change, string $reason): void
    {
        $this->apply($variant, $change < 0 ? 'saida' : 'entrada', $change, 0, null, $reason);
    }

    public function reserve(Variant $variant, int $quantity, ?string $orderId = null, ?string $reason = null): void
    {
        $this->apply($variant, 'reserva', 0, $this->positive($quantity), $orderId, $reason);
    }

    public function release(Variant $variant, int $quantity, ?string $orderId = null, ?string $reason = null): void
    {
        $this->apply($variant, 'liberacao', 0, -$this->positive($quantity), $orderId, $reason);
    }

    /**
     * Confere, com os saldos travados, se dá para atender tudo junto (soma variantes repetidas e as peças dos kits).
     * Chamar dentro da transação que vai reservar: assim duas pessoas não levam a mesma última peça.
     *
     * @param  array<int, array{variant: Variant, quantity: int}>  $lines
     */
    public function assertAvailable(array $lines, string $field = 'quantity'): void
    {
        $needed = [];
        $names = [];
        foreach ($lines as $line) {
            $variant = $line['variant'];
            $pieces = $variant->is_kit
                ? KitComponent::where('kit_variant_id', $variant->id)->get()->map(fn (KitComponent $c) => [$c->component_variant_id, $c->quantity])->all()
                : [[$variant->id, 1]];
            if ($pieces === []) {
                throw ValidationException::withMessages([$field => "O kit {$variant->sku} não tem peças."]);
            }
            foreach ($pieces as [$id, $each]) {
                $needed[$id] = ($needed[$id] ?? 0) + $each * (int) $line['quantity'];
                $names[$id][] = $variant->fullName();
            }
        }
        ksort($needed); // sempre na mesma ordem: duas compras simultâneas não se travam uma à outra
        foreach ($needed as $id => $quantity) {
            $available = StockLevel::where('variant_id', $id)->lockForUpdate()->first()?->available() ?? 0;
            if ($available < $quantity) {
                $name = implode(' e ', array_unique($names[$id]));
                throw ValidationException::withMessages([$field => $available > 0 ? "{$name}: não temos mais essa quantidade. Ajuste o carrinho." : "{$name}: esgotou agora há pouco."]);
            }
        }
    }

    /** Pagamento confirmado: baixa exatamente as peças que o pedido reservou (mesmo se o kit mudou depois). */
    public function sellReserved(string $orderId): void
    {
        foreach ($this->netByVariant($orderId) as [$variant, , $reserved]) {
            if ($reserved > 0) {
                $this->apply($variant, 'venda', -$reserved, -$reserved, $orderId);
            }
        }
    }

    /** Cancelamento: desfaz o que este pedido fez no estoque, peça por peça, pelo histórico de movimentos. */
    public function undo(string $orderId): void
    {
        foreach ($this->netByVariant($orderId) as [$variant, $onHand, $reserved]) {
            if ($reserved > 0) {
                $this->apply($variant, 'liberacao', 0, -$reserved, $orderId);
            }
            if ($onHand < 0) {
                $this->apply($variant, 'cancelamento', -$onHand, 0, $orderId);
            }
        }
    }

    /** @return array<int, array{0: Variant, 1: int, 2: int}> variante, saldo que o pedido mexeu, reserva que ainda segura */
    private function netByVariant(string $orderId): array
    {
        $net = StockMovement::where('order_id', $orderId)->orderBy('variant_id')->groupBy('variant_id')
            ->selectRaw('variant_id, sum(quantity) as on_hand, sum(reserved_change) as reserved')->toBase()->get();
        $variants = Variant::whereIn('id', $net->pluck('variant_id'))->get()->keyBy('id');

        return $net->filter(fn ($n) => $variants->has($n->variant_id))->map(fn ($n) => [$variants[$n->variant_id], (int) $n->on_hand, (int) $n->reserved])->values()->all();
    }

    public function setMinimum(Variant $variant, ?int $minimum): void
    {
        $this->guardNotKit($variant, 'definir estoque mínimo');
        StockLevel::firstOrCreate(['variant_id' => $variant->id])->update(['min_stock' => $minimum]);
    }

    /**
     * Disponível de cada variante (kit = quantos kits as peças permitem montar, nunca negativo).
     *
     * @param  Collection<int, Variant>  $variants
     * @return array<string, int>
     */
    public function availability(Collection $variants, bool $manyStores = false): array
    {
        // $manyStores: só o catálogo da cidade usa, com variantes que ele já filtrou (docs/09, Commerce da Cidade).
        $read = fn (string $model) => $manyStores ? $model::withoutGlobalScopes() : $model::query();
        $kitIds = $variants->where('is_kit', true)->pluck('id');
        $components = $read(KitComponent::class)->whereIn('kit_variant_id', $kitIds)->get()->groupBy('kit_variant_id');
        $ids = $variants->pluck('id')->merge($components->flatten()->pluck('component_variant_id'))->unique();
        $levels = $read(StockLevel::class)->whereIn('variant_id', $ids)->get()->keyBy('variant_id');
        $available = fn (string $id) => $levels->get($id)?->available() ?? 0;

        $result = [];
        foreach ($variants as $variant) {
            if (! $variant->is_kit) {
                $result[$variant->id] = $available($variant->id);

                continue;
            }

            $pieces = $components->get($variant->id, collect());
            $result[$variant->id] = $pieces->isEmpty() ? 0 : max(0, (int) $pieces->min(
                fn (KitComponent $c) => intdiv(max(0, $available($c->component_variant_id)), max(1, $c->quantity))
            ));
        }

        return $result;
    }

    private function apply(Variant $variant, string $type, int $onHandChange, int $reservedChange, ?string $orderId, ?string $reason = null): void
    {
        if ($variant->is_kit) {
            $pieces = KitComponent::with('component')->where('kit_variant_id', $variant->id)->get();
            if ($pieces->isEmpty()) {
                throw ValidationException::withMessages(['quantity' => "O kit {$variant->sku} não tem peças."]);
            }

            DB::transaction(function () use ($pieces, $type, $onHandChange, $reservedChange, $orderId, $variant) {
                foreach ($pieces as $piece) {
                    $this->apply($piece->component, $type, $onHandChange * $piece->quantity, $reservedChange * $piece->quantity, $orderId, "kit {$variant->sku}");
                }
            });

            return;
        }

        $context = ExecutionContext::current();

        DB::transaction(function () use ($variant, $type, $onHandChange, $reservedChange, $orderId, $reason, $context) {
            $level = $this->lockedLevel($variant);
            $level->on_hand += $onHandChange;
            $level->reserved = max(0, $level->reserved + $reservedChange);
            $level->save();

            StockMovement::create([
                'variant_id' => $variant->id,
                'type' => $type,
                'quantity' => $onHandChange,
                'reserved_change' => $reservedChange,
                'on_hand_after' => $level->on_hand,
                'order_id' => $orderId,
                'reason' => $reason ? mb_substr($reason, 0, 255) : null,
                'user_id' => $context->principalType === ExecutionContext::PRINCIPAL_USER ? $context->principalId : null,
            ]);
        });

        $this->notifyAfterCommit($variant);
    }

    private function lockedLevel(Variant $variant): StockLevel
    {
        StockLevel::firstOrCreate(['variant_id' => $variant->id]);

        return StockLevel::where('variant_id', $variant->id)->lockForUpdate()->firstOrFail();
    }

    /** Junta as variantes mudadas e avisa uma vez, com os kits que usam essas peças, quando tudo gravar. */
    private function notifyAfterCommit(Variant $variant): void
    {
        $organizationId = $variant->organization_id;
        $first = ! isset($this->pending[$organizationId]);
        $this->pending[$organizationId][] = $variant->id;

        if ($first) {
            DB::afterCommit(function () use ($organizationId) {
                $ids = array_values(array_unique($this->pending[$organizationId] ?? []));
                unset($this->pending[$organizationId]);
                $kits = KitComponent::whereIn('component_variant_id', $ids)->pluck('kit_variant_id')->all();
                StockChanged::dispatch($organizationId, array_values(array_unique([...$ids, ...$kits])));
            });
        }
    }

    private function guardNotKit(Variant $variant, string $action): void
    {
        if ($variant->is_kit) {
            throw ValidationException::withMessages(['quantity' => "Não dá para {$action} num kit: o estoque do kit vem das peças."]);
        }
    }

    private function positive(int $quantity): int
    {
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'A quantidade precisa ser maior que zero.']);
        }

        return $quantity;
    }
}
