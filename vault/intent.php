<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/lib/SmtpMailer.php';
require_once __DIR__ . '/templates/welcome-email.php';

const VAULT_MAX_BODY_BYTES = 16384;
const VAULT_RATE_LIMIT_WINDOW_SECONDS = 900;
const VAULT_RATE_LIMIT_MAX = 5;
const VAULT_FROM_EMAIL = 'keeper@parloursociety.org';
const VAULT_FROM_NAME = 'The Conservatory of Conjury';

if (!defined('VAULT_INTENT_BOOTSTRAP_ONLY')) {
    vault_intent_main();
}

function vault_intent_main(): void
{
    try {
        vault_handle_intent_request();
    } catch (Throwable $e) {
        error_log('vault intent: ' . $e->getMessage());
        vault_json_response(500, ['ok' => false, 'error' => 'The declaration could not be recorded.']);
    }
}

function vault_handle_intent_request(): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $origin = vault_request_origin();

    if ($method === 'OPTIONS') {
        if (!vault_origin_allowed($origin)) {
            vault_json_response(403, ['ok' => false, 'error' => 'Forbidden.']);
        }
        vault_send_cors_headers($origin);
        http_response_code(204);
        exit;
    }

    if ($method !== 'POST') {
        if (vault_origin_allowed($origin)) {
            vault_send_cors_headers($origin);
        }
        vault_json_response(405, ['ok' => false, 'error' => 'Method not allowed.']);
    }

    if (!vault_origin_allowed($origin)) {
        vault_json_response(403, ['ok' => false, 'error' => 'Forbidden.']);
    }
    vault_send_cors_headers($origin);

    $contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '')));
    if ($contentType === '' || !str_starts_with($contentType, 'application/json')) {
        vault_json_response(415, ['ok' => false, 'error' => 'Content-Type must be application/json.']);
    }

    $raw = vault_read_raw_body();
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        vault_json_response(400, ['ok' => false, 'error' => 'Invalid JSON payload.']);
    }

    $botField = $payload['bot-field'] ?? '';
    if (is_string($botField) && trim($botField) !== '') {
        vault_json_response(200, ['ok' => true]);
    }

    $validated = vault_validate_payload($payload);
    if ($validated['ok'] !== true) {
        vault_json_response(400, ['ok' => false, 'error' => $validated['error']]);
    }

    $config = vault_load_config();
    $clientIp = vault_client_ip();

    $turnstileToken = $payload['cf-turnstile-response'] ?? '';
    if (!is_string($turnstileToken) || trim($turnstileToken) === '') {
        vault_json_response(400, ['ok' => false, 'error' => 'Verification is required.']);
    }
    if (!vault_verify_turnstile($config['TURNSTILE_SECRET_KEY'], trim($turnstileToken), $clientIp)) {
        vault_json_response(403, ['ok' => false, 'error' => 'Verification failed.']);
    }

    $ipHash = hash_hmac('sha256', $clientIp, $config['RATE_LIMIT_SALT']);
    if (vault_is_rate_limited($config, $ipHash)) {
        vault_json_response(429, ['ok' => false, 'error' => 'Too many requests. Please try again later.']);
    }

    $insert = vault_insert_intent($config, [
        'name' => $validated['name'],
        'email' => $validated['email'],
        'intent' => $validated['intent'],
        'source_path' => $validated['source_path'],
        'ip_hash' => $ipHash,
        'status' => 'waitlist',
    ]);

    if ($insert['duplicate'] === true) {
        vault_json_response(200, ['ok' => true]);
    }

    $rowId = $insert['id'];
    try {
        vault_send_welcome_email($config, $validated['name'], $validated['email']);
        if (is_string($rowId) && $rowId !== '') {
            vault_mark_welcome_sent($config, $rowId);
        }
    } catch (Throwable $e) {
        error_log('vault intent welcome email: ' . $e->getMessage());
    }

    $notifyEmail = $config['NOTIFY_EMAIL'] ?? '';
    if (is_string($notifyEmail) && $notifyEmail !== '') {
        try {
            vault_send_notify_email($config, $notifyEmail, $validated);
        } catch (Throwable $e) {
            error_log('vault intent notify email: ' . $e->getMessage());
        }
    }

    vault_json_response(200, ['ok' => true]);
}

function vault_json_response(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

function vault_request_origin(): string
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    return is_string($origin) ? trim($origin) : '';
}

