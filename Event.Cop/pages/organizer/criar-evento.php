<?php
/**
 * Criação de evento (área do organizador).
 *
 * Grava na tabela `eventos`: nome_event, descricao, cidade, estado, tipo, categoria,
 * formato, id_orga, data_event, hora_event, imagem. O id do organizador vem SEMPRE da sessão.
 */
require_once __DIR__ . '/../../includes/bootstrap.php';
exigir_organizador();
require_once ROOT_PATH . '/database/config.php';

/*
 * ATENÇÃO: no banco, `tipo` (enum '1','2') e `categoria` (enum '1'..'4') são códigos.
 * O significado de cada código não está documentado no projeto, então os rótulos abaixo
 * são uma SUPOSIÇÃO (categorias = 4 primeiros filtros do wireframe da galeria). Se o grupo
 * definiu outro significado, ajuste só estes dois arrays.
 */
const CE_TIPOS = [
    '1' => 'Evento Público',
    '2' => 'Evento Corporativo',
];
const CE_CATEGORIAS = [
    '1' => 'Tecnologia',
    '2' => 'Negócios',
    '3' => 'Marketing',
    '4' => 'Liderança',
];
const CE_FORMATOS = [
    'presencial' => 'Presencial',
    'online'     => 'Online',
    'hibrido'    => 'Híbrido',
];
const CE_UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];
const CE_IMG_MAX_BYTES = 5 * 1024 * 1024; // 5 MB
const CE_IMG_MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

$usuario = usuario_logado();
$orgaId  = (int) ($usuario['id'] ?? 0);

// A sessão precisa apontar para um organizador que existe de verdade no banco.
try {
    $stmt = $pdo->prepare('SELECT 1 FROM organizadores WHERE id_orga = :id LIMIT 1');
    $stmt->execute([':id' => $orgaId]);
    $organizadorExiste = $stmt->fetchColumn() !== false;
} catch (PDOException $e) {
    error_log('Erro ao validar organizador (criar evento): ' . $e->getMessage());
    $organizadorExiste = false;
}
if (!$organizadorExiste) {
    unset($_SESSION['usuario']);
    flash('erro', 'Sua sessão de organizador não é válida. Entre novamente.');
    redirect_to('login_admin');
}

// Token CSRF (um por sessão, trocado após cada cadastro com sucesso).
if (empty($_SESSION['csrf_criar-evento'])) {
    $_SESSION['csrf_criar-evento'] = bin2hex(random_bytes(32));
}

