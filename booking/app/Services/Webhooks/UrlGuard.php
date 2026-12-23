<?php

namespace App\Services\Webhooks;

use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Адрес webhook вводит пользователь, а запрос отправляет наш сервер. Без проверки через него можно
 * было бы обращаться к внутренней сети (SSRF).
 */
class UrlGuard
{
    /**
     * Проверяет адрес и возвращает IP, к которому нужно подключаться. Если подключаться по имени,
     * DNS может ответить иначе, чем при проверке.
     *
     * @return array{url: string, host: string, port: int, ip: string}
     *
     * @throws UnsafeUrl
     */
    public function inspect(string $url): array
    {
        $insecureAllowed = (bool) config('booking.webhooks.allow_insecure_targets');
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $original = $parts['host'] ?? '';
        $host = trim($original, '[]');

        if (preg_match('/[^\x00-\x7F]/', $host)) {
            // Домены на кириллице: в запросе имя должно быть в виде xn--…
            $host = (string) idn_to_ascii($host);
            $url = Str::replaceFirst($original, $host, $url);
        }

        $isBroken = str_starts_with($original, '[') && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);

        if ($host === '' || $isBroken || ! in_array($scheme, ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrl('Укажите полный адрес, например https://example.com/webhook.');
        }

        if ($scheme === 'http' && ! $insecureAllowed) {
            throw new UnsafeUrl('Нужен адрес с https:// — в событиях есть телефоны клиентов.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolve($host);

        if ($ips === []) {
            throw new UnsafeUrl('Такой адрес не найден. Проверьте, нет ли опечатки.');
        }

        foreach ($ips as $ip) {
            if (! $insecureAllowed && ! $this->isPublic($ip)) {
                throw new UnsafeUrl('Адреса внутренней сети использовать нельзя.');
            }
        }

        return ['url' => $url, 'host' => $host, 'port' => $parts['port'] ?? ($scheme === 'https' ? 443 : 80), 'ip' => $ips[0]];
    }

    private function isPublic(string $ip): bool
    {
        // Групповые, зарезервированные и вложенные в IPv6 адреса: фильтр PHP считает их публичными.
        $special = ['224.0.0.0/4', '240.0.0.0/4', 'ff00::/8', 'fec0::/10', '2001::/32', '2002::/16', '64:ff9b::/96', '64:ff9b:1::/48'];

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false && ! IpUtils::checkIp($ip, $special);
    }

    /** @return list<string> */
    protected function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $ips = array_filter(array_map(fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null, $records));

        // dns_get_record не читает /etc/hosts, а gethostbynamel — читает.
        return array_values($ips ?: (gethostbynamel($host) ?: []));
    }
}
