<?php
/**
 * Safari Alpha — api.php
 * Backend PHP: autenticação, exploradores e progresso
 * Requer PHP 7.4+ e MySQL/MariaDB
 */

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Pre-flight CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/* ====================================================
   CONFIGURAÇÃO DO BANCO DE DADOS
==================================================== */
define('DB_HOST', 'localhost');
define('DB_NAME', 'safari_alpha');
define('DB_USER', 'root');       // ← altere para seu usuário
define('DB_PASS', ''); // ← altere para sua senha

define('DB_CHARSET', 'utf8mb4');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST, DB_NAME, DB_CHARSET
    );
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    return $pdo;
}

/* ====================================================
   ADMINISTRAÇÃO
==================================================== */
// O hash da senha fica em config/admin.local.php, que não vai para o GitHub.
// Veja o modelo em config/admin.local.example.php.
function getHashAdmin(): string {
    $arquivo = __DIR__ . '/admin.local.php';
    return is_file($arquivo) ? (string)(require $arquivo) : '';
}

function iniciarSessao(): void {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
    session_start();
}

function exigirAdmin(): void {
    iniciarSessao();
    if (empty($_SESSION['admin'])) {
        http_response_code(401);
        echo json_encode(['erro' => 'Acesso restrito ao administrador']);
        exit;
    }
}

/* ====================================================
   SESSÃO DO EXPLORADOR
==================================================== */
// Guarda no servidor qual criança entrou com a senha dos bichinhos.
function entrarComoExplorador(int $id): void {
    iniciarSessao();
    session_regenerate_id(true);
    $_SESSION['explorador_id'] = $id;
}

// Cada criança só vê e salva o próprio progresso.
function exigirExplorador(int $id): void {
    iniciarSessao();
    if (($_SESSION['explorador_id'] ?? null) !== $id) {
        http_response_code(401);
        echo json_encode(['erro' => 'Entre com a senha dos bichinhos']);
        exit;
    }
}

/* ====================================================
   ROTEADOR
==================================================== */
$method = $_SERVER['REQUEST_METHOD'];
$action = '';

if ($method === 'GET') {
    $action = $_GET['action'] ?? '';
} elseif ($method === 'POST') {
    $input  = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $input['action'] ?? '';
}