$erros      = []; // lista geral (resumo no topo)
$errosCampo = []; // mensagem por campo (aparece embaixo de cada campo)
$v = [
    'nome_event' => '', 'descricao' => '', 'tipo' => '', 'categoria' => '', 'formato' => 'presencial',
    'data_event' => '', 'hora_event' => '', 'cidade' => '', 'estado' => '',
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

    $csrfOk = hash_equals((string) $_SESSION['csrf_criar-evento'], (string) ($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $erro('geral', 'Não foi possível validar o formulário. Recarregue a página e tente novamente.');
    }

    // --- Passo 1: dados do evento ---
    $tamNome = mb_strlen($v['nome_event'], 'UTF-8');
    if ($tamNome < 3) {
        $erro('nome_event', 'Informe o nome do evento (mínimo de 3 caracteres).');
    } elseif ($tamNome > 100) {
        $erro('nome_event', 'O nome do evento pode ter no máximo 100 caracteres.');
    }
    if (mb_strlen($v['descricao'], 'UTF-8') > 5000) {
        $erro('descricao', 'A descrição pode ter no máximo 5000 caracteres.');
    }
    if (!isset(CE_TIPOS[$v['tipo']])) {
        $erro('tipo', 'Selecione o tipo do evento.');
    }
    if (!isset(CE_CATEGORIAS[$v['categoria']])) {
        $erro('categoria', 'Selecione a categoria do evento.');
    }
    if (!isset(CE_FORMATOS[$v['formato']])) {
        $erro('formato', 'Selecione o formato do evento.');
    }

    // --- Passo 2: data, horário e local ---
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
    if ($dataValida && $horaValida) {
        $inicio = $data->setTime((int) $hora->format('H'), (int) $hora->format('i'));
        if ($inicio < new DateTimeImmutable('now', $fuso)) {
            $erro('data_event', 'A data e o horário do evento precisam estar no futuro.');
        }
    }

    $presencial = $v['formato'] !== 'online';
    if ($presencial && $v['cidade'] === '') {
        $erro('cidade', 'Informe a cidade do evento.');
    }
    if (mb_strlen($v['cidade'], 'UTF-8') > 100) {
        $erro('cidade', 'O nome da cidade pode ter no máximo 100 caracteres.');
    }
    if (($presencial || $v['estado'] !== '') && !in_array($v['estado'], CE_UFS, true)) {
        $erro('estado', 'Informe a sigla de um estado válido (ex.: SP).');
    }

    // --- Passo 3: imagem de capa (opcional) ---
    $arquivo   = $_FILES['imagem'] ?? null;
    $temImagem = is_array($arquivo) && (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $extensao  = '';
    if ($temImagem) {
        $codigo = (int) $arquivo['error'];
        if ($codigo === UPLOAD_ERR_INI_SIZE || $codigo === UPLOAD_ERR_FORM_SIZE) {
            $erro('imagem', 'A imagem de capa é maior que o limite de 2 MB.');
        } elseif ($codigo !== UPLOAD_ERR_OK || !is_uploaded_file((string) $arquivo['tmp_name'])) {
            $erro('imagem', 'Não foi possível enviar a imagem de capa. Selecione o arquivo novamente.');
        } elseif ((int) $arquivo['size'] > CE_IMG_MAX_BYTES) {
            $erro('imagem', 'A imagem de capa deve ter no máximo 2 MB.');
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($arquivo['tmp_name']);
            if (!isset(CE_IMG_MIMES[$mime]) || @getimagesize($arquivo['tmp_name']) === false) {
                $erro('imagem', 'A imagem de capa deve ser um arquivo JPG, PNG ou WEBP válido.');
            } else {
                $extensao = CE_IMG_MIMES[$mime];
            }
        }
    }

    // --- Gravação ---
    if (!$erros) {
        $caminhoRelativo = null; // guardado em `imagem`, relativo a /assets (use com asset())
        $caminhoDisco    = null;

        if ($temImagem) {
            $pasta = ROOT_PATH . '/assets/uploads/eventos';
            if (!is_dir($pasta) && !mkdir($pasta, 0755, true) && !is_dir($pasta)) {
                $erro('imagem', 'Não foi possível salvar a imagem de capa no momento. Tente novamente.');
            } else {
                $nomeArquivo  = bin2hex(random_bytes(16)) . '.' . $extensao;
                $caminhoDisco = $pasta . '/' . $nomeArquivo;
                if (move_uploaded_file($arquivo['tmp_name'], $caminhoDisco)) {
                    $caminhoRelativo = 'uploads/eventos/' . $nomeArquivo;
                } else {
                    $caminhoDisco = null;
                    $erro('imagem', 'Não foi possível salvar a imagem de capa no momento. Tente novamente.');
                }
            }
        }

        if (!$erros) {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO eventos (nome_event, descricao, cidade, estado, tipo, categoria, formato, id_orga, data_event, hora_event, imagem)
                     VALUES (:nome, :descricao, :cidade, :estado, :tipo, :categoria, :formato, :orga, :data, :hora, :imagem)'
                );
                $executou = $stmt->execute([
                    ':nome'      => $v['nome_event'],
                    ':descricao' => $v['descricao'] !== '' ? $v['descricao'] : null,
                    ':cidade'    => $v['cidade'] !== '' ? $v['cidade'] : null,
                    ':estado'    => $v['estado'] !== '' ? $v['estado'] : null,
                    ':tipo'      => $v['tipo'],
                    ':categoria' => $v['categoria'],
                    ':formato'   => $v['formato'],
                    ':orga'      => $orgaId,
                    ':data'      => $v['data_event'],
                    ':hora'      => $v['hora_event'] . ':00',
                    ':imagem'    => $caminhoRelativo,
                ]);
                $novoId = (int) $pdo->lastInsertId();

                if ($executou && $stmt->rowCount() === 1 && $novoId > 0) {
                    $_SESSION['csrf_criar_evento'] = bin2hex(random_bytes(32));
                    flash('ok', 'Evento criado com sucesso!');
                    redirect_to('dashboard');
                }
                $erro('geral', 'Não foi possível criar o evento. Tente novamente.');
            } catch (PDOException $e) {
                error_log('Erro ao criar evento EventCop: ' . $e->getMessage());
                $erro('geral', 'Não foi possível criar o evento no momento. Tente novamente.');
            }

            // Falhou depois do upload: não deixa imagem órfã.
            if ($caminhoDisco !== null && is_file($caminhoDisco)) {
                unlink($caminhoDisco);
            }
        }
    }
}

$hoje      = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$pageTitle = 'Criar Evento | EventCop';
$pageCss   = ['pages/criar-evento.css'];
$pageJs    = ['pages/criar-evento.js'];
$menuAtivo = 'divulgar';

require ROOT_PATH . '/includes/layout/head.php';
require ROOT_PATH . '/includes/layout/header.php';
?>

