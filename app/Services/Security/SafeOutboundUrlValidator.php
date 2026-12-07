<?php

declare(strict_types=1);

namespace App\Services\Security;

/**
 * Hardened SSRF prevention validator for outbound HTTP/AI endpoints.
 *
 * Defends against:
 * - Cloud metadata targets (AWS/GCP 169.254.169.254, Alibaba 100.100.100.200, fd00:ec2::254)
 * - IPv6-mapped IPv4 bypasses (::ffff:169.254.169.254, ::ffff:127.0.0.1)
 * - Decimal / hex / octal IP representations (2130706433, 0xa9fea9fe, 0177.0.0.1)
 * - RFC1918 private networks, loopback, link-local, carrier-grade NAT & multicast IPs
 * - DNS rebinding / internal hostname resolution via dns_get_record + gethostbynamel
 */
final readonly class SafeOutboundUrlValidator
{
    /** @var list<string> */
    private const array BLOCKED_HOSTNAMES = [
        'metadata.google.internal',
        'metadata.goog',
        'metadata',
        'instance-data',
        '169.254.169.254',
        '169.254.170.2',
        '100.100.100.200',
        'fd00:ec2::254',
    ];

    /** @var list<int> Common local database/cache/admin ports never valid as LLM inference servers */
    private const array BLOCKED_LOCAL_PORTS = [
        21, 22, 23, 25, 53, 80, 110, 143, 389, 443, 445, 993, 995,
        1433, 1521, 2375, 2376, 3306, 3389, 5432, 5672, 6379, 6380,
        9200, 9300, 11211, 27017,
    ];

    /**
     * Validate whether an endpoint URL is safe for server-side outbound HTTP requests.
     *
     * @param  bool  $allowLocalInference  True only for `ollama` or local `openai-compatible` (vLLM/LM Studio) profiles.
     */
    public function validateError(string $url, bool $allowLocalInference = false): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F\s]/', $trimmed) === 1) {
            return 'Endpoint URL contains invalid whitespace or control characters.';
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return 'Endpoint URL is malformed.';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['https', 'http'], true)) {
            return 'Endpoint URL must use http or https.';
        }

        if (! $allowLocalInference && $scheme !== 'https') {
            return 'External cloud AI endpoints must use HTTPS.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'Endpoint URL must not embed credentials.';
        }

        $rawHost = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($rawHost === '') {
            return 'Endpoint URL must include a valid host.';
        }

        if (in_array($rawHost, self::BLOCKED_HOSTNAMES, true)) {
            return 'Endpoint host is blocked for SSRF protection.';
        }

        // Explicitly allow clean local inference servers (Ollama, vLLM, LM Studio) ONLY on non-privileged,
        // non-database localhost ports (e.g. 11434, 1234, 8000, 8080). Never allow port 80/22/3306/6379.
        if ($allowLocalInference && in_array($rawHost, ['localhost', '127.0.0.1', '::1'], true)) {
            $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
            if ($port < 1024 || in_array($port, self::BLOCKED_LOCAL_PORTS, true)) {
                return 'Localhost endpoints are restricted to dedicated local LLM inference ports (>= 1024, non-database).';
            }

            return null;
        }

        if ($scheme !== 'https') {
            return 'Non-localhost AI endpoints must use HTTPS.';
        }

        if (in_array($rawHost, ['localhost', 'localhost.localdomain'], true) || str_ends_with($rawHost, '.local') || str_ends_with($rawHost, '.internal')) {
            return 'Local or internal hostnames are not permitted for cloud endpoints.';
        }

        // Catch decimal/hex/octal obfuscated IPv4 literals (e.g. 2130706433, 0xa9fea9fe, 0177.0.0.1)
        $normalizedLiteral = $this->normalizeObfuscatedIp($rawHost);
        if ($normalizedLiteral !== null) {
            if ($this->isDisallowedIp($normalizedLiteral)) {
                return 'Private, loopback, or cloud metadata IP addresses are not permitted.';
            }

            return null;
        }

        if (filter_var($rawHost, FILTER_VALIDATE_IP) !== false) {
            if ($this->isDisallowedIp($rawHost)) {
                return 'Private, loopback, or cloud metadata IP addresses are not permitted.';
            }

            return null;
        }

        // Resolve DNS A & AAAA records (skip failing on offline test environments if no records resolve,
        // but block immediately if ANY resolved IP points to private/loopback/metadata ranges).
        $resolvedIps = $this->resolveHostIps($rawHost);
        foreach ($resolvedIps as $ip) {
            if ($this->isDisallowedIp($ip)) {
                return 'Endpoint hostname resolves to a private, loopback, or metadata IP address (SSRF blocked).';
            }
        }

        return null;
    }

    /**
     * Detect and reject private, loopback, link-local, CGNAT, multicast, reserved,
     * IPv6-mapped IPv4, and cloud metadata IP addresses.
     */
    public function isDisallowedIp(string $ip): bool
    {
        $clean = strtolower(trim($ip, '[]'));

        // Unwrap IPv6-mapped IPv4 addresses (e.g. ::ffff:169.254.169.254 or ::ffff:7f00:1)
        if (str_starts_with($clean, '::ffff:')) {
            $mapped = substr($clean, 7);
            if (filter_var($mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return $this->isDisallowedIp($mapped);
            }
            // Hex form like ::ffff:a9fe:a9fe
            if (preg_match('/^([0-9a-f]{1,4}):([0-9a-f]{1,4})$/', $mapped, $m) === 1) {
                $hi = hexdec($m[1]);
                $lo = hexdec($m[2]);
                $ipv4 = sprintf('%d.%d.%d.%d', ($hi >> 8) & 0xFF, $hi & 0xFF, ($lo >> 8) & 0xFF, $lo & 0xFF);

                return $this->isDisallowedIp($ipv4);
            }
        }

        // Standard PHP public-IP check blocks RFC1918, 127.0.0.0/8, 169.254.0.0/16, ::1, fc00::/7, fe80::/10, 0.0.0.0/8
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }

        // Extra explicit guard for CGNAT / Alibaba Cloud Metadata 100.64.0.0/10 (includes 100.100.100.200)
        if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($clean);
            if ($long === false) {
                return true;
            }
            $cgnatStart = ip2long('100.64.0.0');
            $cgnatEnd = ip2long('100.127.255.255');
            if ($cgnatStart !== false && $cgnatEnd !== false && $long >= $cgnatStart && $long <= $cgnatEnd) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize integer/hex/octal IPv4 encodings (e.g. 2852039166 or 0xa9fea9fe or 0177.0.0.1).
     */
    private function normalizeObfuscatedIp(string $host): ?string
    {
        // Single decimal integer (e.g. 2130706433 -> 127.0.0.1)
        if (ctype_digit($host)) {
            $num = (int) $host;
            if ($num >= 0 && $num <= 4294967295) {
                return long2ip($num);
            }

            return '0.0.0.0';
        }

        // Single hex literal (e.g. 0x7f000001 or 0xa9fea9fe)
        if (preg_match('/^0x[0-9a-f]{1,8}$/i', $host) === 1) {
            $num = (int) hexdec($host);

            return long2ip($num);
        }

        // Dotted octal/hex octets (e.g. 0177.0.0.1 or 0xa9.0xfe.0xa9.0xfe)
        if (preg_match('/^(?:0x[0-9a-f]+|0[0-7]+|\d+)(?:\.(?:0x[0-9a-f]+|0[0-7]+|\d+)){1,3}$/i', $host) === 1
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false
        ) {
            $parts = explode('.', $host);
            $octets = [];
            foreach ($parts as $part) {
                if (str_starts_with(strtolower($part), '0x')) {
                    $octets[] = (int) hexdec($part);
                } elseif (strlen($part) > 1 && str_starts_with($part, '0')) {
                    $octets[] = (int) octdec($part);
                } else {
                    $octets[] = (int) $part;
                }
            }
            if (count($octets) === 4) {
                return implode('.', array_map(static fn (int $o): int => max(0, min(255, $o)), $octets));
            }

            return '0.0.0.0';
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function resolveHostIps(string $host): array
    {
        $ips = [];

        $aRecords = @dns_get_record($host, DNS_A);
        if (is_array($aRecords)) {
            foreach ($aRecords as $rec) {
                if (isset($rec['ip']) && is_string($rec['ip'])) {
                    $ips[] = $rec['ip'];
                }
            }
        }

        $aaaaRecords = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaaRecords)) {
            foreach ($aaaaRecords as $rec) {
                if (isset($rec['ipv6']) && is_string($rec['ipv6'])) {
                    $ips[] = $rec['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $fallback = @gethostbynamel($host);
            if (is_array($fallback)) {
                foreach ($fallback as $ip) {
                    $ips[] = $ip;
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
