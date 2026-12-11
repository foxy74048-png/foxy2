<?php

namespace App\Commerce\Fiscal;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Focus NFe (API v2): POST /v2/nfe?ref=, GET /v2/nfe/{ref}, DELETE /v2/nfe/{ref}. Autenticação básica com o
 * token da empresa (cada loja cadastra a própria empresa e o certificado A1 no painel da Focus).
 * A conferir com a conta real: campos de PIS/COFINS do Simples e modalidade do frete aceitos pela SEFAZ da UF.
 */
class FocusNfeProvider implements FiscalProvider
{
    public const HOSTS = ['producao' => 'https://api.focusnfe.com.br', 'homologacao' => 'https://homologacao.focusnfe.com.br'];

    public function emit(FiscalSettings $settings, string $ref, array $payload): array
    {
        $response = $this->send(fn () => $this->http($settings)->post('/v2/nfe?ref='.urlencode($ref), $payload));
        if ($response->status() === 422 && ($response->json('codigo') === 'already_processed' || str_contains((string) $response->json('mensagem'), 'já'))) {
            return $this->status($settings, $ref); // reenvio da mesma referência: vale a que já existe
        }
        if ($response->failed()) {
            return ['status' => 'error', 'message' => $this->errorMessage($response)];
        }

        return $this->translate($response->json() ?? [], $settings);
    }

    public function status(FiscalSettings $settings, string $ref): array
    {
        $response = $this->send(fn () => $this->http($settings)->get('/v2/nfe/'.urlencode($ref), ['completa' => 0]));
        if ($response->failed()) {
            throw new FiscalError('Focus NFe: '.$this->errorMessage($response));
        }

        return $this->translate($response->json() ?? [], $settings);
    }

    public function downloadXml(FiscalSettings $settings, string $path): string
    {
        $response = $this->send(fn () => $this->http($settings)->accept('application/xml')->get('/'.ltrim($path, '/')));
        if ($response->failed()) {
            throw new FiscalError('Focus NFe: não deu para baixar o XML ('.$response->status().').');
        }

        return $response->body();
    }

    public function cancel(FiscalSettings $settings, string $ref, string $justification): array
    {
        $response = $this->send(fn () => $this->http($settings)->delete('/v2/nfe/'.urlencode($ref), ['justificativa' => $justification]));
        if ($response->failed()) {
            return ['status' => 'error', 'message' => $this->errorMessage($response)];
        }
        $data = $response->json() ?? [];

        return ($data['status'] ?? '') === 'cancelado'
            ? ['status' => 'canceled', 'message' => $data['mensagem_sefaz'] ?? null]
            : ['status' => 'error', 'message' => $data['mensagem_sefaz'] ?? $data['mensagem'] ?? 'Cancelamento recusado.'];
    }

    private function translate(array $data, FiscalSettings $settings): array
    {
        $status = match ($data['status'] ?? '') {
            'autorizado' => 'authorized',
            'cancelado' => 'canceled',
            'erro_autorizacao', 'denegado' => 'error',
            default => 'processing',
        };

        return [
            'status' => $status,
            'message' => $data['mensagem_sefaz'] ?? $data['mensagem'] ?? null,
            'access_key' => isset($data['chave_nfe']) ? preg_replace('/\D/', '', (string) $data['chave_nfe']) : null,
            'number' => isset($data['numero']) ? (string) $data['numero'] : null,
            'series' => isset($data['serie']) ? (string) $data['serie'] : null,
            'xml_path' => $data['caminho_xml_nota_fiscal'] ?? null,
            // O DANFE (PDF) fica no servidor da Focus; o caminho vem relativo.
            'danfe_url' => isset($data['caminho_danfe']) ? (Str::startsWith($data['caminho_danfe'], 'http') ? $data['caminho_danfe']
                : (self::HOSTS[$settings->environment] ?? self::HOSTS['homologacao']).'/'.ltrim($data['caminho_danfe'], '/')) : null,
        ];
    }

    private function errorMessage(Response $response): string
    {
        $json = $response->json() ?? [];
        $errors = collect($json['erros'] ?? [])->map(fn ($e) => trim(($e['campo'] ?? '').': '.($e['mensagem'] ?? ''), ': '))->filter()->implode(' · ');

        return Str::limit($errors ?: ($json['mensagem'] ?? 'erro '.$response->status()), 1500);
    }

    private function http(FiscalSettings $settings): PendingRequest
    {
        return Http::baseUrl(self::HOSTS[$settings->environment] ?? self::HOSTS['homologacao'])
            ->withBasicAuth((string) $settings->token, '')->acceptJson()->asJson()->timeout(30);
    }

    private function send(callable $call): Response
    {
        try {
            return $call();
        } catch (ConnectionException) {
            throw new FiscalError('Não conseguimos falar com a Focus NFe agora. Tente de novo em alguns minutos.');
        }
    }
}