function vault_origin_allowed(string $origin): bool
{
    if ($origin === 'https://www.parloursociety.org' || $origin === 'https://parloursociety.org') {
        return true;
    }
    return preg_match('#^https://deploy-preview-[0-9]+--theparloursociety\.netlify\.app$#', $origin) === 1;
}

function vault_send_cors_headers(string $origin): void
{
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept');
    header('Access-Control-Max-Age: 86400');
}

function vault_read_raw_body(): string
{
    $contentLength = $_SERVER['CONTENT_LENGTH'] ?? null;
    if (is_string($contentLength) && ctype_digit($contentLength) && (int) $contentLength > VAULT_MAX_BODY_BYTES) {
        vault_json_response(413, ['ok' => false, 'error' => 'Payload too large.']);
    }

    $raw = file_get_contents('php://input', false, null, 0, VAULT_MAX_BODY_BYTES + 1);
    if ($raw === false) {
        vault_json_response(400, ['ok' => false, 'error' => 'Unable to read request body.']);
    }
    if (strlen($raw) > VAULT_MAX_BODY_BYTES) {
        vault_json_response(413, ['ok' => false, 'error' => 'Payload too large.']);
    }
    return $raw;
}

/**
 * @param array<string, mixed> $payload
 * @return array{ok: true, name: string, email: string, intent: string, source_path: ?string}|array{ok: false, error: string}
 */
function vault_validate_payload(array $payload): array
{
    $name = vault_string_field($payload, 'name');
    $email = vault_string_field($payload, 'email');
    $intent = vault_string_field($payload, 'intent');

    if ($name === null || $email === null || $intent === null) {
        return ['ok' => false, 'error' => 'Name, email, and intent are required.'];
    }

    $name = trim($name);
    $email = trim($email);
    $intent = trim($intent);

    if ($name === '' || vault_char_length($name) > 120 || vault_has_control_chars($name)) {
        return ['ok' => false, 'error' => 'Please enter a valid name.'];
    }

    if (
        vault_char_length($email) < 3
        || vault_char_length($email) > 254
        || vault_has_control_chars($email)
        || filter_var($email, FILTER_VALIDATE_EMAIL) === false
    ) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }

    $intentLength = vault_char_length($intent);
    if ($intentLength < 10 || $intentLength > 3000 || str_contains($intent, "\0")) {
        return ['ok' => false, 'error' => 'Please share a fuller declaration of intent.'];
    }

    $sourcePath = null;
    if (array_key_exists('source_path', $payload) && $payload['source_path'] !== null && $payload['source_path'] !== '') {
        if (!is_string($payload['source_path'])) {
            return ['ok' => false, 'error' => 'Invalid source path.'];
        }
        $candidate = trim($payload['source_path']);
        if (!vault_valid_source_path($candidate)) {
            return ['ok' => false, 'error' => 'Invalid source path.'];
        }
        $sourcePath = $candidate;
    }

    return [
        'ok' => true,
        'name' => $name,
        'email' => $email,
        'intent' => $intent,
        'source_path' => $sourcePath,
    ];
}

function vault_string_field(array $payload, string $key): ?string
{
    if (!array_key_exists($key, $payload) || !is_string($payload[$key])) {
        return null;
    }
    return $payload[$key];
}

function vault_char_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function vault_has_control_chars(string $value): bool
{
    return preg_match('/[\x00-\x1F\x7F]/', $value) === 1;
}

function vault_valid_source_path(string $path): bool
{
    if ($path === '' || vault_char_length($path) > 200) {
        return false;
    }
    if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
        return false;
    }
    if (vault_has_control_chars($path) || str_contains($path, '\\') || str_contains($path, '://')) {
        return false;
    }
    return preg_match('#^/[A-Za-z0-9/_\.\-]*$#', $path) === 1;
}

function vault_hostname_allowed(string $hostname): bool
{
    $hostname = strtolower(trim($hostname));
    return in_array($hostname, [
        'parloursociety.org',
        'www.parloursociety.org',
        'theparloursociety.netlify.app',
    ], true);
}

function vault_client_ip(): string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ];
    foreach ($candidates as $candidate) {
        if (is_string($candidate) && filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
            return $candidate;
        }
    }
    return '0.0.0.0';
}

/**
 * @return array{
 *   TURNSTILE_SECRET_KEY: string,
 *   SUPABASE_URL: string,
 *   SUPABASE_SERVICE_ROLE_KEY: string,
 *   SMTP_HOST: string,
 *   SMTP_PORT: string,
 *   SMTP_USER: string,
 *   SMTP_PASS: string,
 *   RATE_LIMIT_SALT: string,
 *   NOTIFY_EMAIL?: string
 * }
 */
