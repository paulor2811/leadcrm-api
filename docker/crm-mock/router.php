<?php

// CRM central simulado, seguindo o contrato descrito no README. Só para desenvolvimento.

const SOURCES = [
    'WEBSITE' => 'Site',
    'INSTAGRAM' => 'Instagram',
    'FACEBOOK' => 'Facebook',
    'WHATSAPP' => 'WhatsApp',
    'REFERRAL' => 'Indicação',
    'OTHER' => 'Outros',
];

const STATUSES = [
    'NEW' => 'Novo',
    'CONTACTED' => 'Contatado',
    'QUALIFIED' => 'Qualificado',
    'PROPOSAL' => 'Proposta',
    'WON' => 'Ganho',
    'LOST' => 'Perdido',
];

// Mais de 200 leads para obrigar o cliente a percorrer várias páginas
const TOTAL_LEADS = 230;

function respond(array $body, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
}

function fail(int $status, string $error, string $message): void
{
    respond(['error' => $error, 'message' => $message], $status);
}

function options(array $items): array
{
    return array_map(
        fn ($code, $label) => ['code' => $code, 'label' => $label],
        array_keys($items),
        array_values($items)
    );
}

// Os dados são calculados a partir do id, então são os mesmos a cada execução
function lead(int $id): array
{
    $firstNames = ['Ana', 'Bruno', 'Carla', 'Diego', 'Elaine', 'Fábio', 'Gabriela', 'Hugo', 'Isabela', 'João'];
    $lastNames = ['Silva', 'Souza', 'Oliveira', 'Pereira', 'Costa', 'Almeida', 'Gomes'];

    $name = $firstNames[$id % count($firstNames)].' '.$lastNames[$id % count($lastNames)];

    return [
        'id' => $id,
        'name' => $name,
        'email' => "lead{$id}@example.com",
        'phone' => $id % 11 === 0 ? null : sprintf('(43) 9%04d-%04d', 1000 + $id, 2000 + $id),
        'company' => $id % 5 === 0 ? null : 'Empresa '.$lastNames[($id + 3) % count($lastNames)],
        'source' => array_keys(SOURCES)[$id % count(SOURCES)],
        'status' => array_keys(STATUSES)[$id % count(STATUSES)],
        'notes' => $id % 4 === 0 ? 'Pediu retorno por telefone' : null,
        'created_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime('2025-10-01 10:00:00 UTC') + $id * 3600),
    ];
}

$token = (string) getenv('CRM_API_TOKEN');
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

if ($token === '' || ! hash_equals("Bearer {$token}", $authorization)) {
    fail(401, 'unauthorized', 'Token ausente ou inválido');

    return;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    fail(405, 'method_not_allowed', 'A API é somente leitura');

    return;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = preg_replace('#^/api/challenge/v1#', '', $path);

if ($path === '/leads') {
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 50)));
    $ids = array_slice(range(1, TOTAL_LEADS), ($page - 1) * $perPage, $perPage);

    respond([
        'data' => array_map('lead', $ids),
        'meta' => [
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => TOTAL_LEADS,
            'last_page' => (int) ceil(TOTAL_LEADS / $perPage),
        ],
    ]);
} elseif (preg_match('#^/leads/(\d+)$#', $path, $matches) && $matches[1] >= 1 && $matches[1] <= TOTAL_LEADS) {
    respond(['data' => lead((int) $matches[1])]);
} elseif ($path === '/sources') {
    respond(['data' => options(SOURCES)]);
} elseif ($path === '/statuses') {
    respond(['data' => options(STATUSES)]);
} elseif ($path === '/version') {
    respond(['version' => '1.0.0-mock']);
} else {
    fail(404, 'not_found', 'Recurso não encontrado');
}