<main class="ef-page">
    <div class="ef-container">

        <header class="ef-head">
            <a href="<?= route('dashboard') ?>" class="ef-back">&larr; Voltar ao painel</a>
            <h1 class="ef-title">Criar novo evento</h1>
            <p class="ef-subtitle">Preencha as informações abaixo. Campos com <span class="ef-req">*</span> são obrigatórios.</p>
        </header>

        <?php if ($erros): ?>
            <div class="alert alert-erro ef-alert" role="alert" data-ef-alert>
                <strong><?= count($erros) === 1 ? 'Não foi possível criar o evento:' : 'Revise os campos destacados:' ?></strong>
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

        <form method="POST" action="<?= route('criar-evento') ?>" id="formCriarEvento" class="ef-form" enctype="multipart/form-data" novalidate>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_criar-evento']) ?>">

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
                           placeholder="Ex.: Simpósio de Inovação Corporativa 2026" value="<?= e($v['nome_event']) ?>" data-ef-count="efNomeCount">
                    <div class="ef-meta">
                        <small class="ef-error"><?= e($errosCampo['nome_event'] ?? '') ?></small>
                        <small class="ef-count"><span id="efNomeCount">0</span>/100</small>
                    </div>
                </div>

                <div class="ef-field<?= isset($errosCampo['descricao']) ? ' has-error' : '' ?>">
                    <label for="efDescricao">Descrição</label>
                    <textarea id="efDescricao" name="descricao" rows="5" maxlength="5000"
                              placeholder="Conte quais são os objetivos, o público-alvo e os destaques do evento..." data-ef-count="efDescCount"><?= e($v['descricao']) ?></textarea>
                    <div class="ef-meta">
                        <small class="ef-error"><?= e($errosCampo['descricao'] ?? '') ?></small>
                        <small class="ef-count"><span id="efDescCount">0</span>/5000</small>
                    </div>
                </div>

                <div class="ef-field<?= isset($errosCampo['tipo']) ? ' has-error' : '' ?>">
                    <span class="ef-label">Tipo do evento <span class="ef-req">*</span></span>
                    <div class="ef-options ef-options-2" role="radiogroup" aria-label="Tipo do evento">
                        <?php $primeiro = true; foreach (CE_TIPOS as $cod => $rotulo): ?>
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
                        <?php $primeiro = true; foreach (CE_CATEGORIAS as $cod => $rotulo): ?>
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
                        <?php foreach (CE_FORMATOS as $cod => $rotulo): ?>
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
                        <input type="date" id="efData" name="data_event" required min="<?= e($hoje) ?>" value="<?= e($v['data_event']) ?>">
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
                        <input type="text" id="efCidade" name="cidade" maxlength="100" placeholder="Ex.: São José dos Campos" value="<?= e($v['cidade']) ?>">
                        <small class="ef-error"><?= e($errosCampo['cidade'] ?? '') ?></small>
                    </div>
                    <div class="ef-field<?= isset($errosCampo['estado']) ? ' has-error' : '' ?>">
                        <label for="efEstado">UF <span class="ef-req" data-ef-local-req>*</span></label>
                        <input type="text" id="efEstado" name="estado" maxlength="2" placeholder="SP" value="<?= e($v['estado']) ?>" autocomplete="off">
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
                        <p>Opcional. Arraste uma imagem para cá ou clique para escolher (JPG, PNG ou WEBP, até 2 MB).</p>
                    </div>
                </div>

                <div class="ef-field<?= isset($errosCampo['imagem']) ? ' has-error' : '' ?>">
                    <label class="ef-drop" for="efImagem" data-ef-drop>
                        <input type="file" id="efImagem" name="imagem" class="ef-drop-input" accept="image/jpeg,image/png,image/webp">
                        <span class="ef-drop-empty" data-ef-drop-empty>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            <strong>Arraste a imagem aqui</strong>
                            <span>ou <u>clique para procurar</u> no seu computador</span>
                        </span>
                        <span class="ef-drop-filled" data-ef-drop-filled hidden>
                            <img src="" alt="Pré-visualização da capa" data-ef-preview>
                            <span class="ef-drop-info">
                                <strong data-ef-file-name></strong>
                                <small data-ef-file-size></small>
                                <button type="button" class="ef-drop-remove" data-ef-remove>Remover imagem</button>
                            </span>
                        </span>
                    </label>
                    <small class="ef-error" data-ef-drop-error><?= e($errosCampo['imagem'] ?? '') ?></small>
                    <?php if ($erros): ?>
                        <small class="ef-hint">Por segurança, o navegador não guarda o arquivo escolhido: envie a imagem novamente, se quiser usá-la.</small>
                    <?php endif; ?>
                </div>
            </section>

            <div class="ef-actions">
                <a href="<?= route('dashboard') ?>" class="btn btn-outline">Cancelar</a>
                <button type="submit" class="btn btn-solid ef-submit" id="efSubmit">Criar evento</button>
            </div>
        </form>
    </div>
</main>

<?php require ROOT_PATH . '/includes/layout/footer.php'; ?>
