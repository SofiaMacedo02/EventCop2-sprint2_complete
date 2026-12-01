<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once ROOT_PATH . '/database/config.php';

const GAL_CATEGORIAS = [
    '1' => 'Tecnologia',
    '2' => 'Negócios',
    '3' => 'Marketing',
    '4' => 'Liderança',
];

const GAL_TIPOS = [
    '1' => 'Evento Público',
    '2' => 'Evento Corporativo',
];

const GAL_FORMATOS = [
    'presencial' => 'Presencial',
    'online'     => 'Online',
    'hibrido'    => 'Híbrido',
];

$eventos = [];
$erroCarregamento = false;

try {
    $sql = 'SELECT e.id_event, e.nome_event, e.descricao, e.cidade, e.estado,
                   e.tipo, e.categoria, e.formato, e.data_event, e.hora_event, e.imagem,
                   o.nome_orga
            FROM eventos e
            INNER JOIN organizadores o ON o.id_orga = e.id_orga
            ORDER BY e.data_event DESC, e.hora_event ASC, e.id_event DESC';
    $stmt = $pdo->query($sql);
    $eventos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Erro ao carregar eventos da galeria: ' . $e->getMessage());
    $erroCarregamento = true;
}

// Evento em destaque no topo (prioriza evento com imagem de capa; senão pega o mais recente)
$destaque = null;
if ($eventos) {
    foreach ($eventos as $ev) {
        if (!empty($ev['imagem'])) {
            $destaque = $ev;
            break;
        }
    }
    $destaque ??= $eventos[0];
}

// Coleta cidades distintas reais para o select de localização
$cidadesDisponiveis = [];
foreach ($eventos as $ev) {
    $cid = trim((string) ($ev['cidade'] ?? ''));
    if ($cid !== '' && !in_array($cid, $cidadesDisponiveis, true)) {
        $cidadesDisponiveis[] = $cid;
    }
}
sort($cidadesDisponiveis, SORT_LOCALE_STRING);

// Agrupa eventos por categoria real para as trilhas de descoberta
$eventosPorCategoria = [];
foreach (GAL_CATEGORIAS as $cod => $rotulo) {
    $lista = array_values(array_filter(
        $eventos,
        static fn(array $ev): bool => (string) ($ev['categoria'] ?? '') === (string) $cod
    ));
    if ($lista) {
        $eventosPorCategoria[$cod] = [
            'rotulo'  => $rotulo,
            'eventos' => $lista,
        ];
    }
}