function vault_load_config(): array
{
    $path = getenv('VAULT_ENV_PATH');
    if (!is_string($path) || $path === '') {
        $path = '/home/parlour/.vault-env';
    }

    $parsed = vault_parse_env_file($path);
    $required = [
        'TURNSTILE_SECRET_KEY',
        'SUPABASE_URL',
        'SUPABASE_SERVICE_ROLE_KEY',
        'SMTP_HOST',
        'SMTP_PORT',
        'SMTP_USER',
        'SMTP_PASS',
        'RATE_LIMIT_SALT',
    ];

    foreach ($required as $key) {
        if (!isset($parsed[$key]) || $parsed[$key] === '') {
            error_log('vault intent: missing config key ' . $key);
            vault_json_response(500, ['ok' => false, 'error' => 'The declaration could not be recorded.']);
        }
    }

    $port = (int) $parsed['SMTP_PORT'];
    if ($port !== 465 && $port !== 587) {
        error_log('vault intent: invalid SMTP_PORT');
        vault_json_response(500, ['ok' => false, 'error' => 'The declaration could not be recorded.']);
    }

    $parsed['SUPABASE_URL'] = rtrim($parsed['SUPABASE_URL'], '/');
    return $parsed;
}

/**
 * @return array<string, string>
 */
function vault_parse_env_file(string $path): array
{
    if (!is_readable($path)) {
        error_log('vault intent: env file is not readable');
        vault_json_response(500, ['ok' => false, 'error' => 'The declaration could not be recorded.']);
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        error_log('vault intent: unable to read env file');
        vault_json_response(500, ['ok' => false, 'error' => 'The declaration could not be recorded.']);
    }

    $values = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $eq = strpos($line, '=');
        if ($eq === false) {
            continue;
        }
        $key = trim(substr($line, 0, $eq));
        $value = trim(substr($line, $eq + 1));
        if ($key === '' || preg_match('/^[A-Z0-9_]+$/', $key) !== 1) {
            continue;
        }
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }
        $values[$key] = $value;
    }

    return $values;
}

function vault_verify_turnstile(string $secret, string $token, string $clientIp): bool
{
    $response = vault_http_request(
        'POST',
        'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query([
            'secret' => $secret,
            'response' => $token,
            'remoteip' => $clientIp,
        ], '', '&'),
    );

    if ($response['status'] < 200 || $response['status'] >= 300) {
        error_log('vault intent: turnstile HTTP ' . $response['status']);
        return false;
    }

    $decoded = json_decode($response['body'], true);
    if (!is_array($decoded) || ($decoded['success'] ?? false) !== true) {
        return false;
    }

    $hostname = $decoded['hostname'] ?? '';
    return is_string($hostname) && vault_hostname_allowed($hostname);
}

function vault_is_rate_limited(array $config, string $ipHash): bool
{
    $since = gmdate('c', time() - VAULT_RATE_LIMIT_WINDOW_SECONDS);
    $url = $config['SUPABASE_URL']
        . '/rest/v1/conservatory_intents?select=id'
        . '&ip_hash=eq.' . rawurlencode($ipHash)
        . '&created_at=gte.' . rawurlencode($since)
        . '&limit=' . VAULT_RATE_LIMIT_MAX;

    $response = vault_supabase_request($config, 'GET', $url);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        error_log('vault intent: rate-limit query failed with HTTP ' . $response['status']);
        vault_json_response(500, ['ok' => false, 'error' => 'The declaration could not be recorded.']);
    }

    $rows = json_decode($response['body'], true);
    return is_array($rows) && count($rows) >= VAULT_RATE_LIMIT_MAX;
}

/**
 * @param array<string, mixed> $row
 * @return array{duplicate: bool, id: ?string}
 */
