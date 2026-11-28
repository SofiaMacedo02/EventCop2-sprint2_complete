<?php
/**
 * Autenticação SIMULADA (Sprint 2). Nenhuma senha é verificada.
 *
 * Na Sprint 3 estas funções passam a consultar o banco (password_verify etc.).
 * Mantenha as assinaturas para que as páginas não precisem mudar.
 *
 * Perfis: "participante" e "organizador".
 */

/** Usuário logado ou null. Chaves: id, nome, email, tipo, avatar. */
function usuario_logado(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function esta_logado(): bool
{
    return usuario_logado() !== null;
}

function eh_organizador(): bool
{
    return (usuario_logado()['tipo'] ?? '') === 'organizador';
}

function eh_participante(): bool
{
    return (usuario_logado()['tipo'] ?? '') === 'participante';
}

/**
 * Efetua login "de mentira". Retorna true sempre que e-mail e senha não estiverem vazios.
 * O organizador demo é a "Marina Oliveira" dos wireframes.
 */
function login_mock(string $tipo, string $email, string $senha): bool
{
    $email = trim($email);
    if ($email === '' || $senha === '') {
        return false;
    }
    $nomeBase = ucwords(str_replace(['.', '_', '-'], ' ', explode('@', $email)[0]));
    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id'     => $tipo === 'organizador' ? 1 : 100,
        'nome'   => $tipo === 'organizador' ? 'Marina Oliveira' : ($nomeBase ?: 'Participante'),
        'email'  => $email,
        'tipo'   => $tipo,
        'avatar' => 'img/imagem marina.png',
    ];
    return true;
}

/** Cadastro "de mentira": já deixa o usuário logado. */
function cadastrar_mock(string $tipo, array $dados): bool
{
    $nome  = trim((string) ($dados['nome'] ?? ''));
    $email = trim((string) ($dados['email'] ?? ''));
    if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id'     => $tipo === 'organizador' ? 1 : 100,
        'nome'   => $tipo === 'organizador' ? 'Marina Oliveira' : $nome,
        'email'  => $email,
        'tipo'   => $tipo,
        'avatar' => 'img/imagem marina.png',
    ];
    return true;
}

function logout_mock(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Bloqueia a página para quem não está logado (como participante OU organizador). */
function exigir_login(): void
{
    if (!esta_logado()) {
        flash('info', 'Faça login para continuar.');
        redirect_to('login');
    }
}

/** Bloqueia a página para quem não é organizador. */
function exigir_organizador(): void
{
    if (!eh_organizador()) {
        flash('info', 'Acesse com sua conta de organizador.');
        redirect_to('login_admin');
    }
}

/**
 * Cadastra uma conta real no banco de dados (participante -> usuarios, organizador -> organizadores).
 * Retorna ['ok' => bool, 'erro' => string, 'usuario' => ?array].
 */
function registrar_conta(PDO $pdo, string $tipo, array $dados): array
{
    $perfis = [
        'participante' => [
            'tabela'       => 'usuarios',
            'col_nome'     => 'nome_user',
            'col_email'    => 'email_user',
            'col_senha'    => 'senha_user',
            'col_telefone' => 'telefone_user',
        ],
        'organizador' => [
            'tabela'       => 'organizadores',
            'col_nome'     => 'nome_orga',
            'col_email'    => 'email_orga',
            'col_senha'    => 'senha_orga',
            'col_telefone' => 'telefone_orga',
        ],
    ];

    if (!isset($perfis[$tipo])) {
        return ['ok' => false, 'erro' => 'Tipo de cadastro inválido.', 'usuario' => null];
    }

    $nome     = trim((string) ($dados['nome'] ?? ''));
    $email    = trim((string) ($dados['email'] ?? ''));
    $telefone = trim((string) ($dados['telefone'] ?? ''));
    $senha    = (string) ($dados['senha'] ?? '');

    if ($nome === '' || $email === '' || $telefone === '' || $senha === '') {
        return ['ok' => false, 'erro' => 'Por favor, preencha todos os campos obrigatórios.', 'usuario' => null];
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'erro' => 'Por favor, informe um endereço de e-mail válido.', 'usuario' => null];
    }

    if (mb_strlen($nome, 'UTF-8') > 100) {
        return ['ok' => false, 'erro' => 'O nome informado excede o limite de 100 caracteres.', 'usuario' => null];
    }

    if (mb_strlen($email, 'UTF-8') > 100) {
        return ['ok' => false, 'erro' => 'O e-mail informado excede o limite de 100 caracteres.', 'usuario' => null];
    }

    if (mb_strlen($telefone, 'UTF-8') > 20) {
        return ['ok' => false, 'erro' => 'O telefone informado excede o limite de 20 caracteres.', 'usuario' => null];
    }

    $cfg = $perfis[$tipo];

    try {
        $sqlVerifica = sprintf(
            'SELECT 1 FROM %s WHERE %s = :email LIMIT 1',
            $cfg['tabela'],
            $cfg['col_email']
        );
        $stmtVerifica = $pdo->prepare($sqlVerifica);
        $stmtVerifica->execute([':email' => $email]);
        if ($stmtVerifica->fetchColumn() !== false) {
            return ['ok' => false, 'erro' => 'Este e-mail já está cadastrado.', 'usuario' => null];
        }

        $senhaHash = password_hash($senha, PASSWORD_DEFAULT);

        $sqlInsert = sprintf(
            'INSERT INTO %s (%s, %s, %s, %s) VALUES (:nome, :email, :senha, :telefone)',
            $cfg['tabela'],
            $cfg['col_nome'],
            $cfg['col_email'],
            $cfg['col_senha'],
            $cfg['col_telefone']
        );
        $stmtInsert = $pdo->prepare($sqlInsert);
        $executou   = $stmtInsert->execute([
            ':nome'     => $nome,
            ':email'    => $email,
            ':senha'    => $senhaHash,
            ':telefone' => $telefone,
        ]);

        $novoId = (int) $pdo->lastInsertId();
        if (!$executou || $stmtInsert->rowCount() !== 1 || $novoId <= 0) {
            return ['ok' => false, 'erro' => 'Não foi possível concluir o cadastro. Tente novamente.', 'usuario' => null];
        }

        return [
            'ok'      => true,
            'erro'    => '',
            'usuario' => [
                'id'     => $novoId,
                'nome'   => $nome,
                'email'  => $email,
                'tipo'   => $tipo,
                'avatar' => 'img/imagem marina.png',
            ],
        ];
    } catch (PDOException $e) {
        error_log('Erro no cadastro EventCop: ' . $e->getMessage());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        if ((string) $e->getCode() === '23000' || $driverCode === 1062) {
            return ['ok' => false, 'erro' => 'Este e-mail já está cadastrado.', 'usuario' => null];
        }
        return ['ok' => false, 'erro' => 'Não foi possível concluir o cadastro no momento. Tente novamente.', 'usuario' => null];
    }
}
