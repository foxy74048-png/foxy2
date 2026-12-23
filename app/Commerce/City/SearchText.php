<?php

namespace App\Commerce\City;

use Illuminate\Support\Str;

/** Busca do jeito que a pessoa escreve: sem acento, sem "de/para", singular ou plural. */
class SearchText
{
    private const IGNORE = ['de', 'da', 'do', 'das', 'dos', 'para', 'pra', 'com', 'em', 'e', 'o', 'a', 'os', 'as', 'um', 'uma'];

    /** Só letras minúsculas sem acento, números e espaço (por isso dá para usar em LIKE sem escapar). */
    public static function normalize(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))));
    }

    /** O que fica guardado no produto: as palavras e o singular delas ("cartoes" também acha "cartao"). */
    public static function index(string $text): string
    {
        $words = array_filter(explode(' ', self::normalize($text)), fn ($w) => $w !== '');

        return implode(' ', array_unique([...$words, ...array_map(self::singular(...), $words)]));
    }

    /** @return string[] começos de palavra para procurar: "Materiais de construção" → ["material", "construcao"] */
    public static function words(string $term): array
    {
        $words = array_filter(explode(' ', self::normalize($term)), fn ($w) => $w !== '' && ! in_array($w, self::IGNORE, true));

        return array_slice(array_values(array_unique(array_map(self::singular(...), $words))), 0, 8);
    }

    /** Segmentos em que a palavra vale para a loja toda ("sapato" → calçados) ou, em may_have, que podem ter. @return string[] */
    public static function segments(string $word, string $list = 'terms'): array
    {
        return strlen($word) < 3 ? [] : array_keys(array_filter(config('commerce.segment_words'), fn (array $s) => self::has($s[$list], $word)));
    }

    /** Alguma palavra do texto começa com esta? */
    public static function has(string $text, string $word): bool
    {
        return str_contains(' '.$text, ' '.$word);
    }

    private static function singular(string $word): string
    {
        return match (true) {
            strlen($word) <= 3 => $word,
            str_ends_with($word, 'oes') => substr($word, 0, -3).'ao',                              // botões → botão
            strlen($word) > 4 && (bool) preg_match('/[aeou]is$/', $word) => substr($word, 0, -2).'l', // materiais → material
            str_ends_with($word, 'res'), str_ends_with($word, 'zes') => substr($word, 0, -2),       // flores → flor
            str_ends_with($word, 'ens') => substr($word, 0, -2),                                   // homens → home(m)
            str_ends_with($word, 's') => substr($word, 0, -1),
            default => $word,
        };
    }
}
