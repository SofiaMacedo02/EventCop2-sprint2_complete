<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
exigir_organizador();
require_once ROOT_PATH . '/database/config.php';

const DASH_CATEGORIAS = [
    '1' => 'Tecnologia',
    '2' => 'Negócios',
    '3' => 'Marketing',
    '4' => 'Liderança',
];

const DASH_FORMATOS = [
    'presencial' => 'Presencial',
    'online'     => 'Online',
    'hibrido'    => 'Híbrido',
];

$usuario = usuario_logado();
$orgaId  = (int) ($usuario['id'] ?? 0);

// Valida se o organizador existe no banco
$organizador = null;
try {
    $stmtOrga = $pdo->prepare('SELECT id_orga, nome_orga, email_orga FROM organizadores WHERE id_orga = :id LIMIT 1');
    $stmtOrga->execute([':id' => $orgaId]);
    $organizador = $stmtOrga->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (PDOException $e) {
    error_log('Erro ao validar organizador no dashboard: ' . $e->getMessage());
}

if (!$organizador) {
    unset($_SESSION['usuario']);
    flash('erro', 'Sua sessão de organizador não é válida. Entre novamente.');
    redirect_to('login_admin');
}

// Verifica se a coluna status_inscricao existe em clientes_eventos para compatibilidade
$temStatusInscricao = false;
try {
    $stmtCol = $pdo->query("SHOW COLUMNS FROM clientes_eventos LIKE 'status_inscricao'");
    $temStatusInscricao = $stmtCol && $stmtCol->fetch() !== false;
} catch (PDOException $e) {
    $temStatusInscricao = false;
}

// Busca somente os eventos do organizador logado + contagem real de inscrições
$eventos = [];
$totalInscricoesGeral = 0;
$eventosFuturos       = 0;
$hoje                 = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');

$expressaoContagem = $temStatusInscricao
    ? "COUNT(CASE WHEN ce.status_inscricao = 'confirmada' THEN ce.id_cliente_evento END)"
    : "COUNT(ce.id_cliente_evento)";

try {
    $sql = "SELECT e.id_event, e.nome_event, e.descricao, e.cidade, e.estado,
                   e.tipo, e.categoria, e.formato, e.data_event, e.hora_event, e.imagem,
                   {$expressaoContagem} AS total_inscricoes
            FROM eventos e
            LEFT JOIN clientes_eventos ce ON ce.id_event = e.id_event
            WHERE e.id_orga = :orga
            GROUP BY e.id_event, e.nome_event, e.descricao, e.cidade, e.estado,
                     e.tipo, e.categoria, e.formato, e.data_event, e.hora_event, e.imagem
            ORDER BY e.data_event DESC, e.hora_event ASC, e.id_event DESC";

    $stmtEv = $pdo->prepare($sql);
    $stmtEv->execute([':orga' => $orgaId]);
    $eventos = $stmtEv->fetchAll(PDO::FETCH_ASSOC);

    foreach ($eventos as $ev) {
        $totalInscricoesGeral += (int) $ev['total_inscricoes'];
        if ((string) $ev['data_event'] >= $hoje) {
            $eventosFuturos++;
        }
    }
} catch (PDOException $e) {
    error_log('Erro ao listar eventos no dashboard: ' . $e->getMessage());
}

$pageTitle = 'Painel do Organizador | EventCop';
$pageCss   = ['pages/organizer.css', 'pages/panel.css'];
$menuAtivo = 'admin';

require ROOT_PATH . '/includes/layout/head.php';
require ROOT_PATH . '/includes/layout/header.php';
?>

<main class="org-dash">
    <div class="org-container">

        <!-- Cabeçalho do Painel -->
        <header class="org-head">
            <div>
                <span class="org-kicker">Área do Organizador</span>
                <h1 class="org-title">Olá, <?= e($organizador['nome_orga']) ?></h1>
                <p class="org-subtitle">Gerencie seus eventos publicados, acompanhe as inscrições e atualize informações.</p>
            </div>

            <a href="<?= route('criar-evento') ?>" class="btn btn-solid">
                + Criar novo evento
            </a>
        </header>

        <?php foreach (flash_consumir() as $msg): ?>
            <div class="alert <?= $msg['tipo'] === 'ok' ? 'alert-ok' : 'alert-erro' ?> org-alert" role="alert">
                <?= e($msg['msg']) ?>
            </div>
        <?php endforeach; ?>

        <!-- Resumo de Métricas -->
        <section class="org-kpis" aria-label="Resumo geral">
            <article class="card org-kpi-card">
                <span class="org-kpi-label">Eventos cadastrados</span>
                <strong class="org-kpi-value"><?= count($eventos) ?></strong>
            </article>

            <article class="card org-kpi-card">
                <span class="org-kpi-label">Total de inscrições</span>
                <strong class="org-kpi-value"><?= $totalInscricoesGeral ?></strong>
            </article>

            <article class="card org-kpi-card">
                <span class="org-kpi-label">Próximos eventos</span>
                <strong class="org-kpi-value"><?= $eventosFuturos ?></strong>
            </article>
        </section>

        <!-- Lista de Eventos do Organizador -->
        <section class="org-events-section" aria-labelledby="tituloMeusEventos">
            <div class="org-section-head">
                <h2 id="tituloMeusEventos">Meus eventos</h2>
                <span class="org-count-pill"><?= count($eventos) ?> <?= count($eventos) === 1 ? 'evento' : 'eventos' ?></span>
            </div>

            <?php if (!$eventos): ?>
                <div class="card org-empty">
                    <h3>Você ainda não cadastrou nenhum evento</h3>
                    <p>Publique seu primeiro evento para divulgá-lo na galeria e receber inscrições de participantes.</p>
                    <a href="<?= route('criar-evento') ?>" class="btn btn-solid">Cadastrar novo evento</a>
                </div>
            <?php else: ?>
                <div class="org-events-grid">
                    <?php foreach ($eventos as $ev): ?>
                        <?php
                        $idEv       = (int) $ev['id_event'];
                        $inscritos  = (int) $ev['total_inscricoes'];
                        $catNome    = DASH_CATEGORIAS[(string) ($ev['categoria'] ?? '')] ?? 'Evento';
                        $fmtCod     = (string) ($ev['formato'] ?? 'presencial');
                        $fmtNome    = DASH_FORMATOS[$fmtCod] ?? ucfirst($fmtCod);
                        $horaF      = substr((string) $ev['hora_event'], 0, 5);
                        $localTxt   = $fmtCod === 'online'
                            ? 'Online'
                            : trim(($ev['cidade'] ?? '') . (!empty($ev['estado']) ? ' - ' . $ev['estado'] : ''));
                        $capaUrl    = !empty($ev['imagem']) ? asset($ev['imagem']) : '';
                        ?>
                        <article class="card org-ev-card">
                            <div class="org-ev-media">
                                <?php if ($capaUrl !== ''): ?>
                                    <img src="<?= e($capaUrl) ?>" alt="Capa de <?= e($ev['nome_event']) ?>" loading="lazy">
                                <?php else: ?>
                                    <div class="org-ev-fallback" aria-hidden="true">
                                        <?= e(mb_strtoupper(mb_substr($ev['nome_event'], 0, 2, 'UTF-8'), 'UTF-8')) ?>
                                    </div>
                                <?php endif; ?>

                                <span class="org-ev-badge"><?= e($catNome) ?></span>
                            </div>

                            <div class="org-ev-body">
                                <h3 class="org-ev-title"><?= e($ev['nome_event']) ?></h3>

                                <ul class="org-ev-meta">
                                    <li><strong>Data:</strong> <?= e(data_extenso((string) $ev['data_event'])) ?> às <?= e($horaF) ?></li>
                                    <li><strong>Local:</strong> <?= e($localTxt ?: $fmtNome) ?> (<?= e($fmtNome) ?>)</li>
                                </ul>

                                <div class="org-ev-metric">
                                    <span class="org-ev-metric-num"><?= $inscritos ?></span>
                                    <span class="org-ev-metric-label">
                                        <?= $inscritos === 1 ? 'participante inscrito' : 'participantes inscritos' ?>
                                    </span>
                                </div>

                                <div class="org-ev-actions">
                                    <a href="<?= route('editar-evento', ['id' => $idEv]) ?>" class="btn btn-solid org-btn-sm">
                                        Editar evento
                                    </a>
                                    <a href="<?= route('evento', ['id' => $idEv]) ?>" class="btn btn-outline org-btn-sm">
                                        Ver evento
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    </div>
</main>

<style>
/* Complemento específico dos cards e métricas do dashboard (mantendo tokens do EventCop) */
.org-dash {
    background-color: var(--bg-cream, #fff8f2);
    padding: 32px 0 64px;
    min-height: 75vh;
}
.org-container {
    width: min(1160px, 92%);
    margin-inline: auto;
}
.org-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 24px;
}
.org-kicker {
    display: inline-block;
    font-size: 0.78rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--color-primary, #7d1a1a);
    margin-bottom: 4px;
}
.org-title {
    font-size: clamp(1.7rem, 3vw, 2.25rem);
    font-weight: 800;
    color: var(--color-primary-dark, #5a0505);
    margin: 0 0 4px;
}
.org-subtitle {
    color: #6b4c4c;
    margin: 0;
    font-size: 0.94rem;
}
.org-alert {
    margin-bottom: 20px;
}
.org-kpis {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 34px;
}
.org-kpi-card {
    background-color: #ffffff;
    border: 1px solid rgba(125, 26, 26, 0.14);
    border-radius: 14px;
    padding: 20px 22px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.org-kpi-label {
    font-size: 0.8rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #7a5858;
}
.org-kpi-value {
    font-size: 2rem;
    font-weight: 800;
    color: var(--color-primary-dark, #5a0505);
    line-height: 1.1;
}
.org-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
}
.org-section-head h2 {
    font-size: 1.35rem;
    font-weight: 800;
    color: var(--color-primary-dark, #5a0505);
    margin: 0;
}
.org-count-pill {
    padding: 4px 12px;
    border-radius: 999px;
    background-color: #f4ebe1;
    color: var(--color-primary-dark, #5a0505);
    font-size: 0.82rem;
    font-weight: 800;
}
.org-events-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 22px;
}
.org-ev-card {
    background-color: #ffffff;
    border: 1px solid rgba(125, 26, 26, 0.14);
    border-radius: 16px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}
.org-ev-media {
    position: relative;
    aspect-ratio: 16 / 9;
    background: linear-gradient(135deg, var(--color-primary-dark, #5a0505), var(--color-primary, #7d1a1a));
    overflow: hidden;
}
.org-ev-media img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
.org-ev-fallback {
    width: 100%;
    height: 100%;
    display: grid;
    place-items: center;
    color: rgba(255, 248, 242, 0.42);
    font-size: 2.2rem;
    font-weight: 800;
}
.org-ev-badge {
    position: absolute;
    top: 10px;
    left: 10px;
    padding: 4px 11px;
    border-radius: 999px;
    background-color: #fff8f2;
    color: var(--color-primary-dark, #5a0505);
    font-size: 0.75rem;
    font-weight: 800;
}
.org-ev-body {
    padding: 18px 20px 20px;
    display: flex;
    flex-direction: column;
    flex: 1;
}
.org-ev-title {
    font-size: 1.08rem;
    font-weight: 800;
    color: var(--color-primary-dark, #5a0505);
    margin: 0 0 10px;
    line-height: 1.3;
}
.org-ev-meta {
    list-style: none;
    padding: 0;
    margin: 0 0 14px;
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: 0.85rem;
    color: #5c4545;
}
.org-ev-metric {
    background-color: #faf3ec;
    border: 1px solid rgba(125, 26, 26, 0.1);
    border-radius: 10px;
    padding: 10px 14px;
    display: flex;
    align-items: baseline;
    gap: 8px;
    margin-bottom: 16px;
}
.org-ev-metric-num {
    font-size: 1.35rem;
    font-weight: 800;
    color: var(--color-primary, #7d1a1a);
}
.org-ev-metric-label {
    font-size: 0.84rem;
    font-weight: 700;
    color: #5c4545;
}
.org-ev-actions {
    margin-top: auto;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
}
.org-btn-sm {
    padding: 8px 12px;
    font-size: 0.84rem;
    text-align: center;
    justify-content: center;
}
.org-empty {
    background-color: #ffffff;
    border: 1px dashed rgba(125, 26, 26, 0.25);
    border-radius: 16px;
    padding: 44px 24px;
    text-align: center;
}
.org-empty h3 {
    color: var(--color-primary-dark, #5a0505);
    margin: 0 0 8px;
}
.org-empty p {
    color: #6b4c4c;
    margin: 0 0 18px;
}
@media (max-width: 960px) {
    .org-kpis,
    .org-events-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 680px) {
    .org-kpis,
    .org-events-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<?php require ROOT_PATH . '/includes/layout/footer.php'; ?>