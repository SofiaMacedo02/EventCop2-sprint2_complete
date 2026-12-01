<?php
require_once __DIR__ . '/../../includes/bootstrap.php';
require_once ROOT_PATH . '/database/config.php';

const PRF_CATEGORIAS = [
    '1' => 'Tecnologia',
    '2' => 'Negócios',
    '3' => 'Marketing',
    '4' => 'Liderança',
];

const PRF_FORMATOS = [
    'presencial' => 'Presencial',
    'online'     => 'Online',
    'hibrido'    => 'Híbrido',
];

$usuarioSessao = usuario_logado();
if (!$usuarioSessao) {
    $_SESSION['redirect_after_login'] = route('perfil');
    flash('erro', 'Faça login para acessar seu perfil.');
    redirect_to('login');
}

if (($usuarioSessao['tipo'] ?? '') !== 'participante') {
    flash('erro', 'Esta área é exclusiva para contas de participantes.');
    redirect_to('dashboard');
}

$userId = (int) ($usuarioSessao['id'] ?? 0);
if ($userId <= 0) {
    unset($_SESSION['usuario']);
    redirect_to('login');
}

if (empty($_SESSION['csrf_perfil'])) {
    $_SESSION['csrf_perfil'] = bin2hex(random_bytes(32));
}

// Carrega dados reais do participante no banco
$stmtUser = $pdo->prepare(
    'SELECT id_user, nome_user, email_user, senha_user, telefone_user
     FROM usuarios
     WHERE id_user = :id
     LIMIT 1'
);
$stmtUser->execute([':id' => $userId]);
$dadosUser = $stmtUser->fetch(PDO::FETCH_ASSOC);

if (!$dadosUser) {
    unset($_SESSION['usuario']);
    flash('erro', 'Conta de participante não encontrada. Entre novamente.');
    redirect_to('login');
}

$errosDados = [];
$errosSenha = [];
$abrirEdicao = false;

$form = [
    'nome_user'     => (string) $dadosUser['nome_user'],
    'email_user'    => (string) $dadosUser['email_user'],
    'telefone_user' => (string) ($dadosUser['telefone_user'] ?? ''),
];

