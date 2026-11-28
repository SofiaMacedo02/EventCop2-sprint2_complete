<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect_to('login');
}

$perfis = [
    'participante' => [
        'tabela'       => 'usuarios',
        'col_id'       => 'id_user',
        'col_nome'     => 'nome_user',
        'col_email'    => 'email_user',
        'col_senha'    => 'senha_user',
        'rota_login'   => 'login',
        'rota_destino' => 'home',
    ],
    'organizador' => [
        'tabela'       => 'organizadores',
        'col_id'       => 'id_orga',
        'col_nome'     => 'nome_orga',
        'col_email'    => 'email_orga',
        'col_senha'    => 'senha_orga',
        'rota_login'   => 'login_admin',
        'rota_destino' => 'dashboard',
    ],
];

$tipo = trim((string) ($_POST['tipo'] ?? 'participante'));
if (!isset($perfis[$tipo])) {
    flash('erro', 'Tipo de acesso inválido.');
    redirect_to('login');
}

$cfg       = $perfis[$tipo];
$rotaLogin = $cfg['rota_login'];

$email = trim((string) ($_POST['email'] ?? ''));
$senha = (string) ($_POST['senha'] ?? '');

if ($email === '' || $senha === '') {
    $_SESSION['__login_email'] = $email;
    flash('erro', 'Por favor, preencha seu e-mail e senha para entrar.');
    redirect_to($rotaLogin);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['__login_email'] = $email;
    flash('erro', 'Por favor, informe um e-mail válido.');
    redirect_to($rotaLogin);
}

require_once ROOT_PATH . '/database/config.php';

try {
    $sql = sprintf(
        'SELECT %s AS id, %s AS nome, %s AS email, %s AS senha_hash FROM %s WHERE %s = :email LIMIT 1',
        $cfg['col_id'],
        $cfg['col_nome'],
        $cfg['col_email'],
        $cfg['col_senha'],
        $cfg['tabela'],
        $cfg['col_email']
    );

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':email' => $email]);
    $conta = $stmt->fetch();
} catch (PDOException $e) {
    error_log('Erro na autenticação EventCop: ' . $e->getMessage());
    $_SESSION['__login_email'] = $email;
    flash('erro', 'Não foi possível concluir o login no momento. Tente novamente.');
    redirect_to($rotaLogin);
}

if (!$conta || !password_verify($senha, (string) $conta['senha_hash'])) {
    $_SESSION['__login_email'] = $email;
    flash('erro', 'E-mail ou senha inválidos.');
    redirect_to($rotaLogin);
}

session_regenerate_id(true);
unset($_SESSION['__login_email']);

$_SESSION['usuario'] = [
    'id'     => (int) $conta['id'],
    'nome'   => (string) $conta['nome'],
    'email'  => (string) $conta['email'],
    'tipo'   => $tipo,
    'avatar' => 'img/imagem marina.png',
];

if ($tipo === 'organizador') {
    $primeiroNome = explode(' ', (string) $conta['nome'])[0];
    flash('ok', 'Bem-vindo(a) ao painel do organizador, ' . $primeiroNome . '!');
}

redirect_to($cfg['rota_destino']);
