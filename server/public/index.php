<?php

declare(strict_types=1);

const MAX_REQUEST_BYTES = 16_384;
const MAX_URL_LENGTH = 2_048;

function respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function database(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $name = getenv('DB_NAME') ?: 'simple_analytics';
    $user = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASSWORD') ?: '';

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $name
    );

    $connection = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $connection->exec("SET time_zone = '+00:00'");

    return $connection;
}

function requestOrigin(): ?string
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
    return is_string($origin) && $origin !== '' ? rtrim($origin, '/') : null;
}

function findClientByToken(PDO $database, string $token): ?array
{
    $statement = $database->prepare(
        'SELECT id, name, domain, token FROM clients WHERE token = :token LIMIT 1'
    );
    $statement->execute(['token' => $token]);
    $client = $statement->fetch();

    return $client === false ? null : $client;
}

function findClientByDomain(PDO $database, string $domain): ?array
{
    $statement = $database->prepare(
        'SELECT id, name, domain, token FROM clients WHERE domain = :domain LIMIT 1'
    );
    $statement->execute(['domain' => $domain]);
    $client = $statement->fetch();

    return $client === false ? null : $client;
}

function allowCorsFor(string $origin): void
{
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 600');
    header('Vary: Origin');
}

function isUuid(string $value): bool
{
    return preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
        $value
    ) === 1;
}

function urlOrigin(string $url): ?string
{
    $parts = parse_url($url);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
        return null;
    }

    $scheme = strtolower((string) $parts['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return null;
    }

    $origin = $scheme . '://' . strtolower((string) $parts['host']);
    if (isset($parts['port'])) {
        $origin .= ':' . $parts['port'];
    }

    return $origin;
}

function handlePreflight(PDO $database): never
{
    $origin = requestOrigin();
    if ($origin === null || findClientByDomain($database, $origin) === null) {
        respond(403, ['error' => 'Origin is not registered.']);
    }

    allowCorsFor($origin);
    http_response_code(204);
    exit;
}

function requireString(array $payload, string $field, int $maximumLength): string
{
    $value = $payload[$field] ?? null;
    if (!is_string($value) || $value === '' || strlen($value) > $maximumLength) {
        respond(422, ['error' => sprintf('%s is invalid.', $field)]);
    }

    return $value;
}

function handleVisit(PDO $database): never
{
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($contentType !== 'application/json') {
        respond(415, ['error' => 'Content-Type must be application/json.']);
    }

    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > MAX_REQUEST_BYTES) {
        respond(413, ['error' => 'Request body is too large.']);
    }

    $rawBody = file_get_contents('php://input', false, null, 0, MAX_REQUEST_BYTES + 1);
    if ($rawBody === false || strlen($rawBody) > MAX_REQUEST_BYTES) {
        respond(413, ['error' => 'Request body is too large.']);
    }

    try {
        $payload = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        respond(400, ['error' => 'Request body must contain valid JSON.']);
    }

    if (!is_array($payload)) {
        respond(400, ['error' => 'Request body must be a JSON object.']);
    }

    $siteToken = requireString($payload, 'siteToken', 128);
    $eventType = requireString($payload, 'eventType', 50);
    $visitorId = requireString($payload, 'visitorId', 36);
    $pageUrl = requireString($payload, 'pageUrl', MAX_URL_LENGTH);

    if ($eventType !== 'page_view') {
        respond(422, ['error' => 'Unsupported eventType.']);
    }

    if (!isUuid($visitorId)) {
        respond(422, ['error' => 'visitorId must be a UUID.']);
    }

    if (filter_var($pageUrl, FILTER_VALIDATE_URL) === false || urlOrigin($pageUrl) === null) {
        respond(422, ['error' => 'pageUrl must be a valid HTTP or HTTPS URL.']);
    }

    $client = findClientByToken($database, $siteToken);
    if ($client === null) {
        respond(401, ['error' => 'Unknown site token.']);
    }

    $origin = requestOrigin();
    $registeredDomain = rtrim((string) $client['domain'], '/');
    if ($origin === null || strcasecmp($origin, $registeredDomain) !== 0) {
        respond(403, ['error' => 'Origin does not match the registered client domain.']);
    }

    if (strcasecmp((string) urlOrigin($pageUrl), $registeredDomain) !== 0) {
        respond(422, ['error' => 'pageUrl does not belong to the registered client domain.']);
    }

    allowCorsFor($origin);

    $urlParts = parse_url($pageUrl);
    $pagePath = isset($urlParts['path']) && $urlParts['path'] !== ''
        ? (string) $urlParts['path']
        : '/';

    $referrer = $payload['referrer'] ?? null;
    if ($referrer !== null && (!is_string($referrer) || strlen($referrer) > MAX_URL_LENGTH)) {
        respond(422, ['error' => 'referrer is invalid.']);
    }

    $statement = $database->prepare(
        'INSERT INTO events (
            eventType,
            client_id,
            visitorUuid,
            pageUrl,
            pagePath,
            referrer,
            receivedAt
        ) VALUES (
            :event_type,
            :client_id,
            :visitor_id,
            :page_url,
            :page_path,
            :referrer,
            UTC_TIMESTAMP(6)
        )'
    );
    $statement->execute([
        'event_type' => $eventType,
        'client_id' => $client['id'],
        'visitor_id' => strtolower($visitorId),
        'page_url' => $pageUrl,
        'page_path' => $pagePath,
        'referrer' => $referrer,
    ]);

    respond(201, [
        'status' => 'recorded',
        'eventId' => (int) $database->lastInsertId(),
    ]);
}

