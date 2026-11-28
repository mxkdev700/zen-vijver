<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
if ($origin !== '' && preg_match('#^https?://([^/]+)#', $origin, $matches) === 1) {
    $originHost = strtolower($matches[1]);
    $requestHost = strtolower($host);
    if ($originHost === $requestHost || str_ends_with($originHost, '.' . $requestHost)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }
}

header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Mail config missing']);
    exit;
}

/** @var array<string, mixed> $config */
$config = require $configPath;
require_once __DIR__ . '/SmtpMailer.php';

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '[]', true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

$name = trim((string) ($data['name'] ?? ''));
$email = trim((string) ($data['email'] ?? ''));
$phone = trim((string) ($data['phone'] ?? ''));
$projectType = trim((string) ($data['projectType'] ?? ''));
$location = trim((string) ($data['location'] ?? ''));
$details = trim((string) ($data['details'] ?? ''));

if (mb_strlen($name) < 2) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid name']);
    exit;
}

if ($email === '' && $phone === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Email or phone required']);
    exit;
}

if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid email']);
    exit;
}

if (mb_strlen($details) < 10) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Invalid details']);
    exit;
}

$projectLabels = [
    'garden-pond' => 'Tuinvijver',
    'swim-pond' => 'Zwembad',
    'koi-pond' => 'Koivijver',
    'equipment' => 'Apparatuur / onderhoud',
    'other' => 'Anders',
];
$projectLabel = $projectLabels[$projectType] ?? ($projectType !== '' ? $projectType : '—');

$notifyTo = array_values(array_filter(array_map('strval', $config['notify_to'] ?? [])));
if ($notifyTo === []) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No notify recipients']);
    exit;
}

$internalBody = implode("\n", [
    'Nieuwe aanvraag via zenvijver.nl',
    '',
    'Naam: ' . $name,
    'E-mail: ' . ($email !== '' ? $email : '—'),
    'Telefoon: ' . ($phone !== '' ? $phone : '—'),
    'Type project: ' . $projectLabel,
    'Plaats / regio: ' . ($location !== '' ? $location : '—'),
    '',
    'Projectdetails:',
    $details,
    '',
    'Verzonden op: ' . date('Y-m-d H:i:s'),
]);

try {
    $infoMailer = new SmtpMailer(
        (string) $config['smtp_host'],
        (int) $config['smtp_port'],
        (string) $config['info_email'],
        (string) $config['info_password'],
    );

    $infoMailer->send(
        $notifyTo,
        (string) $config['info_email'],
        (string) $config['info_name'],
        'Nieuwe offerteaanvraag via zenvijver.nl',
        $internalBody,
        $email !== '' ? $email : null,
    );

    if ($email !== '') {
        $noreplyMailer = new SmtpMailer(
            (string) $config['smtp_host'],
            (int) $config['smtp_port'],
            (string) $config['noreply_email'],
            (string) $config['noreply_password'],
        );

        $clientBody = implode("\n", [
            'Beste ' . $name . ',',
            '',
            'Bedankt voor uw aanvraag via zenvijver.nl.',
            'We hebben uw verzoek om advies / offerte ontvangen en nemen spoedig contact met u op.',
            '',
            'Met vriendelijke groet,',
            'Zen vijver',
            'https://zenvijver.nl',
            '',
            'Dit is een automatisch bericht. U kunt hierop antwoorden via info@zenvijver.nl.',
        ]);

        $noreplyMailer->send(
            [$email],
            (string) $config['noreply_email'],
            (string) $config['noreply_name'],
            'We hebben uw aanvraag ontvangen | Zen vijver',
            $clientBody,
            (string) $config['info_email'],
        );
    }

    echo json_encode(['ok' => true]);
} catch (Throwable $exception) {
    error_log('Quote mail error: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Mail send failed']);
}
