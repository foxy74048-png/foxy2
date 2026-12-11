<?php

namespace App\Commerce\Fiscal;

use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuração fiscal da loja para emitir NF-e pelo provedor (uma por loja). O token do provedor fica
 * criptografado e nunca vai para a tela. Dados do emitente (razão social, endereço, IE, certificado A1)
 * ficam cadastrados no próprio provedor.
 */
class FiscalSettings extends Model
{
    use BelongsToOrganization, HasUlids;

    public const PROVIDERS = ['focusnfe' => 'Focus NFe'];

    public const ENVIRONMENTS = ['homologacao' => 'Homologação (teste, sem valor fiscal)', 'producao' => 'Produção (vale de verdade)'];

    /** Origem da mercadoria (tabela da NF-e). */
    public const ORIGINS = [
        '0' => '0 – Nacional', '1' => '1 – Estrangeira, importação direta', '2' => '2 – Estrangeira, comprada no mercado interno',
        '3' => '3 – Nacional, mais de 40% importado', '4' => '4 – Nacional, processo produtivo básico', '5' => '5 – Nacional, até 40% importado',
        '6' => '6 – Estrangeira direta, sem similar (CAMEX)', '7' => '7 – Estrangeira interna, sem similar (CAMEX)', '8' => '8 – Nacional, mais de 70% importado',
    ];

    protected $table = 'commerce_fiscal_settings';

    protected $fillable = ['provider', 'environment', 'token', 'cnpj', 'state', 'regime', 'csosn', 'pis_cofins_cst', 'cfop_inside', 'cfop_outside', 'nature', 'send_to_channel'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'send_to_channel' => 'boolean'];
    }

    public static function current(): ?self
    {
        return self::first();
    }

    /** O que falta para emitir (vazio = pronto). */
    public function problems(): array
    {
        return array_values(array_filter([
            blank($this->token) ? 'o token do provedor fiscal' : null,
            strlen((string) $this->cnpj) !== 14 ? 'o CNPJ da loja' : null,
            strlen((string) $this->state) !== 2 ? 'a UF da loja' : null,
            $this->regime !== 'simples' ? 'regime Simples Nacional (outros regimes ainda não: fale com o suporte)' : null,
        ]));
    }

    public function isReady(): bool
    {
        return $this->problems() === [];
    }
}
