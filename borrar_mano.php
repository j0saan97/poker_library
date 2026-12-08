<?php
// Borra una mano de la librería. SOLO el dueño de la web (OWNER_NICK) puede hacerlo.
require_once 'db_connect.php';

const OWNER_NICK = 'y0saan';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Método no permitido']);
    exit();
}

$body     = json_decode(file_get_contents('php://input'), true);
$nick     = $body['nick']     ?? null;
$password = $body['password'] ?? null;
$mano_id  = (int)($body['mano_id'] ?? 0);

if (!$nick || !$password || !$mano_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Faltan campos requeridos']);
    exit();
}

$conn = getDB();

// ── VALIDAR CREDENCIALES Y QUE ES EL DUEÑO ────────────────────────────────
$stmt = $conn->prepare('SELECT nick FROM users_hand_review WHERE nick = ? AND password = ?');
$stmt->bind_param('ss', $nick, $password);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row || strtolower(trim($row['nick'])) !== OWNER_NICK) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Solo el dueño de la web puede borrar manos']);
    $conn->close();
    exit();
}

// ── BUSCAR LA MANO ────────────────────────────────────────────────────────
$stmt = $conn->prepare('SELECT ruta_imagen FROM manos_review WHERE id = ?');
$stmt->bind_param('i', $mano_id);
$stmt->execute();
$mano = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$mano) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'La mano no existe']);
    $conn->close();
    exit();
}

// ── BORRAR (categorías + mano) EN UNA TRANSACCIÓN ─────────────────────────
$conn->begin_transaction();
try {
    $stmt = $conn->prepare('DELETE FROM mano_categorias WHERE mano_id = ?');
    $stmt->bind_param('i', $mano_id);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM manos_review WHERE id = ?');
    $stmt->bind_param('i', $mano_id);
    $stmt->execute();
    $stmt->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'No se pudo borrar la mano']);
    $conn->close();
    exit();
}

// ── BORRAR LA IMAGEN si ninguna otra mano la usa ──────────────────────────
$img = basename((string)$mano['ruta_imagen']);
if ($img !== '') {
    $stmt = $conn->prepare('SELECT COUNT(*) AS n FROM manos_review WHERE ruta_imagen = ?');
    $stmt->bind_param('s', $img);
    $stmt->execute();
    $enUso = (int)$stmt->get_result()->fetch_assoc()['n'];
    $stmt->close();
    if ($enUso === 0) {
        @unlink(__DIR__ . '/uploads/' . $img);
    }
}

$conn->close();
echo json_encode(['status' => 'success', 'message' => 'Mano borrada']);
