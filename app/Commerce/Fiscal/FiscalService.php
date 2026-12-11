<?php

namespace App\Commerce\Fiscal;

use App\Commerce\Channels\AcceptsInvoices;
use App\Commerce\Channels\ChannelError;
use App\Commerce\Channels\Channels;
use App\Commerce\Orders\Order;
use App\Platform\Audit\Audit;
use App\Platform\Files\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Emissão de NF-e (modelo 55) pelo provedor fiscal (docs/09, seção 14). Só Simples Nacional por enquanto
 * (CSOSN configurável). Fluxo: conferir dados → mandar (processando) → consultar até autorizar → guardar o XML
 * → mandar ao marketplace do pedido. Uma nota que vale por pedido; recusada pode ser corrigida e emitida de novo.
 */
class FiscalService
{
    /**
     * O que falta para emitir a nota deste pedido (vazio = pode emitir).
     *
     * @return string[]
     */
    public function problems(Order $order, ?FiscalSettings $settings): array
    {
        $order->loadMissing('items.product', 'customer');
        $problems = [];
        if (! $settings) {
            return ['Configure a nota fiscal da loja em Nota fiscal (provedor, token e CNPJ).'];
        }
        foreach ($settings->problems() as $missing) {
            $problems[] = 'Na configuração da nota fiscal, falta '.$missing.'.';
        }
        if (! in_array($order->status, Order::SOLD, true)) {
            $problems[] = 'A nota só sai para pedido pago.';
        }
        if ($order->invoices()->exists()) {
            $problems[] = 'Este pedido já tem nota.';
        }
        $document = preg_replace('/\D/', '', (string) $order->customer?->document);
        if (! in_array(strlen($document), [11, 14], true)) {
            $problems[] = 'Falta o CPF ou CNPJ do comprador.';
        }
        $a = $order->shipping_address ?? [];
        $missing = collect(['street' => 'rua', 'number' => 'número', 'district' => 'bairro', 'city' => 'cidade', 'state' => 'UF', 'zip' => 'CEP'])
            ->filter(fn ($label, $key) => blank($a[$key] ?? null))->values();
        if ($missing->isNotEmpty()) {
            $problems[] = 'Endereço do comprador incompleto: falta '.$missing->implode(', ').'.';
        }
        foreach ($order->items as $item) {
            if (! preg_match('/^\d{8}$/', (string) $item->product?->spec('ncm'))) {
                $problems[] = "Falta o NCM do produto {$item->name} (Produtos › editar › Dados para envio e nota).";
            }
        }

        return array_values(array_unique($problems));
    }

    /** Manda a nota do pedido ao provedor. Devolve o documento (processando, autorizado ou recusado). */
    public function emit(Order $order): FiscalDocument
    {
        $settings = FiscalSettings::current();
        if ($problems = $this->problems($order, $settings)) {
            throw ValidationException::withMessages(['fiscal' => implode(' ', $problems)]);
        }

        $attempt = $order->fiscalDocuments()->where('source', 'foxy')->count() + 1;
        $ref = Str::lower(substr($order->organization_id, -10)).'-'.$order->number.'-'.$attempt;
        $document = FiscalDocument::create(['order_id' => $order->id, 'source' => 'foxy', 'status' => 'processing', 'provider_ref' => $ref, 'total_cents' => $order->total_cents]);

        try {
            $result = FiscalProviders::for($settings)->emit($settings, $ref, $this->payload($order, $settings));
        } catch (FiscalError $e) {
            $document->update(['status' => 'error', 'error' => $e->getMessage()]);

            return $document;
        }
        Audit::record('commerce.fiscal.emitted', subject: $document, metadata: ['order' => $order->number, 'ref' => $ref]);
        $this->apply($document, $result, $settings);

        return $document->fresh();
    }

    /** Consulta a nota que está processando. */
    public function refresh(FiscalDocument $document): FiscalDocument
    {
        $settings = FiscalSettings::current();
        if ($document->status !== 'processing' || ! $settings || ! $document->provider_ref) {
            return $document;
        }
        $this->apply($document, FiscalProviders::for($settings)->status($settings, $document->provider_ref), $settings);

        return $document->fresh();
    }