function parseDate(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value,
        new DateTimeZone('UTC')
    );

    return $date instanceof DateTimeImmutable && $date->format('Y-m-d') === $value
        ? $date
        : null;
}

function dashboardClients(PDO $database): array
{
    $statement = $database->query(
        'SELECT id, name, domain FROM clients ORDER BY name, id'
    );

    return $statement->fetchAll();
}

function dashboardRows(
    PDO $database,
    DateTimeImmutable $startDate,
    DateTimeImmutable $endDate,
    ?int $clientId
): array {
    $sql = 'SELECT
                clients.id AS clientId,
                clients.name AS clientName,
                clients.domain,
                events.pagePath,
                COUNT(DISTINCT events.visitorUuid) AS uniqueVisitors
            FROM events
            INNER JOIN clients ON clients.id = events.client_id
            WHERE events.eventType = :event_type
              AND events.receivedAt >= :start_at
              AND events.receivedAt < :end_at';

    $parameters = [
        'event_type' => 'page_view',
        'start_at' => $startDate->format('Y-m-d 00:00:00'),
        'end_at' => $endDate->modify('+1 day')->format('Y-m-d 00:00:00'),
    ];

    if ($clientId !== null) {
        $sql .= ' AND clients.id = :client_id';
        $parameters['client_id'] = $clientId;
    }

    $sql .= ' GROUP BY
                  clients.id,
                  clients.name,
                  clients.domain,
                  events.pagePath
              ORDER BY
                  uniqueVisitors DESC,
                  clients.name ASC,
                  events.pagePath ASC';

    $statement = $database->prepare($sql);
    $statement->execute($parameters);

    return $statement->fetchAll();
}

function handleDashboard(PDO $database): never
{
    $clients = dashboardClients($database);
    $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
    $defaultStart = $today->modify('-6 days');

    $startValue = is_string($_GET['start_date'] ?? null)
        ? $_GET['start_date']
        : $defaultStart->format('Y-m-d');
    $endValue = is_string($_GET['end_date'] ?? null)
        ? $_GET['end_date']
        : $today->format('Y-m-d');
    $clientValue = is_string($_GET['client_id'] ?? null)
        ? $_GET['client_id']
        : '';

    $errors = [];
    $startDate = parseDate($startValue);
    $endDate = parseDate($endValue);
    $selectedClientId = null;

    if ($startDate === null) {
        $errors[] = 'Start date must be a valid date.';
    }

    if ($endDate === null) {
        $errors[] = 'End date must be a valid date.';
    }

    if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
        $errors[] = 'Start date cannot be after end date.';
    }

    if ($clientValue !== '') {
        if (!ctype_digit($clientValue) || (int) $clientValue < 1) {
            $errors[] = 'Selected client is invalid.';
        } else {
            $selectedClientId = (int) $clientValue;
            $clientExists = array_filter(
                $clients,
                static fn (array $client): bool => (int) $client['id'] === $selectedClientId
            );

            if ($clientExists === []) {
                $errors[] = 'Selected client does not exist.';
            }
        }
    }

    $rows = [];
    if ($errors === [] && $startDate !== null && $endDate !== null) {
        $rows = dashboardRows($database, $startDate, $endDate, $selectedClientId);
    } else {
        http_response_code(422);
    }

    $uniquePageVisits = array_sum(array_map(
        static fn (array $row): int => (int) $row['uniqueVisitors'],
        $rows
    ));

    header('Content-Type: text/html; charset=utf-8');
    require dirname(__DIR__) . '/templates/dashboard.php';
    exit;
}

try {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

    if ($path === '/') {
        header('Location: /dashboard', true, 302);
        exit;
    }

    $database = database();

    if ($path === '/dashboard') {
        if ($method !== 'GET') {
            header('Allow: GET');
            respond(405, ['error' => 'Method not allowed.']);
        }

        handleDashboard($database);
    }

    if ($path !== '/api/visits') {
        respond(404, ['error' => 'Route not found.']);
    }

    if ($method === 'OPTIONS') {
        handlePreflight($database);
    }

    if ($method !== 'POST') {
        header('Allow: POST, OPTIONS');
        respond(405, ['error' => 'Method not allowed.']);
    }

    handleVisit($database);
} catch (PDOException $exception) {
    error_log($exception->getMessage());
    respond(500, ['error' => 'Database operation failed.']);
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    respond(500, ['error' => 'Unexpected server error.']);
}