function vault_insert_intent(array $config, array $row): array
{
    $url = $config['SUPABASE_URL'] . '/rest/v1/conservatory_intents';
    $response = vault_supabase_request(
        $config,
        'POST',
        $url,
        json_encode($row, JSON_UNESCAPED_SLASHES),
        ['Prefer: resolution=ignore-duplicates,return=representation'],
    );

    if ($response['status'] === 409) {
        return ['duplicate' => true, 'id' => null];
    }

    if ($response['status'] < 200 || $response['status'] >= 300) {
        error_log('vault intent: insert failed with HTTP ' . $response['status']);
        vault_json_response(500, ['ok' => false, 'error' => 'The declaration could not be recorded.']);
    }

    $decoded = json_decode($response['body'], true);
    if (!is_array($decoded) || $decoded === []) {
        return ['duplicate' => true, 'id' => null];
    }

    $first = $decoded[0] ?? $decoded;
    $id = is_array($first) && isset($first['id']) && is_string($first['id']) ? $first['id'] : null;
    return ['duplicate' => false, 'id' => $id];
}

function vault_mark_welcome_sent(array $config, string $id): void
{
    $url = $config['SUPABASE_URL'] . '/rest/v1/conservatory_intents?id=eq.' . rawurlencode($id);
    $response = vault_supabase_request(
        $config,
        'PATCH',
        $url,
        json_encode(['welcome_email_sent_at' => gmdate('c')], JSON_UNESCAPED_SLASHES),
        ['Prefer: return=minimal'],
    );
    if ($response['status'] < 200 || $response['status'] >= 300) {
        error_log('vault intent: failed to stamp welcome_email_sent_at HTTP ' . $response['status']);
    }
}

function vault_send_welcome_email(array $config, string $name, string $email): void
{
    $rendered = vault_render_welcome_email($name);
    vault_smtp_send(
        $config,
        ['email' => $email, 'name' => $name],
        $rendered['subject'],
        $rendered['text'],
        $rendered['html'],
    );
}

/**
 * @param array{name: string, email: string, intent: string, source_path: ?string} $validated
 */
function vault_send_notify_email(array $config, string $notifyEmail, array $validated): void
{
    SmtpMailer::assertSafeMailbox($notifyEmail, 'NOTIFY_EMAIL');
    $source = $validated['source_path'] ?? '';
    $text = "A new Conservatory declaration of intent was recorded.\n\n"
        . 'Name: ' . $validated['name'] . "\n"
        . 'Email: ' . $validated['email'] . "\n"
        . 'Source path: ' . ($source !== '' && $source !== null ? $source : '(none)') . "\n\n"
        . "Intent:\n" . $validated['intent'] . "\n";

    vault_smtp_send(
        $config,
        ['email' => $notifyEmail, 'name' => ''],
        'New Conservatory declaration of intent',
        $text,
        null,
    );
}

/**
 * @param array{email: string, name?: string} $to
 */
function vault_smtp_send(array $config, array $to, string $subject, string $text, ?string $html): void
{
    $mailer = new SmtpMailer(
        $config['SMTP_HOST'],
        (int) $config['SMTP_PORT'],
        $config['SMTP_USER'],
        $config['SMTP_PASS'],
    );
    $mailer->send(
        ['email' => VAULT_FROM_EMAIL, 'name' => VAULT_FROM_NAME],
        $to,
        $subject,
        $text,
        $html,
        ['email' => VAULT_FROM_EMAIL, 'name' => ''],
    );
}

/**
 * @param list<string> $extraHeaders
 * @return array{status: int, body: string}
 */
function vault_supabase_request(
    array $config,
    string $method,
    string $url,
    ?string $body = null,
    array $extraHeaders = [],
): array {
    $headers = array_merge([
        'apikey: ' . $config['SUPABASE_SERVICE_ROLE_KEY'],
        'Authorization: Bearer ' . $config['SUPABASE_SERVICE_ROLE_KEY'],
        'Content-Type: application/json',
        'Accept: application/json',
    ], $extraHeaders);

    return vault_http_request($method, $url, $headers, $body);
}

/**
 * @param list<string> $headers
 * @return array{status: int, body: string}
 */
function vault_http_request(string $method, string $url, array $headers, ?string $body = null): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Unable to initialize HTTP client.');
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $responseBody = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($responseBody === false) {
            throw new RuntimeException('HTTP request failed: ' . $error);
        }
        return ['status' => $status, 'body' => (string) $responseBody];
    }

    $headerLines = implode("\r\n", $headers);
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => $headerLines,
            'content' => $body ?? '',
            'timeout' => 15,
            'ignore_errors' => true,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $responseBody = @file_get_contents($url, false, $context);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches) === 1) {
        $status = (int) $matches[1];
    }
    if ($responseBody === false) {
        throw new RuntimeException('HTTP request failed.');
    }
    return ['status' => $status, 'body' => $responseBody];
}
