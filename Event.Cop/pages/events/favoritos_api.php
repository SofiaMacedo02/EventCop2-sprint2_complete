<?php
/**
 * Endpoint JSON para sincronizar favoritos do participante logado com o banco de dados.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once ROOT_PATH . '/database/config.php';

header('Content-Type: application/json; charset=utf-8');

$usuario = usuario_logado();
$ehParticipante = $usuario && (($usuario['tipo'] ?? '') === 'participante');
$userId = $ehParticipante ? (int) ($usuario['id'] ?? 0) : 0;

if (!$ehParticipante || $userId <= 0) {
    echo json_encode(['ok' => false, 'autenticado' => false, 'favoritos' => []]);
    exit;
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($metodo === 'POST') {
        $payload = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
        $acao    = (string) ($payload['acao'] ?? '');

        if ($acao === 'toggle') {
            $eventId = (int) ($payload['id_event'] ?? 0);
            if ($eventId > 0) {
                $stmtCheck = $pdo->prepare(
                    'SELECT id_favorito FROM usuarios_favoritos WHERE id_user = :user AND id_event = :event LIMIT 1'
                );
                $stmtCheck->execute([':user' => $userId, ':event' => $eventId]);
                $existe = $stmtCheck->fetchColumn();

                if ($existe) {
                    $stmtDel = $pdo->prepare('DELETE FROM usuarios_favoritos WHERE id_favorito = :id');
                    $stmtDel->execute([':id' => (int) $existe]);
                } else {
                    // Garante que o evento existe antes de inserir
                    $stmtEv = $pdo->prepare('SELECT 1 FROM eventos WHERE id_event = :event LIMIT 1');
                    $stmtEv->execute([':event' => $eventId]);
                    if ($stmtEv->fetchColumn() !== false) {
                        $stmtIns = $pdo->prepare(
                            'INSERT IGNORE INTO usuarios_favoritos (id_user, id_event) VALUES (:user, :event)'
                        );
                        $stmtIns->execute([':user' => $userId, ':event' => $eventId]);
                    }
                }
            }
        } elseif ($acao === 'sync' && isset($payload['ids']) && is_array($payload['ids'])) {
            // Mescla IDs do localStorage para a conta do usuário ao abrir a página
            $stmtIns = $pdo->prepare(
                'INSERT IGNORE INTO usuarios_favoritos (id_user, id_event)
                 SELECT :user, id_event FROM eventos WHERE id_event = :event LIMIT 1'
            );
            foreach ($payload['ids'] as $rawId) {
                $evId = (int) $rawId;
                if ($evId > 0) {
                    $stmtIns->execute([':user' => $userId, ':event' => $evId]);
                }
            }
        }
    }

    // Retorna a lista oficial atualizada do banco
    $stmtLista = $pdo->prepare(
        'SELECT id_event FROM usuarios_favoritos WHERE id_user = :user ORDER BY data_favorito DESC'
    );
    $stmtLista->execute([':user' => $userId]);
    $ids = array_map('intval', $stmtLista->fetchAll(PDO::FETCH_COLUMN));

    echo json_encode([
        'ok'          => true,
        'autenticado' => true,
        'favoritos'   => $ids,
    ]);
} catch (PDOException $e) {
    error_log('Erro na API de favoritos EventCop: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'erro' => 'Erro interno ao sincronizar favoritos.']);
}