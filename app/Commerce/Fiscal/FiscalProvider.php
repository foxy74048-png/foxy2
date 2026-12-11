<?php

namespace App\Commerce\Fiscal;

/**
 * Provedor fiscal que transmite a NF-e à SEFAZ com o certificado do lojista (docs/09, seção 14).
 * Trocar de provedor = escrever outra classe; o resto do Commerce não muda. Erro de comunicação: FiscalError.
 *
 * Resposta padrão (emit/status/cancel):
 * array{status: 'processing'|'authorized'|'error'|'canceled', message?: ?string, access_key?: ?string, number?: ?string,
 *       series?: ?string, issued_at?: ?string, xml_path?: ?string, danfe_url?: ?string}
 */
interface FiscalProvider
{
    /** Manda a nota. $ref = referência única da nota no provedor (a mesma serve para consultar). */
    public function emit(FiscalSettings $settings, string $ref, array $payload): array;

    public function status(FiscalSettings $settings, string $ref): array;

    /** Conteúdo do XML autorizado. */
    public function downloadXml(FiscalSettings $settings, string $path): string;

    public function cancel(FiscalSettings $settings, string $ref, string $justification): array;
}