    public function cancel(FiscalDocument $document, string $justification): void
    {
        $settings = FiscalSettings::current();
        if ($document->source !== 'foxy' || $document->status !== 'authorized' || ! $settings) {
            throw ValidationException::withMessages(['fiscal' => 'Só dá para cancelar aqui a nota autorizada que o Foxy emitiu.']);
        }
        $justification = trim($justification);
        if (mb_strlen($justification) < 15) {
            throw ValidationException::withMessages(['justification' => 'A SEFAZ pede o motivo do cancelamento com pelo menos 15 letras.']);
        }

        $result = FiscalProviders::for($settings)->cancel($settings, $document->provider_ref, mb_substr($justification, 0, 255));
        if ($result['status'] !== 'canceled') {
            throw ValidationException::withMessages(['fiscal' => 'Cancelamento recusado: '.($result['message'] ?? 'sem motivo informado').' (o prazo costuma ser de 24 h após a autorização).']);
        }
        $document->update(['status' => 'canceled', 'error' => null]);
        Audit::record('commerce.fiscal.canceled', subject: $document, metadata: ['justification' => $justification]);
    }

    /** Manda o XML autorizado ao marketplace do pedido (quando o canal aceita). */
    public function sendToChannel(FiscalDocument $document): bool
    {
        $order = $document->order()->with('connection')->first();
        if ($document->status !== 'authorized' || ! $document->xml_file_id || ! $order?->connection || ! Channels::available($order->connection->channel)) {
            return false;
        }
        $connector = Channels::connector($order->connection->channel);
        if (! $connector instanceof AcceptsInvoices) {
            return false;
        }

        try {
            $xml = \Illuminate\Support\Facades\Storage::disk($document->xml->disk)->get($document->xml->path);
            $connector->uploadInvoice($order->connection, $order, (string) $xml);
        } catch (ChannelError $e) {
            $document->update(['channel_error' => $e->getMessage()]);

            return false;
        }
        $document->update(['sent_to_channel_at' => now(), 'channel_error' => null]);
        Audit::record('commerce.fiscal.sent_to_channel', subject: $document, metadata: ['channel' => $order->connection->channel]);

        return true;
    }