$renderCard = static function (array $ev): void {
    $id        = (int) $ev['id_event'];
    $catCod    = (string) ($ev['categoria'] ?? '');
    $catNome   = GAL_CATEGORIAS[$catCod] ?? 'Evento';
    $fmtCod    = (string) ($ev['formato'] ?? 'presencial');
    $fmtNome   = GAL_FORMATOS[$fmtCod] ?? ucfirst($fmtCod);
    $tipoCod   = (string) ($ev['tipo'] ?? '');
    $tipoNome  = GAL_TIPOS[$tipoCod] ?? '';
    $horaF     = substr((string) $ev['hora_event'], 0, 5);
    $dataTxt   = data_extenso((string) $ev['data_event']) . ' às ' . $horaF;
    $localTxt  = $fmtCod === 'online'
        ? 'Transmissão Online'
        : trim(($ev['cidade'] ?? '') . (!empty($ev['estado']) ? ' - ' . $ev['estado'] : ''));
    $localTxt  = $localTxt !== '' ? $localTxt : 'Local a definir';
    $imgUrl    = !empty($ev['imagem']) ? asset($ev['imagem']) : '';
    $detalhes  = route('evento', ['id' => $id]);
    $buscaAttr = mb_strtolower(
        $ev['nome_event'] . ' ' . ($ev['descricao'] ?? '') . ' ' . $localTxt . ' ' . ($ev['nome_orga'] ?? ''),
        'UTF-8'
    );
    ?>
    <article class="stream-card"
             data-ev-card
             data-ev-id="<?= $id ?>"
             data-ev-search="<?= e($buscaAttr) ?>"
             data-ev-categoria="<?= e($catCod) ?>"
             data-ev-formato="<?= e($fmtCod) ?>"
             data-ev-tipo="<?= e($tipoCod) ?>"
             data-ev-cidade="<?= e((string) ($ev['cidade'] ?? '')) ?>">

        <div class="stream-card-media">
            <a href="<?= e($detalhes) ?>" class="stream-card-cover-link" tabindex="-1" aria-hidden="true">
                <?php if ($imgUrl !== ''): ?>
                    <img src="<?= e($imgUrl) ?>" alt="Capa do evento <?= e($ev['nome_event']) ?>" loading="lazy">
                <?php else: ?>
                    <div class="stream-card-fallback">
                        <span class="stream-card-monogram">
                            <?= e(mb_strtoupper(mb_substr($ev['nome_event'], 0, 2, 'UTF-8'), 'UTF-8')) ?>
                        </span>
                        <span class="stream-card-fallback-tag"><?= e($catNome) ?></span>
                    </div>
                <?php endif; ?>
                <div class="stream-card-scrim"></div>
            </a>

            <span class="stream-pill-cat">
                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 2 2 7l10 5 10-5-10-5Z"/><path d="m2 17 10 5 10-5"/><path d="m2 12 10 5 10-5"/>
                </svg>
                <?= e($catNome) ?>
            </span>

            <button type="button"
                    class="stream-fav-btn"
                    data-fav-toggle="<?= $id ?>"
                    aria-pressed="false"
                    aria-label="Salvar <?= e($ev['nome_event']) ?> nos favoritos"
                    title="Salvar nos favoritos">
                <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78Z"/>
                </svg>
            </button>

            <span class="stream-pill-fmt fmt-<?= e($fmtCod) ?>"><?= e($fmtNome) ?></span>
        </div>

        <div class="stream-card-body">
            <h3 class="stream-card-title">
                <a href="<?= e($detalhes) ?>"><?= e($ev['nome_event']) ?></a>
            </h3>

            <?php if (!empty($ev['descricao'])): ?>
                <p class="stream-card-desc">
                    <?= e(mb_strimwidth((string) $ev['descricao'], 0, 96, '...', 'UTF-8')) ?>
                </p>
            <?php endif; ?>

            <ul class="stream-card-meta">
                <li>
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>
                    </svg>
                    <span><?= e($dataTxt) ?></span>
                </li>
                <li>
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>
                    </svg>
                    <span><?= e($localTxt) ?></span>
                </li>
            </ul>

            <div class="stream-card-footer">
                <span class="stream-card-orga" title="Organizador"><?= e($ev['nome_orga']) ?></span>
                <a href="<?= e($detalhes) ?>" class="stream-card-link">
                    Explorar
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
                    </svg>
                </a>
            </div>
        </div>
    </article>
    <?php
};

$pageTitle = 'Explorar Eventos | EventCop';
$pageCss = ['pages/galeria.css'];
$pageJs    = ['pages/galeria.js'];
$menuAtivo = 'galeria';

require ROOT_PATH . '/includes/layout/head.php';
require ROOT_PATH . '/includes/layout/header.php';
?>

