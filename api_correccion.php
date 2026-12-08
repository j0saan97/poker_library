<?php
// =============================================================================
// api_correccion.php - Actualiza SOLO la corrección de una mano ya subida
//                      (desde IA-CORRECTOR-MANOS, nota de PT4 con LISH)
//
// POST con cabecera X-Api-Token. Campos: hand_id, correccion.
// Sustituye la corrección que hubiera (manda la nota de PT4) y marca la mano 'revisada'.
// No toca la imagen, la duda ni las categorías.
//
// Respuestas JSON:
//   200 {status: success, id, hand_id, cambiada}   cambiada = false si ya tenía ese texto
//   404 {status: not_found, hand_id}               la mano no está en la biblioteca
//   401 / 400 / 405 / 500 {status: error, message}
//
// Necesita en la misma carpeta: db_connect.php (getDB) y config_api.php (API_TOKEN).
// =============================================================================
header('Content-Type: application/json; charset=utf-8');

function responder(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, ['status' => 'error', 'message' => 'Método no permitido']);
}

if (!is_file(__DIR__ . '/config_api.php')) {
    responder(500, ['status' => 'error', 'message' => 'Falta config_api.php en el servidor']);
}
require_once __DIR__ . '/config_api.php';
require_once __DIR__ . '/db_connect.php';

$token = $_SERVER['HTTP_X_API_TOKEN'] ?? '';
if (!defined('API_TOKEN') || API_TOKEN === '' || !hash_equals(API_TOKEN, $token)) {
    responder(401, ['status' => 'error', 'message' => 'Token no válido']);
}

$hand_id    = trim($_POST['hand_id'] ?? '');
$correccion = trim($_POST['correccion'] ?? '');

if (!preg_match('/^\d{6,32}$/', $hand_id)) {
    responder(400, ['status' => 'error', 'message' => 'hand_id no válido']);
}
if ($correccion === '') {
    responder(400, ['status' => 'error', 'message' => 'Falta la corrección']);
}

try {
    $conn = getDB();

    $stmt = $conn->prepare('SELECT id, correccion FROM manos_review WHERE hand_id = ?');
    $stmt->bind_param('s', $hand_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        responder(404, ['status' => 'not_found', 'hand_id' => $hand_id]);
    }

    $id = (int) $row['id'];
    $cambiada = trim((string) $row['correccion']) !== $correccion;

    $stmt = $conn->prepare(
        "UPDATE manos_review SET correccion = ?, estado_revision = 'revisada' WHERE id = ?"
    );
    $stmt->bind_param('si', $correccion, $id);
    $stmt->execute();
    $stmt->close();

    responder(200, ['status' => 'success', 'id' => $id, 'hand_id' => $hand_id, 'cambiada' => $cambiada]);
} catch (Throwable $e) {
    responder(500, ['status' => 'error', 'message' => 'Error del servidor']);
}
