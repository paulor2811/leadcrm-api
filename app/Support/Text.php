<?php

namespace App\Support;

use Normalizer;

/**
 * Normalização de texto de qualquer origem (API ou CRM) antes de validar e gravar.
 */
final class Text
{
    // O navegador só abre uma tag quando "<" vem colado em letra, "/", "!" ou "?". Assim "< 5 mil" é aceito.
    public const MARKUP = '/<[a-z\/!?]/i';

    public static function clean(string $value, bool $multiline = false): string
    {
        $value = mb_scrub($value, 'UTF-8');
        $value = Normalizer::normalize($value, Normalizer::FORM_C) ?: $value;

        // Remove caracteres de controle e invisíveis (nulo, inversão de direção, espaço de largura zero).
        // O U+200D fica porque compõe emojis.
        $value = preg_replace('/(?![\n\r\t\x{200D}])\p{C}/u', '', $value);

        if (! $multiline) {
            $value = preg_replace('/\s+/u', ' ', $value);
        }

        return trim($value);
    }

    public static function stripMarkup(string $value): string
    {
        do {
            $previous = $value;
            $value = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $value);
            $value = preg_replace('/<[a-z\/!?][^>]*>?/i', '', $value);
        } while ($value !== $previous);

        return $value;
    }
}
