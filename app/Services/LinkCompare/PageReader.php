<?php

namespace App\Services\LinkCompare;

/**
 * Opens a page a visitor pasted. The address is foreign input, so it must never reach our own network:
 * only http(s) on the usual ports, every address of the domain has to be public, the connection goes to exactly
 * the address that was checked (no second DNS lookup), and each redirect is checked the same way.
 * Scripts are not run and files are not downloaded.
 */
class PageReader
{
    private const MAX_BYTES = 3_145_728;
    private const MAX_SECONDS = 15;
    private const MAX_REDIRECTS = 3;

    /** Not covered by PHP's private/reserved flags on every version. */
    private const BLOCKED = ['0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24',
        '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4'];

    /** @return array{url:string, html:string} final address and the page as UTF-8 */
    public function read(string $url): array
    {
        $deadline = microtime(true) + self::MAX_SECONDS;
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $target = self::parse($url);
            $response = $this->request($target, $this->publicAddress($target['host']), $deadline);
            if (in_array($response['status'], [301, 302, 303, 307, 308], true) && $response['location'] !== '') {
                $url = self::absolute($response['location'], $target);

                continue;
            }
            if (in_array($response['status'], [404, 410], true)) {
                throw new LinkException('not_found');
            }
            if ($response['status'] !== 200) {
                throw new LinkException('blocked');
            }
            if (! preg_match('#^\s*(text/html|application/xhtml\+xml)\b#i', $response['type'])) {
                throw new LinkException('not_a_page');
            }

            return ['url' => $target['url'], 'html' => self::utf8($response['body'], $response['type'])];
        }
        throw new LinkException('unreachable');
    }

    /** @return array{url:string, scheme:string, host:string, port:int} */
    public static function parse(string $url): array
    {
        $url = trim($url);
        if (strlen($url) > 2000 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new LinkException('invalid_url');
        }
        $p = parse_url($url);
        $scheme = strtolower($p['scheme'] ?? '');
        if (! $p || ! in_array($scheme, ['http', 'https'], true) || empty($p['host']) || isset($p['user']) || isset($p['pass'])) {
            throw new LinkException('invalid_url');
        }
        $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);
        if ($port !== ($scheme === 'https' ? 443 : 80)) {
            throw new LinkException('invalid_url');
        }
        $host = rtrim(strtolower($p['host']), '.');
        if (preg_match('/[^\x00-\x7f]/', $host)) {
            $host = (string) idn_to_ascii($p['host'], IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        }
        // a real domain name: no IP address in any notation, no "localhost", no names of the local network
        if (strlen($host) > 253 || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/', $host)
            || preg_match('/\.(local|localhost|internal|intranet|lan|home|corp|test|invalid|example|onion|arpa)$/', $host)) {
            throw new LinkException('invalid_url');
        }
        $path = preg_replace_callback('/[^\x21-\x7e]/', fn ($m) => rawurlencode($m[0]), ($p['path'] ?? '') === '' ? '/' : $p['path']);
        $query = isset($p['query']) ? '?'.preg_replace_callback('/[^\x21-\x7e]/', fn ($m) => rawurlencode($m[0]), $p['query']) : '';

        return ['url' => $scheme.'://'.$host.$path.$query, 'scheme' => $scheme, 'host' => $host, 'port' => $port];
    }

    public static function isPublic(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        return ! \Symfony\Component\HttpFoundation\IpUtils::checkIp($ip, self::BLOCKED);
    }

    /** One IPv4 address of the domain; refused as soon as any of them is not public. */
    private function publicAddress(string $host): string
    {
        $ips = $this->resolve($host);
        if ($ips === []) {
            throw new LinkException('unreachable');
        }
        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                throw new LinkException('unsafe');
            }
        }

        return $ips[0];
    }

    /** @return list<string> IPv4 only: shops without IPv4 are practically unknown, and it keeps the address check simple */
    protected function resolve(string $host): array
    {
        return array_values(gethostbynamel($host.'.') ?: []);
    }

    /**
     * @param  array{url:string, scheme:string, host:string, port:int}  $target
     * @return array{status:int, type:string, location:string, body:string}
     */
    protected function request(array $target, string $ip, float $deadline): array
    {
        $left = (int) (($deadline - microtime(true)) * 1000);
        if ($left < 200) {
            throw new LinkException('unreachable');
        }
        $body = '';
        $headers = [];
        $ch = curl_init($target['url']);
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.$ip],
            CURLOPT_PROXY => '',                    // an HTTP_PROXY variable would look the name up again
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => $left,
            CURLOPT_CONNECTTIMEOUT_MS => min($left, 6000),
            CURLOPT_ENCODING => '',                 // the size limit below counts unpacked bytes
            CURLOPT_USERAGENT => 'WasserMarketBot/1.0 (+'.config('wasser.site_url').')',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml', 'Accept-Language: de,en;q=0.8'],
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$headers) {
                if (count($headers) < 200 && str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$body) {
                $body .= $chunk;

                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);  // 0 stops the transfer
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (strlen($body) > self::MAX_BYTES) {
            throw new LinkException('too_large');
        }
        if ($ok === false) {
            throw new LinkException('unreachable');
        }

        return ['status' => $status, 'type' => $headers['content-type'] ?? '', 'location' => $headers['location'] ?? '', 'body' => $body];
    }

    private static function absolute(string $location, array $from): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return $location;
        }
        $origin = $from['scheme'].'://'.$from['host'];
        if (str_starts_with($location, '//')) {
            return $from['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        return $origin.preg_replace('#[^/]*$#', '', parse_url($from['url'], PHP_URL_PATH) ?: '/').$location;
    }

    private static function utf8(string $html, string $type): string
    {
        $charset = preg_match('/charset=["\']?([\w-]+)/i', $type, $m) || preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($html, 0, 4096), $m) ? $m[1] : 'UTF-8';
        if (strtoupper($charset) !== 'UTF-8') {
            try {
                $html = mb_convert_encoding($html, 'UTF-8', $charset);
            } catch (\ValueError) {
                // unknown name: treated as UTF-8 below
            }
        }

        return mb_scrub($html, 'UTF-8');
    }
}
