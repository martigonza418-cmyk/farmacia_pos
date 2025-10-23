<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__.'/db.php';
require_once __DIR__.'/check_role.php';

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Usuario no autenticado']);
    exit;
}

require_role('cashier');

$raw = file_get_contents('php://input');
if (!$raw) {
    http_response_code(400);
    echo json_encode(['error' => 'Solicitud vacía']);
    exit;
}

$input = json_decode($raw, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['error' => 'JSON malformado']);
    exit;
}

$opening_amount = isset($input['opening_amount']) ? floatval($input['opening_amount']) : 0;
$branch_id = $input['branch_id'] ?? null;
$user_id = $_SESSION['user']['id'] ?? null;

if (!$branch_id) {
    http_response_code(400);
    echo json_encode(['error' => 'Sucursal no enviada']);
    exit;
}
if (!$user_id) {
    http_response_code(401);
    echo json_encode(['error' => 'Usuario sin ID en sesión']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT 1 FROM cash_sessions WHERE user_id = ? AND branch_id = ? AND status = 'open'");
    $stmt->execute([$user_id, $branch_id]);
    if ($stmt->fetch()) {
        http_response_code(400);
        echo json_encode(['error' => 'Ya tienes una sesión abierta en esta sucursal']);
        exit;
    }

    $ins = $pdo->prepare("
        INSERT INTO cash_sessions (branch_id, user_id, opening_amount, status, opened_at)
        VALUES (?, ?, ?, 'open', NOW())
    ");
    $ins->execute([$branch_id, $user_id, $opening_amount]);

    echo json_encode([
        'ok' => true,
        'session_id' => $pdo->lastInsertId()
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error en servidor: ' . $e->getMessage()]);
}
    