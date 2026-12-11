<?php

namespace App\Commerce\Http;

use App\Commerce\Fiscal\FiscalSettings;
use App\Platform\Audit\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Configuração da emissão de NF-e da loja (docs/09, seção 14). O token do provedor só é trocado, nunca mostrado.
 */
class FiscalSettingsController
{
    public function show(): View
    {
        return view('commerce.fiscal-settings', ['settings' => FiscalSettings::current() ?? new FiscalSettings]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(FiscalSettings::PROVIDERS))],
            'environment' => ['required', Rule::in(array_keys(FiscalSettings::ENVIRONMENTS))],
            'token' => ['nullable', 'string', 'max:200'],
            'cnpj' => ['required', 'string', 'max:20', function ($attribute, $value, $fail) {
                if (strlen(preg_replace('/\D/', '', $value)) !== 14) {
                    $fail('O CNPJ tem 14 números.');
                }
            }],
            'state' => ['required', 'string', 'size:2'],
            'csosn' => ['required', Rule::in(['101', '102', '103', '300', '400', '500', '900'])],
            'pis_cofins_cst' => ['required', 'digits:2'],
            'cfop_inside' => ['required', 'digits:4'],
            'cfop_outside' => ['required', 'digits:4'],
            'nature' => ['required', 'string', 'max:60'],
            'send_to_channel' => ['nullable', 'boolean'],
        ], [], ['cnpj' => 'CNPJ', 'state' => 'UF', 'csosn' => 'CSOSN', 'pis_cofins_cst' => 'CST de PIS/COFINS', 'nature' => 'natureza da operação']);

        $settings = FiscalSettings::current() ?? new FiscalSettings;
        $settings->fill([
            'provider' => $data['provider'], 'environment' => $data['environment'], 'cnpj' => preg_replace('/\D/', '', $data['cnpj']),
            'state' => strtoupper($data['state']), 'regime' => 'simples', 'csosn' => $data['csosn'], 'pis_cofins_cst' => $data['pis_cofins_cst'],
            'cfop_inside' => $data['cfop_inside'], 'cfop_outside' => $data['cfop_outside'], 'nature' => $data['nature'],
            'send_to_channel' => $request->boolean('send_to_channel'),
        ]);
        if (filled($data['token'] ?? null)) {
            $settings->token = trim($data['token']);
        }
        $settings->save();
        Audit::record('commerce.fiscal.settings', subject: $settings, metadata: ['environment' => $settings->environment, 'token_changed' => filled($data['token'] ?? null)]);

        return back()->with('status', 'Configuração da nota fiscal salva.');
    }
}
