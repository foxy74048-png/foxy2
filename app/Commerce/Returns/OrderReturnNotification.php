<?php

namespace App\Commerce\Returns;

use App\Commerce\Catalog\Money;
use App\Commerce\Orders\Order;
use App\Commerce\Storefront\PlaceOrder;
use App\Commerce\Stores\Store;
use App\Platform\Memberships\Membership;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifier;

/** E-mails da devolução: o dono fica sabendo do pedido e o comprador recebe a confirmação e a resposta. */
class OrderReturnNotification extends Notification
{
    public function __construct(public string $storeName, public Order $order, public ?OrderReturn $return, public string $url, public bool $forOwner) {}

    /** Já está gravado: e-mail que falha não derruba a página. $return nulo = o comprador cancelou antes de pagar. */
    public static function dispatchFor(Store $store, Order $order, ?OrderReturn $return): void
    {
        if ($store->isDemo()) {
            return;
        }
        rescue(function () use ($store, $order, $return) {
            if (! $return || $return->status === 'requested') {
                $owner = Membership::active()->where('organization_id', $store->organization_id)->where('role', 'owner')->with('user')->first()?->user;
                $owner?->notify(new self($store->name, $order, $return, route('commerce.orders.show', $order), forOwner: true));
            }
            if ($order->channel === 'loja' && $return?->status !== 'undone' && ($email = $order->customer?->email)) {
                Notifier::route('mail', $email)->notify(new self($store->name, $order, $return, PlaceOrder::url($store, $order), forOwner: false));
            }
        });
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $number = "#{$this->order->number}";
        $mail = (new MailMessage)->salutation($this->forOwner ? 'Foxy Commerce' : $this->storeName);
        [$subject, $lines, $action] = match (true) {
            ! $this->return => ["Pedido {$number} cancelado pelo comprador", ['O pedido foi cancelado antes do pagamento. As peças voltaram a ficar disponíveis.'], 'Ver o pedido'],
            $this->forOwner => ["Pedido de devolução: pedido {$number}", ['Motivo: '.$this->return->kindLabel().'.', 'Combine a volta do produto com o cliente e conclua a devolução na página do pedido.'], 'Responder'],
            $this->return->status === 'requested' => ["Recebemos o seu pedido de devolução ({$number})", ['Recebido em '.$this->return->created_at->format('d/m/Y \à\s H:i').'. Protocolo '.$this->return->protocol().'.', 'A loja vai falar com você para combinar a volta do produto e do dinheiro.'], 'Acompanhar'],
            $this->return->status === 'done' => ["Devolução concluída ({$number})", ['Valor a devolver: '.Money::format($this->return->refund_cents).'.', 'Acompanhe pela página do pedido.'], 'Ver o pedido'],
            default => ["Resposta sobre a devolução ({$number})", ['A loja respondeu: '.$this->return->answer, 'Se não concordar, fale com a loja. Você também pode procurar o Procon.'], 'Ver o pedido'],
        };
        $mail->subject($subject)->greeting('Olá!');
        array_map(fn ($line) => $mail->line($line), $lines);

        return $mail->action($action, $this->url);
    }
}
