<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once ROOT_PATH . '/database/config.php';

const EV_CATEGORIAS = [
    '1' => 'Tecnologia',
    '2' => 'Negócios',
    '3' => 'Marketing',
    '4' => 'Liderança',
];

const EV_TIPOS = [
    '1' => 'Evento Público',
    '2' => 'Evento Corporativo',
];

const EV_FORMATOS = [
    'presencial' => 'Presencial',
    'online'     => 'Online',
    'hibrido'    => 'Híbrido',
];

$eventoId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$evento   = null;

if ($eventoId) {
    try {
        $stmt = $pdo->prepare(
            'SELECT e.id_event, e.nome_event, e.descricao, e.cidade, e.estado,
                    e.tipo, e.categoria, e.formato, e.id_orga, e.data_event, e.hora_event, e.imagem,
                    o.nome_orga, o.email_orga
             FROM eventos e
             INNER JOIN organizadores o ON o.id_orga = e.id_orga
             WHERE e.id_event = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $eventoId]);
        $evento = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Erro ao carregar evento #' . $eventoId . ': ' . $e->getMessage());
    }
}

if (!$evento) {
    http_response_code(404);
    $pageTitle = 'Evento não encontrado | EventCop';
    $pageCss   = ['pages/evento.css'];
    $menuAtivo = 'galeria';
    require ROOT_PATH . '/includes/layout/head.php';
    require ROOT_PATH . '/includes/layout/header.php';
    ?>
    <main class="evd-page">
        <div class="evd-container">
            <section class="evd-not-found card">
                <h1>Evento não encontrado</h1>
                <p>O evento solicitado não existe, foi removido ou o endereço informado é inválido.</p>
                <a href="<?= route('galeria') ?>" class="btn btn-solid">Voltar para a galeria</a>
            </section>
        </div>
    </main>
    <?php
    require ROOT_PATH . '/includes/layout/footer.php';
    exit;
}

if (empty($_SESSION['csrf_inscricao'])) {
    $_SESSION['csrf_inscricao'] = bin2hex(random_bytes(32));
}

$usuario        = usuario_logado();
$ehParticipante = $usuario && (($usuario['tipo'] ?? '') === 'participante');
$ehOrganizador  = $usuario && (($usuario['tipo'] ?? '') === 'organizador');
$userId         = $ehParticipante ? (int) ($usuario['id'] ?? 0) : 0;

// Verifica status e data da inscrição do participante logado
$inscricaoAtual = null;
if ($ehParticipante && $userId > 0) {
    try {
        $stmtIns = $pdo->prepare(
            'SELECT id_cliente_evento, status_inscricao, data_inscricao
             FROM clientes_eventos
             WHERE id_user = :user AND id_event = :event
             LIMIT 1'
        );
        $stmtIns->execute([':user' => $userId, ':event' => $eventoId]);
        $inscricaoAtual = $stmtIns->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Erro ao consultar inscrição: ' . $e->getMessage());
    }
}

// Processamento do POST (Inscrever-se ou Cancelar inscrição)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $acao   = (string) ($_POST['acao'] ?? 'inscrever');
    $csrfOk = hash_equals((string) $_SESSION['csrf_inscricao'], (string) ($_POST['csrf'] ?? ''));

    if (!$csrfOk) {
        flash('erro', 'Não foi possível validar sua solicitação. Tente novamente.');
        redirect_to('evento', ['id' => $eventoId]);
    }

    // Não está logado -> guarda destino e envia para login de participante
    if (!$usuario) {
        $_SESSION['redirect_after_login'] = route('evento', ['id' => $eventoId]);
        flash('erro', 'Faça login ou crie sua conta de participante para concluir sua inscrição.');
        redirect_to('login', ['redirect' => 'evento', 'id' => $eventoId]);
    }

    // Organizador não pode se inscrever como participante
    if (!$ehParticipante || $userId <= 0) {
        flash('erro', 'Contas de organizador não podem realizar inscrições de participante.');
        redirect_to('evento', ['id' => $eventoId]);
    }

    try {
        if ($acao === 'cancelar') {
            if ($inscricaoAtual && $inscricaoAtual['status_inscricao'] === 'confirmada') {
                $stmtUpd = $pdo->prepare(
                    "UPDATE clientes_eventos
                     SET status_inscricao = 'cancelada'
                     WHERE id_cliente_evento = :id AND id_user = :user"
                );
                $stmtUpd->execute([
                    ':id'   => (int) $inscricaoAtual['id_cliente_evento'],
                    ':user' => $userId,
                ]);
                flash('ok', 'Sua inscrição neste evento foi cancelada.');
            }
        } else {
            if ($inscricaoAtual) {
                if ($inscricaoAtual['status_inscricao'] === 'confirmada') {
                    flash('ok', 'Você já está inscrito neste evento.');
                } else {
                    $stmtReativar = $pdo->prepare(
                        "UPDATE clientes_eventos
                         SET status_inscricao = 'confirmada', data_inscricao = NOW()
                         WHERE id_cliente_evento = :id AND id_user = :user"
                    );
                    $stmtReativar->execute([
                        ':id'   => (int) $inscricaoAtual['id_cliente_evento'],
                        ':user' => $userId,
                    ]);
                    flash('ok', 'Inscrição reativada e confirmada com sucesso!');
                }
            } else {
                $stmtInsert = $pdo->prepare(
                    "INSERT INTO clientes_eventos (id_user, id_event, status_inscricao)
                     VALUES (:user, :event, 'confirmada')"
                );
                $stmtInsert->execute([
                    ':user'  => $userId,
                    ':event' => $eventoId,
                ]);
                flash('ok', 'Inscrição confirmada! Sua vaga está garantida.');
            }
        }
        $_SESSION['csrf_inscricao'] = bin2hex(random_bytes(32));
    } catch (PDOException $e) {
        error_log('Erro ao processar inscrição EventCop: ' . $e->getMessage());
        flash('erro', 'Não foi possível processar sua inscrição no momento. Tente novamente.');
    }

    redirect_to('evento', ['id' => $eventoId]);
}