// Processamento dos formulários (Editar dados, Alterar senha, Remover favorito)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $acao   = (string) ($_POST['acao'] ?? '');
    $csrfOk = hash_equals((string) $_SESSION['csrf_perfil'], (string) ($_POST['csrf'] ?? ''));

    if (!$csrfOk) {
        flash('erro', 'Não foi possível validar sua solicitação. Recarregue a página e tente novamente.');
        redirect_to('perfil');
    }

    if ($acao === 'editar_dados') {
        $abrirEdicao = true;
        $form['nome_user']     = trim((string) ($_POST['nome_user'] ?? ''));
        $form['email_user']    = mb_strtolower(trim((string) ($_POST['email_user'] ?? '')), 'UTF-8');
        $form['telefone_user'] = trim((string) ($_POST['telefone_user'] ?? ''));

        if (mb_strlen($form['nome_user'], 'UTF-8') < 3) {
            $errosDados[] = 'Informe seu nome completo (mínimo de 3 caracteres).';
        } elseif (mb_strlen($form['nome_user'], 'UTF-8') > 100) {
            $errosDados[] = 'O nome pode ter no máximo 100 caracteres.';
        }

        if (!filter_var($form['email_user'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email_user'], 'UTF-8') > 100) {
            $errosDados[] = 'Informe um endereço de e-mail válido.';
        }

        if ($form['telefone_user'] !== '' && mb_strlen($form['telefone_user'], 'UTF-8') > 20) {
            $errosDados[] = 'O telefone pode ter no máximo 20 caracteres.';
        }

        // Verifica se outro usuário já usa esse e-mail
        if (!$errosDados) {
            $stmtDup = $pdo->prepare(
                'SELECT 1 FROM usuarios WHERE email_user = :email AND id_user <> :id LIMIT 1'
            );
            $stmtDup->execute([':email' => $form['email_user'], ':id' => $userId]);
            if ($stmtDup->fetchColumn() !== false) {
                $errosDados[] = 'Este e-mail já está sendo utilizado por outra conta.';
            }
        }

        if (!$errosDados) {
            try {
                $stmtUpd = $pdo->prepare(
                    'UPDATE usuarios
                     SET nome_user = :nome, email_user = :email, telefone_user = :tel
                     WHERE id_user = :id'
                );
                $stmtUpd->execute([
                    ':nome'  => $form['nome_user'],
                    ':email' => $form['email_user'],
                    ':tel'   => $form['telefone_user'] !== '' ? $form['telefone_user'] : null,
                    ':id'    => $userId,
                ]);

                // Atualiza os dados armazenados na sessão
                $_SESSION['usuario']['nome']  = $form['nome_user'];
                $_SESSION['usuario']['email'] = $form['email_user'];
                $_SESSION['csrf_perfil'] = bin2hex(random_bytes(32));

                flash('ok', 'Seus dados pessoais foram atualizados com sucesso!');
                redirect_to('perfil');
            } catch (PDOException $e) {
                error_log('Erro ao atualizar perfil do participante: ' . $e->getMessage());
                $errosDados[] = 'Não foi possível salvar suas alterações no momento.';
            }
        }
    } elseif ($acao === 'alterar_senha') {
        $abrirEdicao = true;
        $senhaAtual  = (string) ($_POST['senha_atual'] ?? '');
        $novaSenha   = (string) ($_POST['nova_senha'] ?? '');
        $confSenha   = (string) ($_POST['confirmar_senha'] ?? '');

        if ($senhaAtual === '' || !password_verify($senhaAtual, (string) $dadosUser['senha_user'])) {
            $errosSenha[] = 'A senha atual informada está incorreta.';
        }
        if (mb_strlen($novaSenha, 'UTF-8') < 6) {
            $errosSenha[] = 'A nova senha deve ter pelo menos 6 caracteres.';
        }
        if ($novaSenha !== $confSenha) {
            $errosSenha[] = 'A confirmação da nova senha não confere.';
        }

        if (!$errosSenha) {
            try {
                $hashNova = password_hash($novaSenha, PASSWORD_DEFAULT);
                $stmtPass = $pdo->prepare('UPDATE usuarios SET senha_user = :senha WHERE id_user = :id');
                $stmtPass->execute([':senha' => $hashNova, ':id' => $userId]);

                $_SESSION['csrf_perfil'] = bin2hex(random_bytes(32));
                flash('ok', 'Sua senha foi alterada com sucesso!');
                redirect_to('perfil');
            } catch (PDOException $e) {
                error_log('Erro ao alterar senha do participante: ' . $e->getMessage());
                $errosSenha[] = 'Não foi possível alterar sua senha no momento.';
            }
        }
    } elseif ($acao === 'remover_favorito') {
        $eventId = (int) ($_POST['id_event'] ?? 0);
        if ($eventId > 0) {
            try {
                $stmtDelFav = $pdo->prepare(
                    'DELETE FROM usuarios_favoritos WHERE id_user = :user AND id_event = :event'
                );
                $stmtDelFav->execute([':user' => $userId, ':event' => $eventId]);
                $_SESSION['csrf_perfil'] = bin2hex(random_bytes(32));
                flash('ok', 'Evento removido dos seus favoritos.');
            } catch (PDOException $e) {
                error_log('Erro ao remover favorito no perfil: ' . $e->getMessage());
                flash('erro', 'Não foi possível remover o favorito agora.');
            }
        }
        redirect_to('perfil');
    }
}

// Busca inscrições do participante (confirmadas e canceladas)
$inscricoes = [];
try {
    $stmtInsc = $pdo->prepare(
        "SELECT ce.id_cliente_evento, ce.status_inscricao, ce.data_inscricao,
                e.id_event, e.nome_event, e.cidade, e.estado, e.formato, e.categoria, e.data_event, e.hora_event, e.imagem
         FROM clientes_eventos ce
         INNER JOIN eventos e ON e.id_event = ce.id_event
         WHERE ce.id_user = :user
         ORDER BY
            CASE WHEN ce.status_inscricao = 'confirmada' THEN 0 ELSE 1 END,
            e.data_event DESC,
            ce.id_cliente_evento DESC"
    );
    $stmtInsc->execute([':user' => $userId]);
    $inscricoes = $stmtInsc->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Erro ao carregar inscrições no perfil: ' . $e->getMessage());
}

// Busca favoritos salvos no banco vinculados à conta
$favoritosBanco = [];
$favoritosIds   = [];
try {
    $stmtFav = $pdo->prepare(
        'SELECT e.id_event, e.nome_event, e.cidade, e.estado, e.formato, e.categoria, e.data_event, e.hora_event, e.imagem
         FROM usuarios_favoritos uf
         INNER JOIN eventos e ON e.id_event = uf.id_event
         WHERE uf.id_user = :user
         ORDER BY uf.data_favorito DESC'
    );
    $stmtFav->execute([':user' => $userId]);
    $favoritosBanco = $stmtFav->fetchAll(PDO::FETCH_ASSOC);
    $favoritosIds   = array_map(static fn(array $r): int => (int) $r['id_event'], $favoritosBanco);
} catch (PDOException $e) {
    error_log('Erro ao carregar favoritos no perfil: ' . $e->getMessage());
}

$pageTitle = 'Meu Perfil | EventCop';
$pageCss   = ['pages/perfil.css'];
$menuAtivo = 'perfil';

require ROOT_PATH . '/includes/layout/head.php';
require ROOT_PATH . '/includes/layout/header.php';
?>

<main class="prf-page"
      data-perfil-root
      data-fav-api="<?= e(route('favoritos_api')) ?>"
      data-fav-ids="<?= e(json_encode($favoritosIds)) ?>">
    <div class="prf-container">

        <header class="prf-header">
            <div>
                <span class="prf-kicker">Área do Participante</span>
                <h1 class="prf-title">Meu perfil</h1>
                <p class="prf-subtitle">Gerencie seus dados pessoais, acompanhe suas inscrições e acesse seus eventos favoritos.</p>
            </div>
            <a href="<?= route('galeria') ?>" class="btn btn-outline">Explorar eventos</a>
        </header>

        <?php foreach (flash_consumir() as $msg): ?>
            <div class="alert <?= $msg['tipo'] === 'ok' ? 'alert-ok' : 'alert-erro' ?> prf-alert" role="alert">
                <?= e($msg['msg']) ?>
            </div>
        <?php endforeach; ?>

        <!-- 1. Informações Pessoais -->
        <section class="card prf-card" aria-labelledby="tituloDados">
            <div class="prf-card-head">
                <div class="prf-user-summary">
                    <div class="prf-avatar" aria-hidden="true">
                        <?= e(mb_strtoupper(mb_substr((string) $dadosUser['nome_user'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
                    </div>
                    <div>
                        <h2 id="tituloDados"><?= e((string) $dadosUser['nome_user']) ?></h2>
                        <p class="prf-muted">Participante EventCop</p>
                    </div>
                </div>

                <button type="button" class="btn btn-solid" id="btnToggleEditar" aria-expanded="<?= $abrirEdicao ? 'true' : 'false' ?>">
                    <?= $abrirEdicao ? 'Fechar edição' : 'Editar perfil' ?>
                </button>
            </div>

            <div class="prf-info-grid">
                <div class="prf-info-item">
                    <span class="prf-label">Nome completo</span>
                    <strong><?= e((string) $dadosUser['nome_user']) ?></strong>
                </div>
                <div class="prf-info-item">
                    <span class="prf-label">E-mail de acesso</span>
                    <strong><?= e((string) $dadosUser['email_user']) ?></strong>
                </div>
                <div class="prf-info-item">
                    <span class="prf-label">Telefone</span>
                    <strong><?= !empty($dadosUser['telefone_user']) ? e((string) $dadosUser['telefone_user']) : 'Não informado' ?></strong>
                </div>
            </div>

            <!-- Painel expansível de Edição + Alteração de Senha -->
            <div class="prf-edit-panel" id="painelEdicao"<?= $abrirEdicao ? '' : ' hidden' ?>>
                <div class="prf-forms-grid">

                    <!-- Formulário 1: Dados Pessoais -->
                    <form method="POST" action="<?= route('perfil') ?>" class="prf-form-box" novalidate>
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_perfil']) ?>">
                        <input type="hidden" name="acao" value="editar_dados">

                        <h3>Atualizar informações</h3>

                        <?php if ($errosDados): ?>
                            <div class="alert alert-erro prf-form-alert" role="alert">
                                <?php foreach ($errosDados as $err): ?>
                                    <div><?= e($err) ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="prf-field">
                            <label for="prfNome">Nome completo</label>
                            <input type="text" id="prfNome" name="nome_user" required maxlength="100" value="<?= e($form['nome_user']) ?>">
                        </div>

                        <div class="prf-field">
                            <label for="prfEmail">E-mail</label>
                            <input type="email" id="prfEmail" name="email_user" required maxlength="100" value="<?= e($form['email_user']) ?>">
                        </div>

                        <div class="prf-field">
                            <label for="prfTel">Telefone</label>
                            <input type="tel" id="prfTel" name="telefone_user" maxlength="20" placeholder="(12) 99999-9999" value="<?= e($form['telefone_user']) ?>">
                        </div>

                        <button type="submit" class="btn btn-solid">Salvar alterações</button>
                    </form>

                    <!-- Formulário 2: Alterar Senha -->
                    <form method="POST" action="<?= route('perfil') ?>" class="prf-form-box" novalidate>
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_perfil']) ?>">
                        <input type="hidden" name="acao" value="alterar_senha">

                        <h3>Alterar senha</h3>

                        <?php if ($errosSenha): ?>
                            <div class="alert alert-erro prf-form-alert" role="alert">
                                <?php foreach ($errosSenha as $err): ?>
                                    <div><?= e($err) ?></div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="prf-field">
                            <label for="prfSenhaAtual">Senha atual</label>
                            <input type="password" id="prfSenhaAtual" name="senha_atual" required autocomplete="current-password">
                        </div>

                        <div class="prf-field">
                            <label for="prfNovaSenha">Nova senha (mínimo 6 caracteres)</label>
                            <input type="password" id="prfNovaSenha" name="nova_senha" required minlength="6" autocomplete="new-password">
                        </div>

                        <div class="prf-field">
                            <label for="prfConfSenha">Confirmar nova senha</label>
                            <input type="password" id="prfConfSenha" name="confirmar_senha" required minlength="6" autocomplete="new-password">
                        </div>

                        <button type="submit" class="btn btn-outline">Atualizar senha</button>
                    </form>

                </div>
            </div>
        </section>

        <!-- 2. Minhas Inscrições -->
        <section class="prf-section" id="minhas-inscricoes" aria-labelledby="tituloInscricoes">
            <div class="prf-section-head">
                <div>
                    <h2 id="tituloInscricoes">Minhas inscrições</h2>
                    <p class="prf-muted">Eventos em que você confirmou ou gerenciou sua participação</p>
                </div>
                <span class="prf-badge-count"><?= count($inscricoes) ?></span>
            </div>

            <?php if (!$inscricoes): ?>
                <div class="prf-empty card">
                    <h3>Você ainda não possui inscrições</h3>
                    <p>Explore os eventos disponíveis na galeria e garanta sua vaga.</p>
                    <a href="<?= route('galeria') ?>" class="btn btn-solid">Ver eventos disponíveis</a>
                </div>
            <?php else: ?>
                <div class="prf-grid">
                    <?php foreach ($inscricoes as $ins): ?>
                        <?php
                        $idEv      = (int) $ins['id_event'];
                        $status    = (string) ($ins['status_inscricao'] ?? 'confirmada');
                        $confirmada = $status === 'confirmada';
                        $fmtCod    = (string) ($ins['formato'] ?? 'presencial');
                        $fmtNome   = PRF_FORMATOS[$fmtCod] ?? ucfirst($fmtCod);
                        $localTxt  = $fmtCod === 'online'
                            ? 'Online'
                            : trim(($ins['cidade'] ?? '') . (!empty($ins['estado']) ? ' - ' . $ins['estado'] : ''));
                        $capaUrl   = !empty($ins['imagem']) ? asset($ins['imagem']) : '';
                        ?>
                        <article class="prf-event-card">
                            <div class="prf-event-media">
                                <?php if ($capaUrl !== ''): ?>
                                    <img src="<?= e($capaUrl) ?>" alt="Capa de <?= e($ins['nome_event']) ?>" loading="lazy">
                                <?php else: ?>
                                    <div class="prf-event-fallback" aria-hidden="true">
                                        <?= e(mb_strtoupper(mb_substr($ins['nome_event'], 0, 2, 'UTF-8'), 'UTF-8')) ?>
                                    </div>
                                <?php endif; ?>

                                <span class="prf-status-pill <?= $confirmada ? 'is-confirmed' : 'is-canceled' ?>">
                                    <?= $confirmada ? 'Confirmada' : 'Cancelada' ?>
                                </span>
                            </div>

                            <div class="prf-event-body">
                                <h3 class="prf-event-title">
                                    <a href="<?= route('evento', ['id' => $idEv]) ?>"><?= e($ins['nome_event']) ?></a>
                                </h3>

                                <ul class="prf-event-meta">
                                    <li><?= e(data_extenso((string) $ins['data_event'])) ?> às <?= e(substr((string) $ins['hora_event'], 0, 5)) ?></li>
                                    <li><?= e($localTxt ?: $fmtNome) ?> • <?= e($fmtNome) ?></li>
                                </ul>

                                <div class="prf-event-actions">
                                    <a href="<?= route('evento', ['id' => $idEv]) ?>" class="btn btn-solid prf-btn-sm">
                                        Ver evento
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- 3. Meus Favoritos -->
        <section class="prf-section" id="meus-favoritos" aria-labelledby="tituloFavoritos">
            <div class="prf-section-head">
                <div>
                    <h2 id="tituloFavoritos">Meus favoritos</h2>
                    <p class="prf-muted">Eventos salvos na sua conta e sincronizados com a galeria</p>
                </div>
                <span class="prf-badge-count"><?= count($favoritosBanco) ?></span>
            </div>

            <?php if (!$favoritosBanco): ?>
                <div class="prf-empty card">
                    <h3>Nenhum evento favoritado</h3>
                    <p>Clique no ícone de coração nos cards da galeria para salvar eventos aqui.</p>
                    <a href="<?= route('galeria') ?>" class="btn btn-outline">Ir para a galeria</a>
                </div>
            <?php else: ?>
                <div class="prf-grid">
                    <?php foreach ($favoritosBanco as $fav): ?>
                        <?php
                        $idEv     = (int) $fav['id_event'];
                        $fmtCod   = (string) ($fav['formato'] ?? 'presencial');
                        $fmtNome  = PRF_FORMATOS[$fmtCod] ?? ucfirst($fmtCod);
                        $localTxt = $fmtCod === 'online'
                            ? 'Online'
                            : trim(($fav['cidade'] ?? '') . (!empty($fav['estado']) ? ' - ' . $fav['estado'] : ''));
                        $capaUrl  = !empty($fav['imagem']) ? asset($fav['imagem']) : '';
                        ?>
                        <article class="prf-event-card">
                            <div class="prf-event-media">
                                <?php if ($capaUrl !== ''): ?>
                                    <img src="<?= e($capaUrl) ?>" alt="Capa de <?= e($fav['nome_event']) ?>" loading="lazy">
                                <?php else: ?>
                                    <div class="prf-event-fallback" aria-hidden="true">
                                        <?= e(mb_strtoupper(mb_substr($fav['nome_event'], 0, 2, 'UTF-8'), 'UTF-8')) ?>
                                    </div>
                                <?php endif; ?>

                                <span class="prf-format-pill"><?= e($fmtNome) ?></span>
                            </div>

                            <div class="prf-event-body">
                                <h3 class="prf-event-title">
                                    <a href="<?= route('evento', ['id' => $idEv]) ?>"><?= e($fav['nome_event']) ?></a>
                                </h3>

                                <ul class="prf-event-meta">
                                    <li><?= e(data_extenso((string) $fav['data_event'])) ?></li>
                                    <li><?= e($localTxt ?: $fmtNome) ?></li>
                                </ul>

                                <div class="prf-event-actions">
                                    <a href="<?= route('evento', ['id' => $idEv]) ?>" class="btn btn-solid prf-btn-sm">
                                        Ver detalhes
                                    </a>

                                    <form method="POST" action="<?= route('perfil') ?>" data-remove-fav-form="<?= $idEv ?>">
                                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_perfil']) ?>">
                                        <input type="hidden" name="acao" value="remover_favorito">
                                        <input type="hidden" name="id_event" value="<?= $idEv ?>">
                                        <button type="submit" class="btn btn-outline prf-btn-sm">Remover</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    </div>
</main>

<?php require ROOT_PATH . '/includes/layout/footer.php'; ?>
<script>
(function () {
    'use strict';
    const STORAGE_KEY = 'eventcop_favoritos_v1';

    // Toggle do formulário de edição
    const btnEditar = document.getElementById('btnToggleEditar');
    const painel = document.getElementById('painelEdicao');
    if (btnEditar && painel) {
        btnEditar.addEventListener('click', () => {
            const aberto = !painel.hidden;
            painel.hidden = aberto;
            btnEditar.setAttribute('aria-expanded', aberto ? 'false' : 'true');
            btnEditar.textContent = aberto ? 'Editar perfil' : 'Fechar edição';
        });
    }

    // Sincroniza favoritos entre localStorage (galeria) e o banco (perfil)
    const root = document.querySelector('[data-perfil-root]');
    if (!root) return;

    const apiUrl = root.getAttribute('data-fav-api') || '';
    let bancoIds = [];
    try {
        bancoIds = JSON.parse(root.getAttribute('data-fav-ids') || '[]').map(Number);
    } catch (e) {
        bancoIds = [];
    }

    let localIds = [];
    try {
        localIds = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]').map(Number).filter((n) => n > 0);
    } catch (e) {
        localIds = [];
    }

    // Se existem favoritos no localStorage que ainda não foram gravados no banco, sincroniza e recarrega
    const pendentes = localIds.filter((id) => !bancoIds.includes(id));
    if (pendentes.length > 0 && apiUrl) {
        fetch(apiUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ acao: 'sync', ids: localIds }),
        })
            .then((r) => r.json())
            .then((data) => {
                if (data && data.ok && Array.isArray(data.favoritos)) {
                    localStorage.setItem(STORAGE_KEY, JSON.stringify(data.favoritos));
                    window.location.reload();
                }
            })
            .catch(() => {});
    } else {
        // Mantém o localStorage da galeria alinhado com o estado oficial do banco
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(bancoIds));
        } catch (e) {}
    }

    // Ao remover um favorito pelo perfil, também remove imediatamente da chave localStorage da galeria
    document.querySelectorAll('[data-remove-fav-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            const idRemovido = Number(form.getAttribute('data-remove-fav-form'));
            try {
                const atuais = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]').map(Number);
                const filtrados = atuais.filter((id) => id !== idRemovido);
                localStorage.setItem(STORAGE_KEY, JSON.stringify(filtrados));
            } catch (e) {}
        });
    });
})();
</script>