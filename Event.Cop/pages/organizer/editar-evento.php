<?php
/**
 * Edição de evento existente (área do organizador).
 * Valida estritamente no backend se o evento pertence ao organizador autenticado.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
exigir_organizador();
require_once ROOT_PATH . '/database/config.php';

const EE_TIPOS = [
    '1' => 'Evento Público',
    '2' => 'Evento Corporativo',
];
const EE_CATEGORIAS = [
    '1' => 'Tecnologia',
    '2' => 'Negócios',
    '3' => 'Marketing',
    '4' => 'Liderança',
];
const EE_FORMATOS = [
    'presencial' => 'Presencial',
    'online'     => 'Online',
    'hibrido'    => 'Híbrido',
];
const EE_UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
const EE_IMG_MAX_BYTES = 5 * 1024 * 1024;
const EE_IMG_MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

$usuario = usuario_logado();
$orgaId  = (int) ($usuario['id'] ?? 0);

// Valida se o organizador existe no banco
try {
    $stmtOrga = $pdo->prepare('SELECT 1 FROM organizadores WHERE id_orga = :id LIMIT 1');
    $stmtOrga->execute([':id' => $orgaId]);
    $organizadorExiste = $stmtOrga->fetchColumn() !== false;
} catch (PDOException $e) {
    error_log('Erro ao validar organizador (editar evento): ' . $e->getMessage());
    $organizadorExiste = false;
}

if (!$organizadorExiste) {
    unset($_SESSION['usuario']);
    flash('erro', 'Sua sessão de organizador não é válida. Entre novamente.');
    redirect_to('login_admin');
}

// Valida o ID do evento e garante que pertence ao organizador logado
$eventoId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$eventoAtual = null;

if ($eventoId) {
    try {
        $stmtEv = $pdo->prepare(
            'SELECT id_event, nome_event, descricao, cidade, estado, tipo, categoria, formato, id_orga, data_event, hora_event, imagem
             FROM eventos
             WHERE id_event = :id AND id_orga = :orga
             LIMIT 1'
        );
        $stmtEv->execute([':id' => $eventoId, ':orga' => $orgaId]);
        $eventoAtual = $stmtEv->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        error_log('Erro ao carregar evento para edição: ' . $e->getMessage());
    }
}

if (!$eventoAtual) {
    flash('erro', 'Evento não encontrado ou você não tem permissão para editá-lo.');
    redirect_to('dashboard');
}

if (empty($_SESSION['csrf_editar_evento'])) {
    $_SESSION['csrf_editar_evento'] = bin2hex(random_bytes(32));
}

$erros      = [];
$errosCampo = [];
$v = [
    'nome_event' => (string) $eventoAtual['nome_event'],
    'descricao'  => (string) ($eventoAtual['descricao'] ?? ''),
    'tipo'       => (string) $eventoAtual['tipo'],
    'categoria'  => (string) $eventoAtual['categoria'],
    'formato'    => (string) $eventoAtual['formato'],
    'data_event' => (string) $eventoAtual['data_event'],
    'hora_event' => substr((string) $eventoAtual['hora_event'], 0, 5),
    'cidade'     => (string) ($eventoAtual['cidade'] ?? ''),
    'estado'     => (string) ($eventoAtual['estado'] ?? ''),
];

$erro = static function (string $campo, string $msg) use (&$erros, &$errosCampo): void {
    $erros[] = $msg;
    $errosCampo[$campo] ??= $msg;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    foreach ($v as $campo => $_) {
        $v[$campo] = trim((string) ($_POST[$campo] ?? $v[$campo]));
    }
    $v['estado'] = strtoupper($v['estado']);
    $removerImagemAtual = isset($_POST['remover_imagem_atual']) && $_POST['remover_imagem_atual'] === '1';

    $csrfOk = hash_equals((string) $_SESSION['csrf_editar_evento'], (string) ($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $erro('geral', 'Não foi possível validar o formulário. Recarregue a página e tente novamente.');
    }

    // Validação dos campos
    $tamNome = mb_strlen($v['nome_event'], 'UTF-8');
    if ($tamNome < 3) {
        $erro('nome_event', 'Informe o nome do evento (mínimo de 3 caracteres).');
    } elseif ($tamNome > 100) {
        $erro('nome_event', 'O nome do evento pode ter no máximo 100 caracteres.');
    }
    if (mb_strlen($v['descricao'], 'UTF-8') > 5000) {
        $erro('descricao', 'A descrição pode ter no máximo 5000 caracteres.');
    }
    if (!isset(EE_TIPOS[$v['tipo']])) {
        $erro('tipo', 'Selecione o tipo do evento.');
    }
    if (!isset(EE_CATEGORIAS[$v['categoria']])) {
        $erro('categoria', 'Selecione a categoria do evento.');
    }
    if (!isset(EE_FORMATOS[$v['formato']])) {
        $erro('formato', 'Selecione o formato do evento.');
    }

    $fuso = new DateTimeZone('America/Sao_Paulo');
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $v['data_event'], $fuso);
    $dataValida = $data instanceof DateTimeImmutable && $data->format('Y-m-d') === $v['data_event'];
    $hora = DateTimeImmutable::createFromFormat('!H:i', $v['hora_event'], $fuso);
    $horaValida = $hora instanceof DateTimeImmutable && $hora->format('H:i') === $v['hora_event'];

    if (!$dataValida) {
        $erro('data_event', 'Informe uma data válida para o evento.');
    }
    if (!$horaValida) {
        $erro('hora_event', 'Informe um horário de início válido.');
    }

    $presencial = $v['formato'] !== 'online';
    if ($presencial && $v['cidade'] === '') {
        $erro('cidade', 'Informe a cidade do evento.');
    }
    if (mb_strlen($v['cidade'], 'UTF-8') > 100) {
        $erro('cidade', 'O nome da cidade pode ter no máximo 100 caracteres.');
    }
    if (($presencial || $v['estado'] !== '') && !in_array($v['estado'], EE_UFS, true)) {
        $erro('estado', 'Informe a sigla de um estado válido (ex.: SP).');
    }

    // Validação de nova imagem opcional
    $arquivo   = $_FILES['imagem'] ?? null;
    $temImagem = is_array($arquivo) && (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $extensao  = '';

    if ($temImagem) {
        $codigo = (int) $arquivo['error'];
        if ($codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE) {
            $erro('imagem', 'A imagem de capa excede o limite permitido.');
        } elseif ($codigo !== UPLOAD_ERR_OK || !is_uploaded_file((string) $arquivo['tmp_name'])) {
            $erro('imagem', 'Não foi possível enviar a nova imagem de capa. Selecione o arquivo novamente.');
        } elseif ((int) $arquivo['size'] > EE_IMG_MAX_BYTES) {
            $erro('imagem', 'A imagem de capa deve ter no máximo 5 MB.');
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($arquivo['tmp_name']);
            if (!isset(EE_IMG_MIMES[$mime]) || @getimagesize($arquivo['tmp_name']) === false) {
                $erro('imagem', 'A imagem de capa deve ser um arquivo JPG, PNG ou WEBP válido.');
            } else {
                $extensao = EE_IMG_MIMES[$mime];
            }
        }
    }

    if (!$erros) {
        $imagemAntiga    = !empty($eventoAtual['imagem']) ? (string) $eventoAtual['imagem'] : null;
        $caminhoRelativo = $removerImagemAtual ? null : $imagemAntiga;
        $caminhoDisco    = null;

        if ($temImagem) {
            $pasta = ROOT_PATH . '/assets/uploads/eventos';
            if (!is_dir($pasta) && !mkdir($pasta, 0755, true) && !is_dir($pasta)) {
                $erro('imagem', 'Não foi possível salvar a imagem de capa no momento.');
            } else {
                $nomeArquivo  = bin2hex(random_bytes(16)) . '.' . $extensao;
                $caminhoDisco = $pasta . '/' . $nomeArquivo;
                if (move_uploaded_file($arquivo['tmp_name'], $caminhoDisco)) {
                    $caminhoRelativo = 'uploads/eventos/' . $nomeArquivo;
                } else {
                    $caminhoDisco = null;
                    $erro('imagem', 'Não foi possível salvar a imagem de capa no momento.');
                }
            }
        }

        if (!$erros) {
            try {
                $stmtUpd = $pdo->prepare(
                    'UPDATE eventos
                     SET nome_event = :nome,
                         descricao  = :descricao,
                         cidade     = :cidade,
                         estado     = :estado,
                         tipo       = :tipo,
                         categoria  = :categoria,
                         formato    = :formato,
                         data_event = :data,
                         hora_event = :hora,
                         imagem     = :imagem
                     WHERE id_event = :id AND id_orga = :orga'
                );
                $stmtUpd->execute([
                    ':nome'      => $v['nome_event'],
                    ':descricao' => $v['descricao'] !== '' ? $v['descricao'] : null,
                    ':cidade'    => $v['cidade'] !== '' ? $v['cidade'] : null,
                    ':estado'    => $v['estado'] !== '' ? $v['estado'] : null,
                    ':tipo'      => $v['tipo'],
                    ':categoria' => $v['categoria'],
                    ':formato'   => $v['formato'],
                    ':data'      => $v['data_event'],
                    ':hora'      => $v['hora_event'] . ':00',
                    ':imagem'    => $caminhoRelativo,
                    ':id'        => $eventoId,
                    ':orga'      => $orgaId,
                ]);

                // Remove arquivo antigo do disco caso tenha sido substituído ou removido
                if ($imagemAntiga !== null && $imagemAntiga !== $caminhoRelativo) {
                    $discoAntigo = ROOT_PATH . '/assets/' . ltrim($imagemAntiga, '/');
                    if (is_file($discoAntigo)) {
                        @unlink($discoAntigo);
                    }
                }

                $_SESSION['csrf_editar_evento'] = bin2hex(random_bytes(32));
                flash('ok', 'Evento atualizado com sucesso!');
                redirect_to('dashboard');
            } catch (PDOException $e) {
                error_log('Erro ao atualizar evento EventCop: ' . $e->getMessage());
                $erro('geral', 'Não foi possível salvar as alterações no momento. Tente novamente.');
            }

            if ($caminhoDisco !== null && is_file($caminhoDisco)) {
                @unlink($caminhoDisco);
            }
        }
    }
}

$pageTitle = 'Editar Evento | EventCop';
$pageCss   = ['pages/criar-evento.css'];
$pageJs    = ['pages/criar-evento.js'];
$menuAtivo = 'admin';

require ROOT_PATH . '/includes/layout/head.php';
require ROOT_PATH . '/includes/layout/header.php';
?>

<main class="ef-page">
    <div class="ef-container">

        <header class="ef-head">
            <a href="<?= route('dashboard') ?>" class="ef-back">&larr; Voltar ao painel</a>
            <h1 class="ef-title">Editar evento</h1>
            <p class="ef-subtitle">Atualize as informações abaixo. As alterações serão refletidas na galeria e na página pública do evento.</p>
        </header>

        <?php if ($erros): ?>
            <div class="alert alert-erro ef-alert" role="alert" data-ef-alert>
                <strong><?= count($erros) === 1 ? 'Não foi possível salvar as alterações:' : 'Revise os campos destacados:' ?></strong>
                <?php if (count($erros) === 1): ?>
                    <?= e($erros[0]) ?>
                <?php else: ?>
                    <ul>
                        <?php foreach ($erros as $msg): ?>
                            <li><?= e($msg) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= route('editar-evento', ['id' => $eventoId]) ?>" id="formEditarEvento" class="ef-form" enctype="multipart/form-data" novalidate>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_editar_evento']) ?>">

            <!-- 1. Informações -->
            <section class="card ef-card">
                <div class="ef-card-head">
                    <span class="ef-step">1</span>
                    <div>
                        <h2>Informações do evento</h2>
                        <p>O nome e a descrição aparecem na galeria e na página do evento.</p>
                    </div>
                </div>

                <div class="ef-field<?= isset($errosCampo['nome_event']) ? ' has-error' : '' ?>">
                    <label for="efNome">Nome do evento <span class="ef-req">*</span></label>
                    <input type="text" id="efNome" name="nome_event" required minlength="3" maxlength="100"
                           value="<?= e($v['nome_event']) ?>" data-ef-count="efNomeCount">
                    <div class="ef-meta">
                        <small class="ef-error"><?= e($errosCampo['nome_event'] ?? '') ?></small>
                        <small class="ef-count"><span id="efNomeCount">0</span>/100</small>
                    </div>
                </div>

                <div class="ef-field<?= isset($errosCampo['descricao']) ? ' has-error' : '' ?>">
                    <label for="efDescricao">Descrição</label>
                    <textarea id="efDescricao" name="descricao" rows="5" maxlength="5000"
                              data-ef-count="efDescCount"><?= e($v['descricao']) ?></textarea>
                    <div class="ef-meta">
                        <small class="ef-error"><?= e($errosCampo['descricao'] ?? '') ?></small>
                        <small class="ef-count"><span id="efDescCount">0</span>/5000</small>
                    </div>
                </div>

                <div class="ef-field<?= isset($errosCampo['tipo']) ? ' has-error' : '' ?>">
                    <span class="ef-label">Tipo do evento <span class="ef-req">*</span></span>
                    <div class="ef-options ef-options-2" role="radiogroup" aria-label="Tipo do evento">
                        <?php $primeiro = true; foreach (EE_TIPOS as $cod => $rotulo): ?>
                            <label class="ef-option">
                                <input type="radio" name="tipo" value="<?= e((string) $cod) ?>"<?= $v['tipo'] === (string) $cod ? ' checked' : '' ?><?= $primeiro ? ' required' : '' ?>>
                                <span><?= e($rotulo) ?></span>
                            </label>
                        <?php $primeiro = false; endforeach; ?>
                    </div>
                    <small class="ef-error"><?= e($errosCampo['tipo'] ?? '') ?></small>
                </div>

                <div class="ef-field<?= isset($errosCampo['categoria']) ? ' has-error' : '' ?>">
                    <span class="ef-label">Categoria <span class="ef-req">*</span></span>
                    <div class="ef-options ef-options-4" role="radiogroup" aria-label="Categoria">
                        <?php $primeiro = true; foreach (EE_CATEGORIAS as $cod => $rotulo): ?>
                            <label class="ef-option">
                                <input type="radio" name="categoria" value="<?= e((string) $cod) ?>"<?= $v['categoria'] === (string) $cod ? ' checked' : '' ?><?= $primeiro ? ' required' : '' ?>>
                                <span><?= e($rotulo) ?></span>
                            </label>
                        <?php $primeiro = false; endforeach; ?>
                    </div>
                    <small class="ef-error"><?= e($errosCampo['categoria'] ?? '') ?></small>
                </div>

                <div class="ef-field<?= isset($errosCampo['formato']) ? ' has-error' : '' ?>">
                    <span class="ef-label">Formato <span class="ef-req">*</span></span>
                    <div class="ef-options ef-options-3" role="radiogroup" aria-label="Formato">
                        <?php foreach (EE_FORMATOS as $cod => $rotulo): ?>
                            <label class="ef-option">
                                <input type="radio" name="formato" value="<?= e($cod) ?>"<?= $v['formato'] === $cod ? ' checked' : '' ?>>
                                <span><?= e($rotulo) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <small class="ef-error"><?= e($errosCampo['formato'] ?? '') ?></small>
                </div>
            </section>

            <!-- 2. Data e local -->
            <section class="card ef-card">
                <div class="ef-card-head">
                    <span class="ef-step">2</span>
                    <div>
                        <h2>Data e local</h2>
                        <p data-ef-local-hint>Informe quando e onde o evento acontece.</p>
                    </div>
                </div>

                <div class="ef-grid-2">
                    <div class="ef-field<?= isset($errosCampo['data_event']) ? ' has-error' : '' ?>">
                        <label for="efData">Data <span class="ef-req">*</span></label>
                        <input type="date" id="efData" name="data_event" required value="<?= e($v['data_event']) ?>">
                        <small class="ef-error"><?= e($errosCampo['data_event'] ?? '') ?></small>
                    </div>
                    <div class="ef-field<?= isset($errosCampo['hora_event']) ? ' has-error' : '' ?>">
                        <label for="efHora">Horário de início <span class="ef-req">*</span></label>
                        <input type="time" id="efHora" name="hora_event" required value="<?= e($v['hora_event']) ?>">
                        <small class="ef-error"><?= e($errosCampo['hora_event'] ?? '') ?></small>
                    </div>
                </div>

                <div class="ef-grid-city">
                    <div class="ef-field<?= isset($errosCampo['cidade']) ? ' has-error' : '' ?>">
                        <label for="efCidade">Cidade <span class="ef-req" data-ef-local-req>*</span></label>
                        <input type="text" id="efCidade" name="cidade" maxlength="100" value="<?= e($v['cidade']) ?>">
                        <small class="ef-error"><?= e($errosCampo['cidade'] ?? '') ?></small>
                    </div>
                    <div class="ef-field<?= isset($errosCampo['estado']) ? ' has-error' : '' ?>">
                        <label for="efEstado">UF <span class="ef-req" data-ef-local-req>*</span></label>
                        <input type="text" id="efEstado" name="estado" maxlength="2" value="<?= e($v['estado']) ?>" autocomplete="off">
                        <small class="ef-error"><?= e($errosCampo['estado'] ?? '') ?></small>
                    </div>
                </div>
            </section>

            <!-- 3. Imagem de capa -->
            <section class="card ef-card">
                <div class="ef-card-head">
                    <span class="ef-step">3</span>
                    <div>
                        <h2>Imagem de capa</h2>
                        <p>Envie uma nova imagem para substituir a atual ou mantenha a capa existente (JPG, PNG ou WEBP).</p>
                    </div>
                </div>

                <?php if (!empty($eventoAtual['imagem'])): ?>
                    <div style="margin-bottom: 16px; display: flex; flex-wrap: wrap; align-items: center; gap: 16px;">
                        <img src="<?= e(asset((string) $eventoAtual['imagem'])) ?>"
                             alt="Capa atual de <?= e($eventoAtual['nome_event']) ?>"
                             style="width: 180px; height: 105px; object-fit: cover; border-radius: 10px; border: 1px solid rgba(125,26,26,0.2);">
                        <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 0.9rem; font-weight: 700; color: #5a0505; cursor: pointer;">
                            <input type="checkbox" name="remover_imagem_atual" value="1">
                            Remover imagem atual
                        </label>
                    </div>
                <?php endif; ?>

                <div class="ef-field<?= isset($errosCampo['imagem']) ? ' has-error' : '' ?>">
                    <label class="ef-drop" for="efImagem" data-ef-drop>
                        <input type="file" id="efImagem" name="imagem" class="ef-drop-input" accept="image/jpeg,image/png,image/webp">
                        <span class="ef-drop-empty" data-ef-drop-empty>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            <strong>Arraste uma nova imagem aqui</strong>
                            <span>ou <u>clique para procurar</u> no seu computador</span>
                        </span>
                        <span class="ef-drop-filled" data-ef-drop-filled hidden>
                            <img src="" alt="Pré-visualização da nova capa" data-ef-preview>
                            <span class="ef-drop-info">
                                <strong data-ef-file-name></strong>
                                <small data-ef-file-size></small>
                                <button type="button" class="ef-drop-remove" data-ef-remove>Remover seleção</button>
                            </span>
                        </span>
                    </label>
                    <small class="ef-error" data-ef-drop-error><?= e($errosCampo['imagem'] ?? '') ?></small>
                </div>
            </section>

            <div class="ef-actions">
                <a href="<?= route('dashboard') ?>" class="btn btn-outline">Cancelar</a>
                <button type="submit" class="btn btn-solid ef-submit" id="efSubmit">Salvar alterações</button>
            </div>
        </form>
    </div>
</main>

<?php require ROOT_PATH . '/includes/layout/footer.php'; ?>