    /**
     * Corpo da nota no formato do provedor (Focus NFe). Desconto rateado entre os itens; frete no total.
     */
    public function payload(Order $order, FiscalSettings $settings): array
    {
        $order->loadMissing('items.product', 'items.variant', 'customer');
        $a = $order->shipping_address ?? [];
        $document = preg_replace('/\D/', '', (string) $order->customer?->document);
        $inside = strtoupper((string) ($a['state'] ?? '')) === strtoupper((string) $settings->state);
        $cfop = $inside ? $settings->cfop_inside : $settings->cfop_outside;

        $items = [];
        $discountLeft = $order->discount_cents;
        $count = $order->items->count();
        foreach ($order->items->values() as $i => $item) {
            $gross = $item->unit_price_cents * $item->quantity;
            $discount = $i === $count - 1 ? $discountLeft : (int) floor($order->discount_cents * $gross / max(1, $order->subtotal_cents));
            $discountLeft -= $discount;
            $gtin = $item->variant?->gtin ?: 'SEM GTIN';
            $items[] = array_filter([
                'numero_item' => $i + 1,
                'codigo_produto' => $item->sku,
                'descricao' => Str::limit($item->name, 120, ''),
                'cfop' => $cfop,
                'codigo_ncm' => $item->product?->spec('ncm'),
                'cest' => $item->product?->spec('cest'),
                'codigo_barras_comercial' => $gtin,
                'codigo_barras_tributavel' => $gtin,
                'unidade_comercial' => 'UN',
                'quantidade_comercial' => $item->quantity,
                'valor_unitario_comercial' => $this->money($item->unit_price_cents),
                'unidade_tributavel' => 'UN',
                'quantidade_tributavel' => $item->quantity,
                'valor_unitario_tributavel' => $this->money($item->unit_price_cents),
                'valor_bruto' => $this->money($gross),
                'valor_desconto' => $discount > 0 ? $this->money($discount) : null,
                'inclui_no_total' => 1,
                'icms_origem' => (int) ($item->product?->spec('origin') ?? 0),
                'icms_situacao_tributaria' => $settings->csosn,
                'pis_situacao_tributaria' => $settings->pis_cofins_cst,
                'cofins_situacao_tributaria' => $settings->pis_cofins_cst,
            ], fn ($v) => $v !== null && $v !== '');
        }

        $pickup = in_array($order->shipping_method, ['retirada', null], true) && $order->channel === 'balcao';

        return array_filter([
            'natureza_operacao' => $settings->nature,
            'data_emissao' => now()->toIso8601String(),
            'tipo_documento' => 1,
            'local_destino' => $inside ? 1 : 2,
            'finalidade_emissao' => 1,
            'consumidor_final' => 1,
            'presenca_comprador' => $order->channel === 'balcao' ? 1 : 2,
            'cnpj_emitente' => $settings->cnpj,
            'nome_destinatario' => Str::limit($a['name'] ?? $order->customer?->name ?? 'Consumidor', 60, ''),
            'cpf_destinatario' => strlen($document) === 11 ? $document : null,
            'cnpj_destinatario' => strlen($document) === 14 ? $document : null,
            'indicador_inscricao_estadual_destinatario' => 9,
            'logradouro_destinatario' => $a['street'] ?? null,
            'numero_destinatario' => $a['number'] ?? null,
            'complemento_destinatario' => $a['complement'] ?? null,
            'bairro_destinatario' => $a['district'] ?? null,
            'municipio_destinatario' => $a['city'] ?? null,
            'uf_destinatario' => strtoupper((string) ($a['state'] ?? '')),
            'cep_destinatario' => preg_replace('/\D/', '', (string) ($a['zip'] ?? '')),
            'telefone_destinatario' => preg_replace('/\D/', '', (string) ($a['phone'] ?? $order->customer?->phone ?? '')) ?: null,
            'email_destinatario' => $order->customer?->email,
            'valor_frete' => $order->shipping_cents > 0 ? $this->money($order->shipping_cents) : null,
            'valor_desconto' => $order->discount_cents > 0 ? $this->money($order->discount_cents) : null,
            'valor_produtos' => $this->money($order->subtotal_cents),
            'valor_total' => $this->money($order->total_cents),
            // 9 = sem transporte (retirada no balcão); 0 = frete contratado pela loja/plataforma.
            'modalidade_frete' => $pickup ? 9 : 0,
            'informacoes_adicionais_contribuinte' => trim('Pedido #'.$order->number.($order->external_id ? ' · '.$order->channelLabel().' '.$order->external_id : '')),
            'items' => $items,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function apply(FiscalDocument $document, array $result, FiscalSettings $settings): void
    {
        if ($result['status'] === 'authorized') {
            DB::transaction(function () use ($document, $result, $settings) {
                $file = null;
                if (! empty($result['xml_path'])) {
                    $xml = FiscalProviders::for($settings)->downloadXml($settings, $result['xml_path']);
                    $file = File::storeContent($xml, 'xml', 'application/xml', 'commerce.nfe_xml', 'local', 'commerce/nfe');
                }
                $document->update([
                    'status' => 'authorized', 'error' => null, 'access_key' => $result['access_key'] ?? null, 'number' => $result['number'] ?? null,
                    'series' => $result['series'] ?? null, 'issued_at' => now(), 'xml_file_id' => $file?->id, 'danfe_url' => $result['danfe_url'] ?? null,
                ]);
            });
            Audit::record('commerce.fiscal.authorized', subject: $document, metadata: ['number' => $document->number]);
            if ($settings->send_to_channel) {
                $this->sendToChannel($document->fresh());
            }

            return;
        }

        $document->update(match ($result['status']) {
            'error' => ['status' => 'error', 'error' => $result['message'] ?? 'A SEFAZ recusou a nota.'],
            'canceled' => ['status' => 'canceled'],
            default => ['status' => 'processing'],
        });
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
