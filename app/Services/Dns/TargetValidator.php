<?php

namespace App\Services\Dns;

use App\Exceptions\ServiceException;
use App\Services\Domains\DomainNameNormalizer;

/**
 * Validates customer-supplied DNS targets. Blocks private, loopback, link-local, reserved and
 * metadata addresses and internal hostnames (SSRF / internal-network exposure protection).
 */
class TargetValidator
{
    private const INTERNAL_SUFFIXES = ['localhost', 'local', 'internal', 'intranet', 'lan', 'home', 'corp', 'home.arpa', 'localdomain', 'test', 'invalid', 'example'];

    public function __construct(private DomainNameNormalizer $normalizer) {}

    public function validate(string $type, string $value, ?string $selfFqdn = null): string
    {
        $type = strtoupper($type);
        $value = trim($value);

        return match ($type) {
            'A' => $this->publicIp($value, FILTER_FLAG_IPV4),
            'AAAA' => $this->publicIp($value, FILTER_FLAG_IPV6),
            'CNAME' => $this->hostname($value, $selfFqdn),
            'MX' => $this->hostname($value, $selfFqdn),
            'TXT' => $this->txt($value),
            default => throw ServiceException::make('unsupported_record_type', "Record type {$type} is not supported.", 'type'),
        };
    }

    public function publicIp(string $value, int $family): string
    {
        if (filter_var($value, FILTER_VALIDATE_IP, $family) === false) {
            throw ServiceException::make('invalid_target', 'Enter a valid '.($family === FILTER_FLAG_IPV4 ? 'IPv4' : 'IPv6').' address.', 'target');
        }
        if (filter_var($value, FILTER_VALIDATE_IP, $family | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
            || $this->isBlockedRange($value)) {
            throw ServiceException::make('prohibited_target', 'Private, loopback, link-local and reserved addresses are not allowed.', 'target');
        }

        return strtolower($value);
    }

    public function hostname(string $value, ?string $selfFqdn = null): string
    {
        if (filter_var($value, FILTER_VALIDATE_IP)) {
            throw ServiceException::make('invalid_target', 'A CNAME must point to a hostname, not an IP address.', 'target');
        }
        $host = $this->normalizer->domain($value);
        foreach (self::INTERNAL_SUFFIXES as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                throw ServiceException::make('prohibited_target', 'Internal or reserved hostnames are not allowed.', 'target');
            }
        }
        if ($selfFqdn !== null && $host === strtolower($selfFqdn)) {
            throw ServiceException::make('invalid_target', 'A record cannot point to itself.', 'target');
        }

        return $host;
    }

    private function txt(string $value): string
    {
        if ($value === '' || strlen($value) > 2048) {
            throw ServiceException::make('invalid_target', 'TXT content must be between 1 and 2048 characters.', 'content');
        }
        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value)) {
            throw ServiceException::make('invalid_target', 'TXT content contains control characters.', 'content');
        }

        return $value;
    }

    private function isBlockedRange(string $ip): bool
    {
        $blocked = ['0.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15',
            '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '::1/128', 'fc00::/7', 'fe80::/10', '::ffff:0:0/96', '64:ff9b::/96', '2001:db8::/32'];
        foreach ($blocked as $cidr) {
            if ($this->inCidr($ip, $cidr)) {
                return true;
            }
        }

        return false;
    }

    private function inCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ipBin = @inet_pton($ip);
        $subBin = @inet_pton($subnet);
        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
            return false;
        }
        if ($bits % 8 === 0) {
            return true;
        }
        $mask = chr((0xFF << (8 - $bits % 8)) & 0xFF);

        return (($ipBin[$bytes] & $mask) === ($subBin[$bytes] & $mask));
    }
}
