<?php
// Лог на грешки и запис във файл.  Не се използва База данни, защото грешката може да е от неработеща БД>
namespace  Rashev\SystemLog;

class Logger
{

    private string $file;
    private array  $trustedProxies = [];

    public function __construct(string $file, array $trustedProxies = [])
    {
        $this->file = $file; // e.g. /var/log/php/app.log (ensure writable by php-fpm user)
        $this->trustedProxies = $trustedProxies;
    }



    private function line(string $level, string $message, ?string $user = null, ?array $trustedProxies = null): string
    {
        $now   = date('c'); // ISO-8601 with timezone
        $ip    = $this->clientIpLogString($this->trustedProxies);
        $meth  = $_SERVER['REQUEST_METHOD'] ?? '-';
        $uri   = $_SERVER['REQUEST_URI'] ?? '-';
        $agent = $_SERVER['HTTP_USER_AGENT'] ?? '-';

        // keep it single-line; escape newlines in message
        //$message = str_replace(["\r", "\n"], ['\\r', '\\n'], $message);

        return sprintf(
            "[%s] level=%s ip=%s user=%s method=%s uri=%s agent=%s \n msg=%s \n",
            $now,
            strtoupper($level),
            $ip,
            $user ?? '-',
            $meth,
            $uri,
            $agent,
            $message
        );
    }

    private function log(string $level, string $message, ?string $user = null): bool
    {
        $ok = error_log($this->line($level, $message, $user), 3, $this->file);  // error_log embedded function from PHP
        return $ok === true;
    }

    public function info(string $m, ?string $user = null): bool { return $this->log('info', $m, $user); }
    public function warn(string $m, ?string $user = null): bool { return $this->log('warning', $m, $user); }
    public function error(string $m, ?string $user = null): bool { return $this->log('error', $m, $user); }

    //Get IP address of client
    //If site is behind proxy (reverse proxy like Cloudflare or Nginx) and we know address of proxy like 203.0.113.10 method call is  clientIpLogString(['203.0.113.10']) or clientIpLogString([['203.0.113.10', '203.0.113.11']]);
    //If site is behind proxy (reverse proxy like Cloudflare or Nginx) real IP address $_SERVER['REMOTE_ADDR'] is proxy address, no address to request client, client address is in  $_SERVER['HTTP_X_FORWARDED_FOR'], and if this client is behind ISP proxy $_SERVER['HTTP_X_FORWARDED_FOR'] may be a chain like   ['203.0.113.10', '203.0.113.11']
    //If  site is NOT behind proxy - like a standard situation method call is without parameters like  clientIpLogString()
    public function clientIpLogString(array $trustedProxies = []): string
    {
        // Always keep REMOTE_ADDR
        $remote = $_SERVER['REMOTE_ADDR'] ?? '-';

        $parts = [];

        // Collect X-Forwarded-For chain (may be "ip1, ip2, ip3")
        //When a request passes through multiple proxies, each proxy appends its own IP to the existing X-Forwarded-For header.
        //That means the header may contain a comma-separated list of IPs — not just one.
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $xffRaw = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $xff = [];
            foreach ($xffRaw as $ip) {
                $ip = trim($ip);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    $xff[] = $ip;
                }
            }
            if ($xff) {
                // Log them as-is; useful for forensics
                $parts[] = 'HTTP_X_FORWARDED_FOR=' . implode('|', $xff);
            }
        }

        // Optional X-Real-IP
        //HTTP_X_REAL_IP is a non-standard, custom HTTP header — not part of the official HTTP specification — that some reverse proxies (like Nginx, HAProxy, or some CDNs) add to a request to tell your web app the real client’s IP address.
        //Some proxies prefer a simpler approach than X-Forwarded-For.
        //Some proxies Instead of appending a chain of multiple IPs (ip1, ip2, ip3), they just add a single header like this: X-Real-IP: 198.51.100.25
        if (!empty($_SERVER['HTTP_X_REAL_IP']) && filter_var($_SERVER['HTTP_X_REAL_IP'], FILTER_VALIDATE_IP)) {
            $parts[] = 'HTTP_X_REAL_IP=' . $_SERVER['HTTP_X_REAL_IP'];
        }

        // If you are  (site) is behind a known proxy (for example Cloudflare or your own Nginx reverse proxy), you can *also* compute an "effective" client:
        //If $_SERVER['REMOTE_ADDR'] equals one of your proxy servers (for example Cloudflare or your own Nginx reverse proxy), then: You can trust $_SERVER['HTTP_X_FORWARDED_FOR'] to hold the real client IP. Otherwise: Don’t trust it — use REMOTE_ADDR as the true source IP.
        // Only trust XFF  ($_SERVER['HTTP_X_FORWARDED_FOR']) as authoritative when REMOTE_ADDR is a trusted proxy
        $effective = null;
        if ($trustedProxies && in_array($remote, $trustedProxies, true) && !empty($xff)) {
            // First public IP in the chain is usually the real client
            foreach ($xff as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    $effective = $ip;
                    break;
                }
            }
            if ($effective) {
                $parts[] = 'effective=' . $effective;
            }
        }

        return $remote . (empty($parts) ? '' : ' [' . implode('; ', $parts) . ']');
    }

}

?>