<?php

namespace App\Commerce\Http;

use App\Commerce\Catalog\Money;
use App\Commerce\Fiscal\FiscalDocument;
use App\Commerce\Fiscal\FiscalService;
use App\Commerce\Fiscal\FiscalSettings;
use App\Commerce\Orders\Customer;
use App\Commerce\Fiscal\NfeXml;
use App\Commerce\Orders\Order;
use App\Platform\Audit\Audit;
use App\Platform\Files\File;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Nota fiscal do pedido emitida fora do Foxy: XML anexado ou chave digitada. O XML fica em disco privado
 * (tem dados do comprador) e só sai pela rota autenticada.
 */
class FiscalController
{
    public function store(Request $request, Order $order): RedirectResponse
    {
        $request->validate([
            'xml' => ['nullable', 'file', 'max:2048', 'mimetypes:text/xml,application/xml,text/plain'],
            'access_key' => ['nullable', 'string', 'max:60'],
            'number' => ['nullable', 'string', 'max:20'],
        ], [], ['xml' => 'arquivo XML', 'access_key' => 'chave de acesso']);

        if ($request->hasFile('xml')) {
            $data = NfeXml::parse((string) file_get_contents($request->file('xml')->getRealPath()));
        } else {
            $key = NfeXml::normalizeKey($request->input('access_key'));
            if (! NfeXml::validKey($key)) {
                throw ValidationException::withMessages(['access_key' => 'Chave inválida: são 44 números e o último confere os outros. Copie do DANFE ou do XML.']);
            }
            $data = ['access_key' => $key, 'number' => $request->input('number') ?: ltrim(substr($key, 25, 9), '0'), 'series' => ltrim(substr($key, 22, 3), '0') ?: '0', 'issued_at' => null, 'total_cents' => null];
        }

        if (FiscalDocument::where('access_key', $data['access_key'])->exists()) {
            throw ValidationException::withMessages(['access_key' => 'Esta nota já está ligada a um pedido da loja.']);
        }

        $document = DB::transaction(function () use ($request, $order, $data) {
            $file = $request->hasFile('xml') ? File::store($request->file('xml'), 'commerce.nfe_xml', 'local', 'commerce/nfe') : null;

            return FiscalDocument::create($data + ['order_id' => $order->id, 'source' => 'manual', 'xml_file_id' => $file?->id]);
        });
        Audit::record('commerce.fiscal.attached', subject: $document, metadata: ['order' => $order->number]);

        $warning = $data['total_cents'] !== null && $data['total_cents'] !== $order->total_cents
            ? ' Atenção: o valor da nota ('.Money::format($data['total_cents']).') é diferente do total do pedido.' : '';

        return back()->with('status', 'Nota '.$document->number.' ligada ao pedido.'.$warning);
    }

    public function download(Order $order, string $document): StreamedResponse
    {
        $document = FiscalDocument::where('order_id', $order->id)->whereNotNull('xml_file_id')->with('xml')->findOrFail($document);

        return Storage::disk($document->xml->disk)->download($document->xml->path, 'NFe'.$document->access_key.'.xml');
    }

    public function destroy(Order $order, string $document): RedirectResponse
    {
        $document = FiscalDocument::where('order_id', $order->id)->findOrFail($document);
        if ($document->source === 'foxy' && $document->isActive()) {
            throw ValidationException::withMessages(['fiscal' => 'Nota emitida pelo Foxy não se desliga: cancele a nota (se ainda estiver no prazo).']);
        }
        DB::transaction(function () use ($document) {
            $file = $document->xml;
            $document->delete();
            $file?->purge();
        });
        Audit::record('commerce.fiscal.removed', subject: $document);

        return back()->with('status', 'Nota desligada do pedido.');
    }

    /** Emite a NF-e do pedido pelo provedor fiscal da loja. */
    public function emit(Order $order, FiscalService $fiscal): RedirectResponse
    {
        $document = $fiscal->emit($order);

        return back()->with('status', match ($document->status) {
            'authorized' => "NF-e {$document->number} autorizada.",
            'error' => 'A nota foi recusada: veja o motivo abaixo, corrija e emita de novo.',
            default => 'Nota enviada. A SEFAZ costuma autorizar em poucos segundos; a situação atualiza sozinha.',
        });
    }

