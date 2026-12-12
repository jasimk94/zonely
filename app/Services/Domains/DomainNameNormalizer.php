<?php

namespace App\Services\Domains;

use App\Exceptions\ServiceException;

/** Normalizes domain names and labels, converting IDNs to ASCII (punycode) safely. */
class DomainNameNormalizer
{
    public function domain(string $input): string
    {
        $name = strtolower(trim($input));
        $name = preg_replace('#^[a-z]+://#', '', $name);
        $name = rtrim(explode('/', $name)[0], '.');

        $ascii = $this->toAscii($name);
        if ($ascii === null || strlen($ascii) > 253 || ! str_contains($ascii, '.')) {
            throw ServiceException::make('invalid_domain', 'Enter a valid domain name such as example.com.', 'name');
        }
        foreach (explode('.', $ascii) as $label) {
            if (! $this->isValidLabel($label)) {
                throw ServiceException::make('invalid_domain', 'The domain name contains an invalid label.', 'name');
            }
        }

        return $ascii;
    }

    public function label(string $input): string
    {
        $label = strtolower(trim($input));
        $ascii = $this->toAscii($label);
        if ($ascii === null || str_contains($ascii, '.')) {
            throw ServiceException::make('invalid_label', 'Use a single label without dots.', 'label');
        }

        return $ascii;
    }

    public function isValidLabel(string $label): bool
    {
        if ($label === '' || strlen($label) > 63) {
            return false;
        }
        if (! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $label)) {
            return false;
        }
        // "ab--" in positions 3-4 is reserved for IDNA prefixes; allow only valid punycode.
        if (substr($label, 2, 2) === '--' && ! str_starts_with($label, 'xn--')) {
            return false;
        }
        if (str_starts_with($label, 'xn--') && idn_to_utf8($label, IDNA_NONTRANSITIONAL_TO_UNICODE, INTL_IDNA_VARIANT_UTS46) === false) {
            return false;
        }

        return true;
    }

    public function toUnicode(string $ascii): string
    {
        $u = idn_to_utf8($ascii, IDNA_NONTRANSITIONAL_TO_UNICODE, INTL_IDNA_VARIANT_UTS46);

        return $u === false ? $ascii : $u;
    }

    private function toAscii(string $name): ?string
    {
        if ($name === '') {
            return null;
        }
        if (preg_match('/^[\x20-\x7e]*$/', $name)) {
            return $name;
        }
        $ascii = idn_to_ascii($name, IDNA_NONTRANSITIONAL_TO_ASCII | IDNA_CHECK_BIDI | IDNA_CHECK_CONTEXTJ, INTL_IDNA_VARIANT_UTS46, $info);

        return ($ascii === false || ! empty($info['errors'])) ? null : strtolower($ascii);
    }
}
