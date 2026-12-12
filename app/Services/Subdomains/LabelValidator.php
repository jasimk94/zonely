<?php

namespace App\Services\Subdomains;

use App\Exceptions\ServiceException;
use App\Models\BlockedTerm;
use App\Models\Domain;
use App\Services\Domains\DomainNameNormalizer;

class LabelValidator
{
    public function __construct(private DomainNameNormalizer $normalizer) {}

    /** Returns the normalized ASCII label or throws. */
    public function validate(string $input, Domain $domain): string
    {
        $label = $this->normalizer->label($input);

        if (strlen($label) < 1 || strlen($label) > 63) {
            throw ServiceException::make('invalid_label', 'Subdomain labels must be 1 to 63 characters.', 'label');
        }
        if (! $this->normalizer->isValidLabel($label)) {
            throw ServiceException::make('invalid_label', 'Use letters, numbers and hyphens only; labels cannot start or end with a hyphen.', 'label');
        }
        if (strlen($label.'.'.$domain->name) > 253) {
            throw ServiceException::make('invalid_label', 'The full domain name is too long.', 'label');
        }

        $reserved = array_map('strtolower', array_merge(config('platform.reserved_labels', []), $domain->reserved_labels ?? []));
        if (in_array($label, $reserved, true)) {
            throw ServiceException::make('reserved_label', "'{$label}' is reserved and cannot be registered.", 'label');
        }

        $this->assertNotBlocked($label, 'subdomain');

        return $label;
    }

    public function assertNotBlocked(string $value, string $scope): void
    {
        $terms = BlockedTerm::whereIn('scope', ['all', $scope])->pluck('term');
        $unicode = $this->normalizer->toUnicode($value);
        foreach ($terms as $term) {
            $term = strtolower($term);
            if ($term !== '' && (str_contains($value, $term) || str_contains($unicode, $term))) {
                throw ServiceException::make('blocked_label', 'This name contains a blocked word.', 'label');
            }
        }
    }
}