    /** Emite as notas dos pedidos marcados na expedição; os que não puderem ficam listados. */
    public function emitMany(Request $request, FiscalService $fiscal): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['string', 'max:30']], ['ids.required' => 'Marque pelo menos um pedido.'])['ids'];
        $settings = FiscalSettings::current();
        $sent = 0;
        $skipped = [];
        foreach (Order::whereIn('id', $ids)->orderBy('number')->get() as $order) {
            if ($problems = $fiscal->problems($order, $settings)) {
                $skipped[] = "#{$order->number}: ".$problems[0];

                continue;
            }
            $fiscal->emit($order);
            $sent++;
        }

        $redirect = back()->with('status', "{$sent} nota(s) enviada(s) para autorizar.");

        return $skipped ? $redirect->withErrors(['fiscal' => 'Sem nota: '.implode(' · ', array_slice($skipped, 0, 10)).(count($skipped) > 10 ? ' …' : '')]) : $redirect;
    }

    public function refresh(Order $order, string $document, FiscalService $fiscal): RedirectResponse
    {
        $document = $fiscal->refresh(FiscalDocument::where('order_id', $order->id)->findOrFail($document));

        return back()->with('status', 'Situação da nota: '.$document->statusLabel().'.');
    }

    public function cancel(Request $request, Order $order, string $document, FiscalService $fiscal): RedirectResponse
    {
        $data = $request->validate(['justification' => ['required', 'string', 'max:255']], [], ['justification' => 'motivo']);
        $fiscal->cancel(FiscalDocument::where('order_id', $order->id)->findOrFail($document), $data['justification']);

        return back()->with('status', 'Nota cancelada na SEFAZ.');
    }

    public function sendToChannel(Order $order, string $document, FiscalService $fiscal): RedirectResponse
    {
        $document = FiscalDocument::where('order_id', $order->id)->findOrFail($document);

        return $fiscal->sendToChannel($document)
            ? back()->with('status', 'Nota enviada ao '.$order->channelLabel().'.')
            : back()->withErrors(['fiscal' => $document->fresh()->channel_error ?: 'Este canal não recebe a nota pelo Foxy.']);
    }

    /** CPF/CNPJ e endereço do comprador, que a nota exige. */
    public function buyerData(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'document' => ['required', 'string', 'max:20', function ($attribute, $value, $fail) {
                if (! in_array(strlen(preg_replace('/\D/', '', $value)), [11, 14], true)) {
                    $fail('CPF tem 11 números e CNPJ tem 14.');
                }
            }],
            'name' => ['nullable', 'string', 'max:120'],
            'street' => ['required', 'string', 'max:120'],
            'number' => ['required', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:60'],
            'district' => ['required', 'string', 'max:60'],
            'city' => ['required', 'string', 'max:60'],
            'state' => ['required', 'string', 'size:2'],
            'zip' => ['required', 'string', 'max:10'],
        ], [], ['document' => 'CPF/CNPJ', 'street' => 'rua', 'number' => 'número', 'district' => 'bairro', 'city' => 'cidade', 'state' => 'UF', 'zip' => 'CEP']);

        DB::transaction(function () use ($order, $data) {
            $document = preg_replace('/\D/', '', $data['document']);
            $customer = $order->customer ?? Customer::create(['name' => $data['name'] ?: 'Consumidor']);
            $customer->update(['document' => $document]);
            $order->update([
                'customer_id' => $customer->id,
                'shipping_address' => array_merge($order->shipping_address ?? [], array_filter([
                    'name' => $data['name'] ?? null, 'street' => $data['street'], 'number' => $data['number'], 'complement' => $data['complement'] ?? null,
                    'district' => $data['district'], 'city' => $data['city'], 'state' => strtoupper($data['state']), 'zip' => preg_replace('/\D/', '', $data['zip']),
                ], fn ($v) => filled($v))),
            ]);
            Audit::record('commerce.order.buyer_fiscal_data', subject: $order);
        });

        return back()->with('status', 'Dados do comprador salvos.');
    }
}
