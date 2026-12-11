<?php

namespace App\Commerce\Fiscal;

/**
 * Provedor fiscal de mentira para os testes: guarda o que o Foxy mandou e responde o que for preparado.
 */
class FakeFiscalProvider implements FiscalProvider
{
    /** @var array<string, array> ref => corpo enviado */
    public array $sent = [];

    /** Resposta do emit: processing (padrão), authorized ou error. */
    public string $emitStatus = 'processing';

    public ?string $emitMessage = null;

    /** @var array<string, array> ref => resposta do status */
    public array $statuses = [];

    public array $canceled = [];

    public function emit(FiscalSettings $settings, string $ref, array $payload): array
    {
        $this->sent[$ref] = $payload;

        return $this->emitStatus === 'authorized' ? $this->authorized($ref) : ['status' => $this->emitStatus, 'message' => $this->emitMessage];
    }

    public function status(FiscalSettings $settings, string $ref): array
    {
        return $this->statuses[$ref] ?? ['status' => 'processing'];
    }

    public function downloadXml(FiscalSettings $settings, string $path): string
    {
        return '<nfeProc><NFe><infNFe Id="NFe'.basename($path, '.xml').'"/></NFe></nfeProc>';
    }

    public function cancel(FiscalSettings $settings, string $ref, string $justification): array
    {
        $this->canceled[$ref] = $justification;

        return ['status' => 'canceled', 'message' => 'Cancelamento homologado'];
    }

    /** Resposta de nota autorizada com chave válida. */
    public function authorized(string $ref, string $number = '15'): array
    {
        $key = '3526121234567800019955001'.str_pad($number, 9, '0', STR_PAD_LEFT).'1'.'00000001';
        $key .= NfeXml::checkDigit($key);

        return ['status' => 'authorized', 'message' => 'Autorizado o uso da NF-e', 'access_key' => $key, 'number' => $number, 'series' => '1',
            'xml_path' => "/arquivos/{$key}.xml", 'danfe_url' => "https://danfe.test/{$key}.pdf"];
    }
}
