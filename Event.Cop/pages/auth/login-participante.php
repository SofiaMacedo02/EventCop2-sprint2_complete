<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

$erro          = '';
$sucesso       = '';
$emailAnterior = (string) ($_SESSION['__login_email'] ?? '');
unset($_SESSION['__login_email']);

if (isset($_GET['cadastro']) && $_GET['cadastro'] === 'sucesso') {
    $sucesso = 'Cadastro realizado com sucesso! Faça login para continuar.';
}

$flashes   = flash_consumir();
$pageTitle = 'Login de Participante | EventCop';
$pageCss   = ['pages/flow.css'];
$menuAtivo = 'home';

// Se veio de um evento (ex.: evento.php?id=3), volta direto para ele
$eventoRetorno = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$eventoRetorno && !empty($_SESSION['redirect_after_login'])) {
    $urlDestino = $_SESSION['redirect_after_login'];
    unset($_SESSION['redirect_after_login']);
    header('Location: ' . $urlDestino);
    exit;
}
if ($eventoRetorno) {
    unset($_SESSION['redirect_after_login']);
    redirect_to('evento', ['id' => $eventoRetorno]);
}

redirect_to('galeria'); // ou rota padrão já existente no seu arquivo

require ROOT_PATH . '/includes/layout/head.php';
require ROOT_PATH . '/includes/layout/header.php';
?>
<main>
    <section class="banner">
        <div class="banner-texto">
            <h1>Você está em boas mãos</h1>
            <p>“A EventCop tornou a organização do nosso evento muito mais simples.
               Conseguimos centralizar as inscrições, acompanhar os participantes e disponibilizar todas as informações em um só lugar.”
            </p>
        </div>
    </section>

    <div class="form-wizard">
        <section class="cadastro_organizador active">
            <h1>Bem-vindo de Volta!</h1>
            <p>Preencha os campos abaixo para realizar o seu acesso como participante:</p>

            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= $f['tipo'] === 'ok' ? 'ok' : ($f['tipo'] === 'erro' ? 'erro' : 'info') ?>">
                    <?= e($f['msg']) ?>
                </div>
            <?php endforeach; ?>

            <?php if ($erro !== ''): ?>
                <div class="alert alert-erro"><?= e($erro) ?></div>
            <?php endif; ?>

            <?php if ($sucesso !== ''): ?>
                <div class="alert alert-ok"><?= e($sucesso) ?></div>
            <?php endif; ?>

            <form class="formulario_organizador" action="<?= route('auth') ?>" method="POST">
                <input type="hidden" name="tipo" value="participante">
                <label for="email">Seu e-mail:</label>
                <input type="email" id="email" name="email" value="<?= e($emailAnterior) ?>" placeholder="seuemail@exemplo.com" required>

                <label for="senha">Sua senha de acesso:</label>
                <input type="password" id="senha" name="senha" placeholder="••••••••" required>

                <div class="botoes">
                    <button type="submit" class="btn_cadastrar">Entrar</button>
                </div>

                <p class="text-muted">Não possui conta? <a href="<?= route('cadastro') ?>">Cadastre-se</a></p>
                <p class="text-muted">É organizador? <a href="<?= route('login_admin') ?>">Login de Organizador</a></p>
            </form>
        </section>
    </div>
</main>
<?php require ROOT_PATH . '/includes/layout/footer.php'; ?>
