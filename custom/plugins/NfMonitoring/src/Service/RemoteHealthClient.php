<?php declare(strict_types=1);

namespace Nf\Monitoring\Service;

use Nf\Monitoring\Core\Content\MonitoredSite\MonitoredSiteEntity;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class RemoteHealthClient
{
    private const string CHECK_PATH = '/api/_info/system-health-check?context=pre_rollout';

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    public function check(MonitoredSiteEntity $site): HealthCheckResult
    {
        $baseUrl = $this->normalizeBaseUrl($site->getBaseUrl());
        if ($baseUrl === null) {
            return new HealthCheckResult(false, null, 'The shop URL is not a valid http or https URL.', $site->getBaseUrl());
        }

        $baseUrl = $this->resolveReachableBaseUrl($baseUrl);

        try {
            $authorization = $this->authorizationHeader($site, $baseUrl);
        } catch (TransportExceptionInterface $exception) {
            return new HealthCheckResult(false, null, $this->transportMessage($exception), $baseUrl);
        } catch (\RuntimeException $exception) {
            return new HealthCheckResult(false, null, $exception->getMessage(), $baseUrl);
        }

        $startedAt = hrtime(true);
        try {
            $response = $this->httpClient->request('GET', $baseUrl . self::CHECK_PATH, [
                'timeout' => 20,
                'max_duration' => 25,
                'max_redirects' => 0,
                'headers' => [
                    'Authorization' => $authorization,
                    'Accept' => 'application/json',
                ],
            ]);
            $status = $response->getStatusCode();
            $body = $response->getContent(false);
        } catch (TransportExceptionInterface $exception) {
            return new HealthCheckResult(false, null, $this->transportMessage($exception), $baseUrl, [], $this->elapsedMs($startedAt));
        }

        $verdict = $this->interpret($status, $body);

        return new HealthCheckResult($verdict['healthy'], $status, $verdict['message'], $baseUrl, $verdict['checks'], $this->elapsedMs($startedAt));
    }

    /**
     * @return array{healthy: bool, message: string, checks: list<array<string, mixed>>}
     */
    public function interpret(int $statusCode, string $body): array
    {
        if ($statusCode >= 400) {
            return $this->failure($this->httpErrorMessage($statusCode, $body));
        }

        try {
            /** @var mixed $decoded */
            $decoded = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->failure('The health check did not return JSON.');
        }

        if (!\is_array($decoded) || !isset($decoded['checks']) || !\is_array($decoded['checks'])) {
            return $this->failure('The health check response has no checks.');
        }

        if ($decoded['checks'] === []) {
            return $this->failure('The health check returned no checks.');
        }

        $checks = $this->normalizeChecks($decoded['checks']);
        if ($checks === []) {
            return $this->failure('Every system check was skipped.');
        }

        $message = $this->describe($checks);
        if ($message !== '') {
            return ['healthy' => false, 'message' => $message, 'checks' => $checks];
        }

        return ['healthy' => true, 'message' => 'All system health checks passed.', 'checks' => $checks];
    }

    private function authorizationHeader(MonitoredSiteEntity $site, string $baseUrl): string
    {
        $accessKey = trim($site->getAccessKey());
        if ($accessKey === '') {
            throw new \RuntimeException('The API key is empty.');
        }

        $secret = trim((string) $site->getSecretAccessKey());
        if ($secret === '') {
            throw new \RuntimeException('The API secret is empty.');
        }

        $response = $this->httpClient->request('POST', $baseUrl . '/api/oauth/token', [
            'timeout' => 20,
            'max_duration' => 25,
            'max_redirects' => 0,
            'headers' => ['Accept' => 'application/json'],
            'body' => [
                'grant_type' => 'client_credentials',
                'client_id' => $accessKey,
                'client_secret' => $secret,
            ],
        ]);

        $status = $response->getStatusCode();
        $body = $response->getContent(false);
        if ($status !== 200) {
            throw new \RuntimeException($this->httpErrorMessage($status, $body));
        }

        try {
            /** @var mixed $payload */
            $payload = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('The access token response was not JSON.');
        }

        $token = \is_array($payload) ? ($payload['access_token'] ?? null) : null;
        if (!\is_string($token) || $token === '') {
            throw new \RuntimeException('The access token response did not contain a token.');
        }

        return 'Bearer ' . $token;
    }

    private function resolveReachableBaseUrl(string $baseUrl): string
    {
        $probePath = '/api/_info/health-check';

        try {
            $response = $this->httpClient->request('GET', $baseUrl . $probePath, [
                'timeout' => 15,
                'max_duration' => 20,
                'max_redirects' => 3,
            ]);
            $response->getStatusCode();
            $effective = (string) $response->getInfo('url');
        } catch (TransportExceptionInterface) {
            return $baseUrl;
        }

        $parts = parse_url($effective);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return $baseUrl;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (!\in_array($scheme, ['http', 'https'], true)) {
            return $baseUrl;
        }

        $path = (string) ($parts['path'] ?? '');
        if (str_ends_with($path, $probePath)) {
            $path = substr($path, 0, -\strlen($probePath));
        }
        $path = rtrim($path, '/');

        $resolved = $scheme . '://' . $parts['host'];
        if (isset($parts['port'])) {
            $resolved .= ':' . $parts['port'];
        }

        return $resolved . $path;
    }

    private function normalizeBaseUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }

        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        $parts = parse_url($url);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (!\in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $normalized = $scheme . '://' . $parts['host'];
        if (isset($parts['port'])) {
            $normalized .= ':' . $parts['port'];
        }

        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        if (str_ends_with(strtolower($path), '/api')) {
            $path = rtrim(substr($path, 0, -4), '/');
        }

        return $normalized . $path;
    }

    /**
     * @param list<mixed> $checks
     *
     * @return list<array<string, mixed>>
     */
    private function normalizeChecks(array $checks): array
    {
        $normalized = [];
        foreach ($checks as $check) {
            if (!\is_array($check) || \count($normalized) >= 40) {
                continue;
            }

            $status = (string) ($check['status'] ?? '');
            if ($status === 'SKIPPED') {
                continue;
            }

            $healthy = $check['healthy'] ?? null;
            $normalized[] = [
                'name' => $this->limit((string) ($check['name'] ?? 'check'), 120),
                'status' => $this->limit($status, 32),
                'healthy' => \is_bool($healthy) ? $healthy : null,
                'message' => $this->limit((string) ($check['message'] ?? ''), 500),
                'pages' => $this->normalizePages($check['extra'] ?? []),
            ];
        }

        return $normalized;
    }

    /**
     * @return list<array{url: string, responseCode: ?int, responseTimeMs: ?int, errorMessage: string}>
     */
    private function normalizePages(mixed $extra): array
    {
        if (!\is_array($extra)) {
            return [];
        }

        $pages = [];
        foreach ($extra as $item) {
            if (!\is_array($item) || \count($pages) >= 10) {
                continue;
            }

            $url = (string) ($item['storefrontUrl'] ?? $item['url'] ?? '');
            if ($url === '') {
                continue;
            }

            $responseTime = $item['responseTime'] ?? null;
            $pages[] = [
                'url' => $this->limit($url, 500),
                'responseCode' => isset($item['responseCode']) ? (int) $item['responseCode'] : null,
                'responseTimeMs' => is_numeric($responseTime) ? (int) round((float) $responseTime * 1000) : null,
                'errorMessage' => $this->limit(trim((string) ($item['errorMessage'] ?? '')), 1000),
            ];
        }

        return $pages;
    }

    /**
     * @param list<array<string, mixed>> $checks
     */
    private function describe(array $checks): string
    {
        $lines = [];
        foreach ($checks as $check) {
            $status = (string) $check['status'];
            $healthy = $check['healthy'];
            $failed = \in_array($status, ['ERROR', 'FAILURE', 'WARNING'], true) || $healthy === false;
            if (!$failed) {
                continue;
            }

            $message = (string) $check['message'];
            $lines[] = $check['name'] . ': ' . ($message !== '' ? $message : $status);

            $pages = \is_array($check['pages']) ? $check['pages'] : [];
            $problemPages = array_values(array_filter($pages, static function (mixed $page): bool {
                if (!\is_array($page)) {
                    return false;
                }

                $code = $page['responseCode'] ?? null;
                $error = (string) ($page['errorMessage'] ?? '');

                return (\is_int($code) && $code >= 400) || $error !== '';
            }));
            if ($problemPages === []) {
                $problemPages = $pages;
            }

            foreach ($problemPages as $page) {
                if (!\is_array($page)) {
                    continue;
                }

                $line = (string) $page['url'];
                if (isset($page['responseCode']) && \is_int($page['responseCode'])) {
                    $line .= ' HTTP ' . $page['responseCode'];
                }

                $error = $this->shortError((string) ($page['errorMessage'] ?? ''));
                if ($error !== '') {
                    $line .= ': ' . $error;
                }

                $lines[] = $line;
            }
        }

        return $this->limit(implode("\n", $lines));
    }

    /**
     * @return array{healthy: bool, message: string, checks: list<array<string, mixed>>}
     */
    private function failure(string $message): array
    {
        return ['healthy' => false, 'message' => $message, 'checks' => []];
    }

    private function httpErrorMessage(int $statusCode, string $body): string
    {
        $detail = '';
        try {
            /** @var mixed $decoded */
            $decoded = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
            if (\is_array($decoded)) {
                $error = $decoded['errors'][0]['detail'] ?? null;
                $detail = (string) ($decoded['error_description'] ?? $decoded['message'] ?? $error ?? '');
            }
        } catch (\JsonException) {
            $detail = trim(strip_tags($body));
        }

        $detail = $this->limit($detail, 500);
        if ($detail === '') {
            return \sprintf('Request failed with HTTP %d.', $statusCode);
        }

        return \sprintf('Request failed with HTTP %d. %s', $statusCode, $detail);
    }

    private function transportMessage(TransportExceptionInterface $exception): string
    {
        $message = trim($exception->getMessage());
        if ($message === '') {
            return 'The shop could not be reached.';
        }

        return $this->limit('The shop could not be reached. ' . $message);
    }

    private function shortError(string $error): string
    {
        $marker = ' with these parameters:';
        $cut = strpos($error, $marker);
        if ($cut !== false) {
            $error = substr($error, 0, $cut);
        }

        return $this->limit(trim($error), 400);
    }

    private function elapsedMs(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }

    private function limit(string $message, int $length = 4000): string
    {
        if (mb_strlen($message) <= $length) {
            return $message;
        }

        return mb_substr($message, 0, $length);
    }
}
