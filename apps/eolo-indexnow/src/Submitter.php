<?php
namespace App\Apps\EoloIndexNow;

use App\Core\Apps\AppContext;
use App\Core\LanguageService;

/**
 * Submitter — performs HTTP POST queries to IndexNow engine and pings,
 * then logs the outcomes.
 */
final class Submitter
{
    /** Submit a URL to IndexNow and record the response in the DB. */
    public static function submit(string $url, string $entityType, ?int $entityId, AppContext $ctx): array
    {
        $settings = $ctx->settings();
        $key = $settings->key ?? '';
        if ($key === '') {
            return [false, LanguageService::translate('indexnow_key_missing')];
        }

        // Host parsing from URLROOT
        $host = parse_url(URLROOT, PHP_URL_HOST) ?: 'localhost';
        
        // Remove trailing slashes and normalize key path
        $keyLocation = rtrim(URLROOT, '/') . '/' . $key . '.txt';

        $payload = [
            'host'        => $host,
            'key'         => $key,
            'keyLocation' => $keyLocation,
            'urlList'     => [$url],
        ];

        $ch = curl_init('https://api.indexnow.org/IndexNow');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json; charset=utf-8'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);

        $response = curl_exec($ch);
        $code     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $ok = ($code === 200 || $code === 202);
        $resBody = is_string($response) ? trim($response) : '';
        if ($resBody === '' && !$ok) {
            $resBody = 'HTTP Error ' . $code;
        }

        // Persist to database log
        try {
            $db = \App\Core\Database::getInstance();
            $db->query("INSERT INTO app_indexnow_log (entity_type, entity_id, url, engine, response_code, response_body) 
                        VALUES (:type, :id, :url, 'IndexNow', :code, :body)");
            $db->bind(':type', $entityType);
            $db->bind(':id', $entityId);
            $db->bind(':url', $url);
            $db->bind(':code', (int) $code);
            $db->bind(':body', mb_substr($resBody, 0, 1000));
            $db->execute();
        } catch (\Throwable $e) {
            app_log('[indexnow] db logging failed: ' . $e->getMessage());
        }

        $message = $ok
            ? LanguageService::translate('indexnow_url_sent')
            : str_replace('{code}', (string) $code, LanguageService::translate('indexnow_engine_error'));
        return [$ok, $message];
    }
}