try {
    switch ($action) {

        // ---------- GET: Lista todos os exploradores ----------
        case 'exploradores':
            echo json_encode(getExploradores());
            break;

        // ---------- GET: Progresso de um explorador ----------
        case 'progresso':
            $id = (int)($_GET['explorer_id'] ?? 0);
            if (!$id) throw new InvalidArgumentException('explorer_id obrigatório');
            exigirExplorador($id);
            echo json_encode(getProgresso($id));
            break;

        // ---------- POST: Login / validar senha ---------------
        case 'login':
            $id = (int)($input['explorer_id'] ?? 0);
            if (!$id) throw new InvalidArgumentException('explorer_id obrigatório');
            $senha = $input['senha'] ?? [];
            if (!is_array($senha) || !validarSenha($id, $senha)['ok']) {
                echo json_encode(['ok' => false]);
                break;
            }
            $login = registrarLogin($id);
            entrarComoExplorador($id);
            echo json_encode($login);
            break;

        // ---------- POST: Sair ---------------------------------
        case 'logout':
            iniciarSessao();
            unset($_SESSION['explorador_id']);
            echo json_encode(['ok' => true]);
            break;

        // ---------- POST: Salvar resultado de fase -----------
        case 'salvar_progresso':
            $id      = (int)($input['explorer_id'] ?? 0);
            $section = trim($input['section']      ?? '');
            $level   = (int)($input['level']       ?? 0);
            $stars   = min(3, max(0, (int)($input['estrelas'] ?? 0)));

            if (!$id || !$section || !$level) {
                throw new InvalidArgumentException('Parâmetros inválidos');
            }
            exigirExplorador($id);
            echo json_encode(salvarProgresso($id, $section, $level, $stars));
            break;

        // ---------- POST: Criar novo explorador ---------------
        case 'criar_explorador':
            $nome  = trim($input['nome']  ?? '');
            $emoji = trim($input['emoji'] ?? '👦');
            $senha = $input['senha']      ?? [];   // array de 3 emojis
            if (!$nome || count($senha) !== 3) {
                throw new InvalidArgumentException('nome e senha (3 bichinhos) obrigatórios');
            }
            $novo = criarExplorador($nome, $emoji, $senha);
            entrarComoExplorador($novo['id']);   // quem acabou de se cadastrar já entra no mapa
            echo json_encode($novo);
            break;

        // ---------- GET: Ranking geral -----------------------
        case 'ranking':
            echo json_encode(getRanking());
            break;

        // ---------- POST: Entrar na administração ----------
        case 'admin_login':
            iniciarSessao();
            $hash = getHashAdmin();
            if ($hash === '' || !password_verify((string)($input['senha'] ?? ''), $hash)) {
                http_response_code(401);
                echo json_encode(['erro' => 'Senha incorreta!']);
                break;
            }
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            echo json_encode(['ok' => true]);
            break;

        // ---------- POST: Sair da administração ----------
        case 'admin_logout':
            iniciarSessao();
            $_SESSION = [];
            session_destroy();
            echo json_encode(['ok' => true]);
            break;

        // ---------- POST: Deletar explorador ----------
case 'deletar_explorador':
    exigirAdmin();
    $id = (int)($input['explorer_id'] ?? 0);
    if (!$id) throw new InvalidArgumentException('explorer_id obrigatório');
    $db = getDB();
    // Remove progresso e logins primeiro (ON DELETE CASCADE já deve fazer, mas por garantia)
    $db->prepare('DELETE FROM progresso WHERE explorer_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM logins WHERE explorer_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM exploradores WHERE id = ?')->execute([$id]);
    echo json_encode(['ok' => true]);
    break;

// ---------- POST: Editar explorador ----------
case 'editar_explorador':
    exigirAdmin();
    $id    = (int)($input['explorer_id'] ?? 0);
    $nome  = trim($input['nome']  ?? '');
    $emoji = trim($input['emoji'] ?? '');
    if (!$id || !$nome || !$emoji) {
        throw new InvalidArgumentException('explorer_id, nome e emoji obrigatórios');
    }
    $db = getDB();
    $db->prepare('UPDATE exploradores SET nome = ?, emoji = ? WHERE id = ?')->execute([$nome, $emoji, $id]);
    echo json_encode(['ok' => true]);
    break;

// ---------- POST: Resetar progresso ----------
case 'resetar_progresso':
    exigirAdmin();
    $id = (int)($input['explorer_id'] ?? 0);
    if (!$id) throw new InvalidArgumentException('explorer_id obrigatório');
    $db = getDB();
    $db->prepare('DELETE FROM progresso WHERE explorer_id = ?')->execute([$id]);
    $db->prepare('UPDATE exploradores SET moedas = 0 WHERE id = ?')->execute([$id]);
    echo json_encode(['ok' => true]);
    break;

        default:
            http_response_code(404);
            echo json_encode(['erro' => "Ação '$action' não encontrada"]);
    }

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['erro' => 'Erro de banco de dados', 'detalhe' => $e->getMessage()]);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['erro' => $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['erro' => 'Erro interno', 'detalhe' => $e->getMessage()]);
}

/* ====================================================
   FUNÇÕES DE NEGÓCIO
==================================================== */

/**
 * Retorna todos os exploradores cadastrados
 */
function getExploradores(): array {
    $db   = getDB();
    $stmt = $db->query('SELECT id, nome, emoji, moedas, senha_json FROM exploradores ORDER BY id');
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        // A senha nunca sai do servidor. A página só precisa saber se ela existe.
        $senha = json_decode($row['senha_json'], true);
        $row['tem_senha'] = is_array($senha) && count($senha) === 3;
        unset($row['senha_json']);
    }
    unset($row);

    return ['exploradores' => $rows];
}

/**
 * Registra o login de um explorador
 * (chamado pelo action=login, depois de validarSenha)
 */
function registrarLogin(int $id): array {
    $db   = getDB();
    $stmt = $db->prepare('SELECT moedas FROM exploradores WHERE id = ?');
    $stmt->execute([$id]);
    $row  = $stmt->fetch();

    if (!$row) {
        throw new InvalidArgumentException('Explorador não encontrado');
    }

    // Registra sessão de login
    $db->prepare(
        'INSERT INTO logins (explorer_id, data_login) VALUES (?, NOW())'
    )->execute([$id]);

    return ['ok' => true, 'moedas' => (int)$row['moedas']];
}

