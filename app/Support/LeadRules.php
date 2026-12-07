<?php

namespace App\Support;

/**
 * Formato aceito em cada campo do lead, igual para criação, edição e sync.
 */
final class LeadRules
{
    // Sem marcação e sem início de fórmula, que planilhas executam ao abrir uma exportação
    private const SINGLE_LINE = ['string', 'max:255', 'not_regex:/[<>]/', 'not_regex:/^[=+\-@]/'];

    public const NAME = self::SINGLE_LINE;

    public const COMPANY = self::SINGLE_LINE;

    public const EMAIL = ['string', 'max:254', 'email:rfc,filter', 'not_regex:/[<>"`\\\\\s]/'];

    // Dígitos e pontuação de telefone, com 8 a 15 dígitos
    public const PHONE = ['string', 'max:20', 'regex:#^(?=(?:\D*\d){8,15}\D*$)\+?[0-9 ().\/-]+$#'];

    public const NOTES = ['string', 'max:5000', 'not_regex:'.Text::MARKUP];

    public const SOURCE_CODE = '/^[A-Z0-9_]{1,50}$/';
}