<main class="galeria-main">

    <!-- Hero Imersivo de Destaque -->
    <section class="stream-hero" aria-label="Evento em destaque">
        <?php if ($destaque && !empty($destaque['imagem'])): ?>
            <div class="stream-hero-bg" style="background-image: url('<?= e(asset($destaque['imagem'])) ?>');" aria-hidden="true"></div>
        <?php endif; ?>
        <div class="stream-hero-overlay" aria-hidden="true"></div>

        <div class="stream-hero-inner">
            <?php if ($destaque): ?>
                <?php
                $destCat  = GAL_CATEGORIAS[(string) ($destaque['categoria'] ?? '')] ?? 'Destaque';
                $destFmt  = GAL_FORMATOS[(string) ($destaque['formato'] ?? '')] ?? '';
                $destHora = substr((string) $destaque['hora_event'], 0, 5);
                $destLoc  = $destaque['formato'] === 'online'
                    ? 'Online'
                    : trim(($destaque['cidade'] ?? '') . (!empty($destaque['estado']) ? ' - ' . $destaque['estado'] : ''));
                ?>
                <div class="stream-hero-content">
                    <div class="stream-hero-tags">
                        <span class="stream-hero-kicker">Em destaque na EventCop</span>
                        <span class="stream-hero-tag"><?= e($destCat) ?></span>
                        <?php if ($destFmt !== ''): ?>
                            <span class="stream-hero-tag"><?= e($destFmt) ?></span>
                        <?php endif; ?>
                    </div>

                    <h1 class="stream-hero-title"><?= e($destaque['nome_event']) ?></h1>

                    <div class="stream-hero-info">
                        <span>
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>
                            </svg>
                            <?= e(data_extenso((string) $destaque['data_event'])) ?> às <?= e($destHora) ?>
                        </span>
                        <?php if ($destLoc !== ''): ?>
                            <span>
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>
                                </svg>
                                <?= e($destLoc) ?>
                            </span>
                        <?php endif; ?>
                        <span>Organizado por <strong><?= e($destaque['nome_orga']) ?></strong></span>
                    </div>

                    <?php if (!empty($destaque['descricao'])): ?>
                        <p class="stream-hero-desc">
                            <?= e(mb_strimwidth((string) $destaque['descricao'], 0, 190, '...', 'UTF-8')) ?>
                        </p>
                    <?php endif; ?>

                    <div class="stream-hero-actions">
                        <a href="<?= route('evento', ['id' => (int) $destaque['id_event']]) ?>" class="stream-btn-primary">
                            Ver detalhes do evento
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
                            </svg>
                        </a>
                        <button type="button"
                                class="stream-btn-secondary"
                                data-fav-toggle="<?= (int) $destaque['id_event'] ?>"
                                aria-pressed="false">
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78Z"/>
                            </svg>
                            <span data-fav-label>Salvar nos favoritos</span>
                        </button>
                    </div>
                </div>
            <?php else: ?>
                <div class="stream-hero-content">
                    <span class="stream-hero-kicker">Agenda EventCop</span>
                    <h1 class="stream-hero-title">Descubra experiências e eventos corporativos</h1>
                    <p class="stream-hero-desc">
                        Explore workshops, congressos e encontros conectados às principais áreas do mercado.
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </section>