// Total de inscritos confirmados neste evento
$totalConfirmados = 0;
try {
    $stmtTotal = $pdo->prepare(
        "SELECT COUNT(*) FROM clientes_eventos WHERE id_event = :event AND status_inscricao = 'confirmada'"
    );
    $stmtTotal->execute([':event' => $eventoId]);
    $totalConfirmados = (int) $stmtTotal->fetchColumn();
} catch (PDOException $e) {
    error_log('Erro ao contar inscritos: ' . $e->getMessage());
}

$catNome    = EV_CATEGORIAS[(string) ($evento['categoria'] ?? '')] ?? 'Evento';
$tipoNome   = EV_TIPOS[(string) ($evento['tipo'] ?? '')] ?? 'Evento';
$fmtCod     = (string) ($evento['formato'] ?? 'presencial');
$fmtNome    = EV_FORMATOS[$fmtCod] ?? ucfirst($fmtCod);
$horaF      = substr((string) $evento['hora_event'], 0, 5);
$dataF      = data_extenso((string) $evento['data_event']);
$localTxt   = $fmtCod === 'online'
    ? 'Transmissão Online'
    : trim(($evento['cidade'] ?? '') . (!empty($evento['estado']) ? ' - ' . $evento['estado'] : ''));
$localTxt   = $localTxt !== '' ? $localTxt : 'Local a definir';
$capaUrl    = !empty($evento['imagem']) ? asset($evento['imagem']) : '';
$jaInscrito = $inscricaoAtual && $inscricaoAtual['status_inscricao'] === 'confirmada';

$pageTitle = e($evento['nome_event']) . ' | EventCop';
$pageCss   = ['pages/evento.css'];
$menuAtivo = 'galeria';

require ROOT_PATH . '/includes/layout/head.php';
require ROOT_PATH . '/includes/layout/header.php';
?>

