<?php

namespace HOAKit\AI;

/** The only execution boundary for provider cURL calls, including catalog/probe calls. */
final class AuditedProviderTransport
{
    public static function execute(\CurlHandle $ch, string $endpoint, string $model = '', string $feature = 'provider_client', bool $includesHeaders = false): string|bool
    {
        $requestId = '';
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($handle, string $line) use (&$requestId): int {
            if (preg_match('/^HTTP\//i', $line)) $requestId = '';
            if (stripos($line, 'request-id:') === 0) $requestId = trim(substr($line, 11));
            return strlen($line);
        });
        $id = AiUsageAudit::start($endpoint, $model, $feature);
        try {
            $raw = curl_exec($ch);
        } catch (\Throwable $e) {
            AiUsageAudit::finish($id, $endpoint, $model, 0, '', null, true);
            throw $e;
        }
        $body = is_string($raw) ? ($includesHeaders ? substr($raw, (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE)) : $raw) : '';
        $json = json_decode($body, true);
        AiUsageAudit::finish($id, $endpoint, $model, (int)curl_getinfo($ch, CURLINFO_HTTP_CODE), $requestId, is_array($json) ? $json : null, $raw === false);
        return $raw;
    }
}
