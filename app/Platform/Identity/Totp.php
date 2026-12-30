<?php

namespace App\Platform\Identity;

/** Código de 6 dígitos que muda a cada 30 s (RFC 6238), o mesmo do Google Authenticator. */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    public static function generateSecret(): string
    {
        // 32 letras de 5 bits = 160 bits, o tamanho recomendado para SHA-1.
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 32)));
    }

    public static function currentStep(): int
    {
        return intdiv(now()->getTimestamp(), self::PERIOD);
    }

    public static function codeAt(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Aceita 30 s de diferença no relógio. Devolve o "passo" do código certo, ou null. */
    public static function matchingStep(string $secret, string $code): ?int
    {
        $now = self::currentStep();
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (hash_equals(self::codeAt($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function uri(string $secret, string $issuer, string $account): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?'.http_build_query(
            ['secret' => $secret, 'issuer' => $issuer, 'digits' => 6, 'period' => self::PERIOD], '', '&', PHP_QUERY_RFC3986
        );
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split($secret) as $letter) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $letter)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(
            fn (string $byte) => chr((int) bindec($byte)),
            array_filter(str_split($bits, 8), fn (string $byte) => strlen($byte) === 8)
        ));
    }
}
