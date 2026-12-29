<?php

namespace App\Commerce\Storefront;

use Illuminate\Http\Request;

/** Dados do comprador no fechamento (loja própria e sacola da cidade): endereço em campos e CPF opcional para a nota. */
class Buyer
{
    public const STATES = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA', 'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO'];

    public const NAMES = ['name' => 'nome', 'phone' => 'WhatsApp', 'document' => 'CPF ou CNPJ', 'street' => 'rua', 'number' => 'número', 'complement' => 'complemento',
        'district' => 'bairro', 'city' => 'cidade', 'state' => 'UF', 'zip' => 'CEP', 'delivery' => 'entrega'];

    private const REMEMBER = ['name', 'phone', 'email', 'street', 'number', 'complement', 'district', 'city', 'state', 'zip'];

    /** @param  string[]  $deliveries  entregas escolhidas (chaves de Store::deliveryOptions); retirada não pede endereço */
    public static function rules(array $deliveries, bool $askCity = true): array
    {
        $deliveries = array_filter($deliveries, fn ($d) => is_string($d) && $d !== '' && $d !== 'pickup');
        $address = $deliveries ? 'required' : 'nullable';

        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:10', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'document' => ['nullable', 'string', 'max:20', fn (string $a, mixed $v, \Closure $fail) => self::validDocument((string) $v) ? null : $fail('Confira o CPF ou CNPJ, ou deixe em branco.')],
            'street' => [$address, 'string', 'max:120'],
            'number' => [$address, 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:60'],
            'district' => [$address, 'string', 'max:60'],
            // CEP só é indispensável para postar.
            'zip' => [in_array('shipping', $deliveries, true) ? 'required' : 'nullable', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ] + ($askCity ? ['city' => [$address, 'string', 'max:60'], 'state' => [$address, 'string', 'in:'.implode(',', self::STATES)]] : []);
    }

    /** O CPF não fica na sessão. */
    public static function remember(Request $request, array $data): void
    {
        $request->session()->put('commerce_buyer', array_intersect_key($data, array_flip(self::REMEMBER)));
    }

    /** Só números (CPF) ou letras e números (CNPJ novo). */
    public static function document(?string $value): ?string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $value)) ?: null;
    }

    public static function validDocument(string $value): bool
    {
        $d = (string) self::document($value);
        if (preg_match('/^[0-9A-Z]{12}\d{2}$/', $d)) {
            // CNPJ, também o alfanumérico: cada letra vale o código ASCII menos 48.
            $digit = function (int $length) use ($d) {
                $sum = 0;
                for ($i = 0; $i < $length; $i++) {
                    $sum += (ord($d[$i]) - 48) * (2 + (($length - 1 - $i) % 8));
                }

                return $sum % 11 < 2 ? 0 : 11 - $sum % 11;
            };

            return count_chars($d, 3) !== $d[0] && $digit(12) === (int) $d[12] && $digit(13) === (int) $d[13];
        }
        if (! preg_match('/^\d{11}$/', $d) || count_chars($d, 3) === $d[0]) {
            return false;
        }
        foreach ([9, 10] as $length) {
            $sum = 0;
            for ($i = 0; $i < $length; $i++) {
                $sum += (int) $d[$i] * ($length + 1 - $i);
            }
            if ($sum * 10 % 11 % 10 !== (int) $d[$length]) {
                return false;
            }
        }

        return true;
    }
}
