<?php

namespace App\Services\Webhooks;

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
     * @return array{host: string, port: int, ip: string}
     *
     * @throws UnsafeUrl
     */
    public function inspect(string $url): array
    {
        $insecureAllowed = (bool) config('booking.webhooks.allow_insecure_targets');
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = trim($parts['host'] ?? '', '[]');

        if ($host === '' || ! in_array($scheme, ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass'])) {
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
            if (! $insecureAllowed && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                throw new UnsafeUrl('Адреса внутренней сети использовать нельзя.');
            }
        }

        return ['host' => $host, 'port' => $parts['port'] ?? ($scheme === 'https' ? 443 : 80), 'ip' => $ips[0]];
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
