<?php
declare(strict_types=1);

if (!defined("ABSPATH")) {
    exit();
}

/**
 * SSRF protection, domain/URL validation, and repository identifier checks.
 */
trait GitEmbedFeiCode_Security_Trait
{
    /**
     * Check whether an IPv4 or IPv6 address belongs to a private, loopback,
     * link-local, metadata, multicast, or otherwise reserved range.
     */
    public static function is_ip_blocked(string $ip): bool
    {
        $ip = trim($ip);
        if (substr($ip, 0, 1) === "[" && substr($ip, -1) === "]") {
            $ip = substr($ip, 1, -1);
        }
        $zone_pos = strpos($ip, "%");
        if ($zone_pos !== false) {
            $ip = substr($ip, 0, $zone_pos);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return true;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            if (
                filter_var(
                    $ip,
                    FILTER_VALIDATE_IP,
                    FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
                ) === false
            ) {
                return true;
            }

            $long = ip2long($ip);
            if ($long === false) {
                return true;
            }
            $u = (int) sprintf("%u", $long);

            // Explicitly block 0.0.0.0/8, 100.64.0.0/10 (CGNAT / Alibaba IMDS 100.100.100.200),
            // 127.0.0.0/8, 169.254.0.0/16 (AWS/GCP/Azure IMDS), RFC1918, and documentation/multicast ranges.
            $blocked_cidrs = [
                [0x00000000, 0xFF000000], // 0.0.0.0/8
                [0x0A000000, 0xFF000000], // 10.0.0.0/8
                [0x64400000, 0xFFC00000], // 100.64.0.0/10 (includes 100.100.100.200)
                [0x7F000000, 0xFF000000], // 127.0.0.0/8
                [0xA9FE0000, 0xFFFF0000], // 169.254.0.0/16
                [0xAC100000, 0xFFF00000], // 172.16.0.0/12
                [0xC0000000, 0xFFFFFF00], // 192.0.0.0/24
                [0xC0A80000, 0xFFFF0000], // 192.168.0.0/16
                [0xC6120000, 0xFFFE0000], // 198.18.0.0/15
                [0xE0000000, 0xE0000000], // 224.0.0.0/3 (multicast + reserved)
            ];
            foreach ($blocked_cidrs as [$network, $mask]) {
                if (($u & $mask) === $network) {
                    return true;
                }
            }
            return false;
        }

        // IPv6 inspection via binary representation
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return true;
        }

        // IPv4-mapped (::ffff:a.b.c.d) or IPv4-compatible (::a.b.c.d)
        $prefix12 = substr($packed, 0, 12);
        if (
            $prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff" ||
            ($prefix12 === str_repeat("\x00", 12) && substr($packed, 12, 4) !== "\x00\x00\x00\x00" && substr($packed, 12, 4) !== "\x00\x00\x00\x01")
        ) {
            $mapped_v4 = inet_ntop(substr($packed, 12, 4));
            return $mapped_v4 === false ? true : self::is_ip_blocked($mapped_v4);
        }

        // NAT64 well-known prefix 64:ff9b::/96
        if ($prefix12 === "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00") {
            $mapped_v4 = inet_ntop(substr($packed, 12, 4));
            return $mapped_v4 === false ? true : self::is_ip_blocked($mapped_v4);
        }

        // :: (unspecified) and ::1 (loopback)
        if ($packed === str_repeat("\x00", 16) || $packed === str_repeat("\x00", 15) . "\x01") {
            return true;
        }