<main class="evd-page">
    <div class="evd-container">

        <nav class="evd-breadcrumb" aria-label="Navegação">
            <a href="<?= route('galeria') ?>">&larr; Voltar para a galeria de eventos</a>
        </nav>

        <?php foreach (flash_consumir() as $msg): ?>
            <div class="alert <?= $msg['tipo'] === 'ok' ? 'alert-ok' : 'alert-erro' ?> evd-alert" role="alert">
                <?= e($msg['msg']) ?>
            </div>
        <?php endforeach; ?>

        <!-- Capa e Cabeçalho Principal -->
        <section class="evd-hero card">
            <div class="evd-cover">
                <?php if ($capaUrl !== ''): ?>
                    <img src="<?= e($capaUrl) ?>" alt="Capa de <?= e($evento['nome_event']) ?>">
                <?php else: ?>
                    <div class="evd-cover-fallback" aria-hidden="true">
                        <span><?= e(mb_strtoupper(mb_substr($evento['nome_event'], 0, 2, 'UTF-8'), 'UTF-8')) ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <div class="evd-hero-body">
                <div class="evd-badges">
                    <span class="evd-badge evd-badge-cat"><?= e($catNome) ?></span>
                    <span class="evd-badge evd-badge-fmt"><?= e($fmtNome) ?></span>
                    <span class="evd-badge evd-badge-tipo"><?= e($tipoNome) ?></span>
                </div>

                <h1 class="evd-title"><?= e($evento['nome_event']) ?></h1>

                <p class="evd-organizer">
                    Organizado por <strong><?= e($evento['nome_orga']) ?></strong>
                </p>
            </div>
        </section>

        <!-- Grade de Conteúdo -->
        <div class="evd-layout">

            <div class="evd-main-col">
                <section class="card evd-section">
                    <h2>Sobre o evento</h2>
                    <?php if (!empty(trim((string) $evento['descricao']))): ?>
                        <div class="evd-description">
                            <?= nl2br(e((string) $evento['descricao'])) ?>
                        </div>
                    <?php else: ?>
                        <p class="evd-muted">O organizador ainda não adicionou uma descrição detalhada para este evento.</p>
                    <?php endif; ?>
                </section>

                <section class="card evd-section">
                    <h2>Organização</h2>
                    <div class="evd-org-box">
                        <div class="evd-org-avatar" aria-hidden="true">
                            <?= e(mb_strtoupper(mb_substr($evento['nome_orga'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
                        </div>
                        <div>
                            <strong><?= e($evento['nome_orga']) ?></strong>
                            <?php if (!empty($evento['email_orga'])): ?>
                                <p class="evd-muted"><?= e($evento['email_orga']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            </div>

            <aside class="evd-side-col">
                <div class="card evd-cta-card">
                    <h2>Informações e Inscrição</h2>

                    <ul class="evd-info-list">
                        <li>
                            <span class="evd-info-label">Data</span>
                            <strong><?= e($dataF) ?></strong>
                        </li>
                        <li>
                            <span class="evd-info-label">Horário</span>
                            <strong><?= e($horaF) ?></strong>
                        </li>
                        <li>
                            <span class="evd-info-label">Local / Modalidade</span>
                            <strong><?= e($localTxt) ?> (<?= e($fmtNome) ?>)</strong>
                        </li>
                        <li>
                            <span class="evd-info-label">Participantes confirmados</span>
                            <strong><?= $totalConfirmados ?> <?= $totalConfirmados === 1 ? 'inscrito' : 'inscritos' ?></strong>
                        </li>
                    </ul>

                    <div class="evd-cta-box">
                        <?php if ($ehOrganizador): ?>
                            <div class="evd-notice">
                                Você está conectado como <strong>organizador</strong>. Para se inscrever em eventos, entre com uma conta de participante.
                            </div>

                        <?php elseif ($jaInscrito): ?>
                            <?php
                            $dataInsFormatada = !empty($inscricaoAtual['data_inscricao'])
                                ? date('d/m/Y \à\s H:i', strtotime((string) $inscricaoAtual['data_inscricao']))
                                : date('d/m/Y \à\s H:i');
                            ?>
                            <div class="evd-confirmed-box">
                                <strong>Inscrição confirmada!</strong>
                                <p>Sua participação no evento foi registrada com sucesso. Confira os detalhes abaixo:</p>

                                <dl class="evd-receipt">
                                    <div>
                                        <dt>Participante</dt>
                                        <dd><?= e((string) ($usuario['nome'] ?? '')) ?></dd>
                                    </div>
                                    <div>
                                        <dt>Evento</dt>
                                        <dd><?= e($evento['nome_event']) ?></dd>
                                    </div>
                                    <div>
                                        <dt>Data e horário</dt>
                                        <dd><?= e($dataF) ?> às <?= e($horaF) ?></dd>
                                    </div>
                                    <div>
                                        <dt>Local / Formato</dt>
                                        <dd><?= e($localTxt) ?> (<?= e($fmtNome) ?>)</dd>
                                    </div>
                                    <div>
                                        <dt>Inscrito em</dt>
                                        <dd><?= e($dataInsFormatada) ?></dd>
                                    </div>
                                    <div>
                                        <dt>Status</dt>
                                        <dd>Confirmada</dd>
                                    </div>
                                </dl>
                            </div>

                            <a href="<?= route('perfil', [], 'minhas-inscricoes') ?>" class="btn btn-solid evd-btn-full evd-btn-primary">
                                Ver em Minhas inscrições
                            </a>

                            <form method="POST" action="<?= route('evento', ['id' => $eventoId]) ?>" class="evd-cancel-form" style="margin-top: 10px;">
                                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_inscricao']) ?>">
                                <input type="hidden" name="acao" value="cancelar">
                                <button type="submit" class="btn btn-outline evd-btn-full">Cancelar inscrição</button>
                            </form>

                        <?php else: ?>
                            <?php if ($ehParticipante): ?>
                                <div class="evd-welcome-user">
                                    <strong>Olá, <?= e(explode(' ', (string) ($usuario['nome'] ?? 'Participante'))[0]) ?>!</strong>
                                    <p>Você está prestes a confirmar sua participação neste evento.</p>
                                </div>
                            <?php endif; ?>

                            <form method="POST" action="<?= route('evento')>">
                                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_inscricao']) ?>">
                                <input type="hidden" name="acao" value="inscrever">
                                <button type="submit" class="btn btn-solid evd-btn-full evd-btn-primary">
                                    Inscrever-se
                                </button>
                            </form>

                            <?php if (!$usuario): ?>
                                <p class="evd-login-hint">
                                    Você será direcionado para entrar ou criar sua conta de participante antes de confirmar.
                                </p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>

        </div>
    </div>
</main>

<?php require ROOT_PATH . '/includes/layout/footer.php'; ?>