<!-- Barra de Pesquisa e Filtros -->
    <section class="stream-toolbar-wrap" aria-label="Pesquisa e filtros">
        <div class="stream-container">
            <div class="stream-filter-panel">

                <!-- Linha 1: Busca principal + Atalho de Favoritos -->
                <div class="stream-filter-top">
                    <div class="stream-search">
                        <svg class="stream-search-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                        </svg>
                        <input type="search"
                               id="galSearchInput"
                               class="stream-search-input"
                               placeholder="Buscar por nome do evento, tema, cidade ou organizador..."
                               autocomplete="off">
                        <button type="button" id="galSearchClear" class="stream-search-clear" hidden aria-label="Limpar termo de busca">
                            Limpar
                        </button>
                    </div>

                    <button type="button" id="galFilterFavBtn" class="stream-fav-filter" aria-pressed="false">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78Z"/>
                        </svg>
                        <span>Meus favoritos</span>
                        <span id="galFavCount" class="stream-fav-badge">0</span>
                    </button>
                </div>

                <!-- Linha 2: Abas de Categoria + Selects de Refinamento -->
                <div class="stream-filter-bottom">
                    <nav class="stream-tabs" role="tablist" aria-label="Categorias">
                        <button type="button" class="stream-tab is-active" data-cat-chip="">Todas</button>
                        <?php foreach (GAL_CATEGORIAS as $cod => $rotulo): ?>
                            <button type="button" class="stream-tab" data-cat-chip="<?= e($cod) ?>"><?= e($rotulo) ?></button>
                        <?php endforeach; ?>
                    </nav>
                    <div class="stream-selects">
                        <label class="stream-field">
                            <span class="stream-field-label">Modalidade</span>
                            <select id="galFilterFormato" class="stream-select" aria-label="Filtrar por modalidade">
                                <option value="">Todas</option>
                                <?php foreach (GAL_FORMATOS as $cod => $rotulo): ?>
                                    <option value="<?= e($cod) ?>"><?= e($rotulo) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="stream-field">
                            <span class="stream-field-label">Tipo</span>
                            <select id="galFilterTipo" class="stream-select" aria-label="Filtrar por tipo">
                                <option value="">Todos</option>
                                <?php foreach (GAL_TIPOS as $cod => $rotulo): ?>
                                    <option value="<?= e($cod) ?>"><?= e($rotulo) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?php if ($cidadesDisponiveis): ?>
                            <label class="stream-field">
                                <span class="stream-field-label">Cidade</span>
                                <select id="galFilterCidade" class="stream-select" aria-label="Filtrar por cidade">
                                    <option value="">Todas</option>
                                    <?php foreach ($cidadesDisponiveis as $cid): ?>
                                        <option value="<?= e($cid) ?>"><?= e($cid) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- Linha 3: Resumo de Resultados + Filtros Ativos + Limpar -->
                <div class="stream-filter-footer">
                    <div class="stream-status-left">
                        <span id="galResultSummary" class="stream-result-count">
                            <?= count($eventos) ?> <?= count($eventos) === 1 ? 'evento disponível' : 'eventos disponíveis' ?>
                        </span>
                        <div id="galActiveTags" class="stream-active-tags" hidden></div>
                    </div>
                    <button type="button" id="galResetAll" class="stream-reset-btn" hidden>Limpar todos os filtros</button>
                </div>

            </div>
        </div>
    </section>
    <!-- Conteúdo Principal -->
    <div class="stream-container stream-content">

        <?php if ($erroCarregamento): ?>
            <div class="stream-empty-state">
                <h2>Não foi possível carregar os eventos</h2>
                <p>Verifique a conexão com o banco de dados e recarregue a página.</p>
            </div>
        <?php elseif (!$eventos): ?>
            <div class="stream-empty-state">
                <h2>Nenhum evento publicado ainda</h2>
                <p>Assim que novos eventos forem cadastrados pelos organizadores, eles aparecerão aqui.</p>
            </div>
        <?php else: ?>

            <!-- Seção: Meus Favoritos (visível quando houver favoritos salvos) -->
            <section class="stream-section" id="secFavoritos" hidden aria-label="Seus eventos favoritos">
                <div class="stream-section-head">
                    <div>
                        <h2 class="stream-section-title">Seus favoritos</h2>
                        <p class="stream-section-sub">Eventos que você salvou para acompanhar de perto</p>
                    </div>
                </div>
                <div class="stream-grid" id="gridFavoritos"></div>
            </section>

            <!-- Seção: Catálogo Completo / Resultados Filtrados -->
            <section class="stream-section" id="secTodos" aria-label="Catálogo de eventos">
                <div class="stream-section-head">
                    <div>
                        <h2 class="stream-section-title" id="secTodosTitulo">Todos os eventos</h2>
                        <p class="stream-section-sub" id="secTodosSub">Explore toda a programação publicada na plataforma</p>
                    </div>
                </div>

                <div class="stream-grid" id="gridTodos">
                    <?php foreach ($eventos as $ev): ?>
                        <?php $renderCard($ev); ?>
                    <?php endforeach; ?>
                </div>

                <div class="stream-empty-state" id="galEmptyFiltered" hidden>
                    <h2>Nenhum evento encontrado para essa busca</h2>
                    <p>Tente remover alguns filtros ou pesquisar por outro termo.</p>
                    <button type="button" id="galEmptyReset" class="stream-btn-primary">Limpar filtros</button>
                </div>
            </section>

            <!-- Trilhas por Categoria (modo descoberta padrão) -->
            <div id="secTrilhasCategoria">
                <?php foreach ($eventosPorCategoria as $cod => $grupo): ?>
                    <section class="stream-section stream-rail" aria-label="Categoria <?= e($grupo['rotulo']) ?>">
                        <div class="stream-section-head">
                            <div>
                                <h2 class="stream-section-title"><?= e($grupo['rotulo']) ?></h2>
                                <p class="stream-section-sub">
                                    <?= count($grupo['eventos']) ?> <?= count($grupo['eventos']) === 1 ? 'evento nesta categoria' : 'eventos nesta categoria' ?>
                                </p>
                            </div>
                            <button type="button" class="stream-rail-more" data-select-cat="<?= e((string) $cod) ?>">
                                Filtrar categoria
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
                                </svg>
                            </button>
                        </div>

                        <div class="stream-rail-track">
                            <?php foreach ($grupo['eventos'] as $ev): ?>
                                <?php $renderCard($ev); ?>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>
    </div>
</main>

<?php require ROOT_PATH . '/includes/layout/footer.php'; ?>
<script src="<?= asset('js/pages/galeria.js') ?>"></script>