/**
 * Valida a senha (3 emojis) de um explorador
 */
function validarSenha(int $id, array $tentativa): array {
    $db   = getDB();
    $stmt = $db->prepare('SELECT senha_json FROM exploradores WHERE id = ?');
    $stmt->execute([$id]);
    $row  = $stmt->fetch();

    if (!$row) throw new InvalidArgumentException('Explorador não encontrado');

    $correta = json_decode($row['senha_json'], true);
    $ok      = ($tentativa === $correta);

    return ['ok' => $ok];
}

/**
 * Cria um novo explorador
 */
function criarExplorador(string $nome, string $emoji, array $senha): array {
    $db   = getDB();
    $stmt = $db->prepare(
        'INSERT INTO exploradores (nome, emoji, senha_json, moedas, criado_em)
         VALUES (?, ?, ?, 0, NOW())'
    );
    $stmt->execute([$nome, $emoji, json_encode($senha)]);
    $novoId = (int)$db->lastInsertId();

    return ['ok' => true, 'id' => $novoId, 'nome' => $nome, 'emoji' => $emoji, 'moedas' => 0];
}

/**
 * Retorna o progresso completo de um explorador
 */
function getProgresso(int $id): array {
    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT secao, fase, estrelas, concluido_em
         FROM progresso
         WHERE explorer_id = ?
         ORDER BY secao, fase'
    );
    $stmt->execute([$id]);
    $fases = $stmt->fetchAll();

    $stmtMoedas = $db->prepare('SELECT moedas FROM exploradores WHERE id = ?');
    $stmtMoedas->execute([$id]);
    $moedas = (int)($stmtMoedas->fetchColumn() ?? 0);

    return [
        'explorer_id' => $id,
        'moedas'      => $moedas,
        'fases'       => $fases,
    ];
}

/**
 * Salva o resultado de uma fase (cria ou atualiza com melhor pontuação)
 */
function salvarProgresso(int $id, string $secao, int $fase, int $estrelas): array {
    $db = getDB();

    // Busca registro existente
    $stmt = $db->prepare(
        'SELECT id, estrelas FROM progresso WHERE explorer_id = ? AND secao = ? AND fase = ?'
    );
    $stmt->execute([$id, $secao, $fase]);
    $existente = $stmt->fetch();

    $moedasGanhas = 0;

    if ($existente) {
        // Atualiza apenas se a nova pontuação for melhor
        if ($estrelas > (int)$existente['estrelas']) {
            $db->prepare(
                'UPDATE progresso SET estrelas = ?, concluido_em = NOW() WHERE id = ?'
            )->execute([$estrelas, $existente['id']]);
            $moedasGanhas = $estrelas * 2; // bônus por melhoria
        }
    } else {
        // Insere novo registro
        $db->prepare(
            'INSERT INTO progresso (explorer_id, secao, fase, estrelas, concluido_em)
             VALUES (?, ?, ?, ?, NOW())'
        )->execute([$id, $secao, $fase, $estrelas]);
        $moedasGanhas = $estrelas * 5; // recompensa por completar pela 1ª vez
    }

    // Adiciona moedas ao explorador
    if ($moedasGanhas > 0) {
        $db->prepare(
            'UPDATE exploradores SET moedas = moedas + ? WHERE id = ?'
        )->execute([$moedasGanhas, $id]);
    }

    // Busca saldo atualizado
    $stmtMoedas = $db->prepare('SELECT moedas FROM exploradores WHERE id = ?');
    $stmtMoedas->execute([$id]);
    $totalMoedas = (int)$stmtMoedas->fetchColumn();

    return [
        'ok'           => true,
        'moedas_ganhas'=> $moedasGanhas,
        'moedas_total' => $totalMoedas,
    ];
}

/**
 * Ranking geral (top 10 por moedas)
 */
function getRanking(): array {
    $db   = getDB();
    $stmt = $db->query(
        'SELECT nome, emoji, moedas
         FROM exploradores
         ORDER BY moedas DESC
         LIMIT 10'
    );
    return ['ranking' => $stmt->fetchAll()];
}