        $b0 = ord($packed[0]);
        $b1 = ord($packed[1]);
        // fc00::/7 (Unique Local Address)
        if (($b0 & 0xFE) === 0xFC) {
            return true;
        }
        // fe80::/10 (Link-Local)
        if ($b0 === 0xFE && ($b1 & 0xC0) === 0x80) {
            return true;
        }
        // ff00::/8 (Multicast)
        if ($b0 === 0xFF) {
            return true;
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) === false;
    }

    /**
     * Resolve A and AAAA records for a hostname.
     *
     * @return string[]
     */
    private static function resolve_host_ips(string $host): array
    {
        $ips = [];
        if (function_exists("dns_get_record")) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $record) {
                    if (!empty($record["ip"]) && is_string($record["ip"])) {
                        $ips[] = $record["ip"];
                    } elseif (!empty($record["ipv6"]) && is_string($record["ipv6"])) {
                        $ips[] = $record["ipv6"];
                    }
                }
            }
        }
        if (empty($ips) && function_exists("gethostbynamel")) {
            $v4s = @gethostbynamel($host);
            if (is_array($v4s)) {
                foreach ($v4s as $v4) {
                    if (is_string($v4)) {
                        $ips[] = $v4;
                    }
                }
            }
        }
        return array_values(array_unique($ips));
    }

    /**
     * Validate and normalize a custom Git platform domain against SSRF vectors.
     * Accepts either a bare FQDN or an https://FQDN (rejects http://, IPs, ports, paths, userinfo, and private DNS targets).
     */
    public static function validate_custom_domain(string $raw_domain, ?callable $dns_resolver = null): ?string
    {
        $domain = trim($raw_domain);
        if ($domain === "" || strlen($domain) > 253) {
            return null;
        }

        // Reject control characters, whitespace, credentials, queries, fragments, backslashes
        if (strpos($domain, '\\') !== false || preg_match('/[\x00-\x20\x7f@?#]/', $domain)) {
            return null;
        }

        // If a scheme is supplied, only https:// is allowed
        if (strpos($domain, "://") !== false) {
            if (!preg_match('/^https:\/\//i', $domain)) {
                return null;
            }
            $domain = substr($domain, 8);
        } elseif (preg_match('/^[a-z][a-z0-9+.-]*:/i', $domain)) {
            return null;
        }

        $domain = rtrim($domain, "/");
        // Reject paths, ports, or bracketed IPv6 literals
        if ($domain === "" || strpos($domain, "/") !== false || strpos($domain, ":") !== false || strpos($domain, "[") !== false || strpos($domain, "]") !== false) {
            return null;
        }

        $host = strtolower($domain);

        // Reject raw IPv4/IPv6 literals or integer/hex/octal IP representations
        if (
            filter_var($host, FILTER_VALIDATE_IP) !== false ||
            ctype_digit($host) ||
            preg_match('/^0x[0-9a-f]+$/i', $host) ||
            preg_match('/^[0-9]+\.[0-9]+(\.[0-9]+){0,2}$/', $host)
        ) {
            return null;
        }

        // Reject localhost and internal reserved TLDs/metadata hostnames
        if (
            $host === "localhost" ||
            substr($host, -10) === ".localhost" ||
            substr($host, -6) === ".local" ||
            substr($host, -9) === ".internal" ||
            substr($host, -12) === ".localdomain" ||
            $host === "metadata.google.internal"
        ) {
            return null;
        }

        // Strict FQDN validation (at least two labels, valid RFC 1123 host characters)
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) {
            return null;
        }

        // Optional site-level domain allowlist via git_embed_allowed_domains filter
        if (function_exists("apply_filters")) {
            $allowed = apply_filters("git_embed_allowed_domains", []);
            if (is_array($allowed) && !empty($allowed)) {
                $normalized_allowed = array_map(
                    static fn($d) => strtolower(trim((string) $d)),
                    $allowed,
                );
                if (!in_array($host, $normalized_allowed, true)) {
                    return null;
                }
            }
        }

        // Verify DNS resolution does not point to any private/reserved/metadata IP
        $ips = $dns_resolver !== null
            ? $dns_resolver($host)
            : self::resolve_host_ips($host);

        if (!is_array($ips) || empty($ips)) {
            return null;
        }

        foreach ($ips as $ip) {
            if (!is_string($ip) || self::is_ip_blocked($ip)) {
                return null;
            }
        }

        return $host;
    }

    /**
     * Validate a full remote URL before issuing an outbound HTTP request.
     * Requires https://, rejects userinfo and non-443 ports, and enforces host/DNS SSRF validation.
     */
    public static function validate_remote_url(string $url, ?callable $dns_resolver = null): ?string
    {
        $url = trim($url);
        if ($url === "" || strpos($url, chr(92)) !== false || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts["scheme"] ?? ""));
        if ($scheme !== "https") {
            return null;
        }

        if (isset($parts["user"]) || isset($parts["pass"])) {
            return null;
        }

        if (isset($parts["port"]) && (int) $parts["port"] !== 443) {
            return null;
        }

        $host = (string) ($parts["host"] ?? "");
        if ($host === "") {
            return null;
        }

        if (self::validate_custom_domain($host, $dns_resolver) === null) {
            return null;
        }

        return $url;
    }

    /**
     * Validate repository owner / name slug to prevent path traversal or URL injection.
     */
    public static function is_valid_repo_segment(string $segment): bool
    {
        return $segment !== "" &&
            strlen($segment) <= 100 &&
            $segment !== "." &&
            $segment !== ".." &&
            strpos($segment, "..") === false &&
            (bool) preg_match('/^[A-Za-z0-9._-]+$/', $segment);
    }
}
