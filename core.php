<?php
// =====================================================================
// TEACHER EBD — núcleo do servidor (usado por api.php e mcp.php)
// - Contas de professores (cadastro com código de convite ou teste grátis sem convite, login)
// - Sala dos Professores (posts, comentários, curtidas, aulas compartilhadas)
// - Ponte com a IA (a chave fica SÓ aqui no servidor, em config.php)
// Os dados ficam num arquivo SQLite na pasta /dados (bloqueada para a web).
// =====================================================================

@set_time_limit(300);
date_default_timezone_set('America/Sao_Paulo');

// Pasta privada (fora do site): guarda config.php e a pasta dados.
// Procura primeiro uma pasta irmã de public_html (mais seguro e não é apagada nas atualizações).
function pastaPrivada() {
    foreach (['/../Guardar', '/../guardar', '/../privado'] as $p) {
        if (is_file(__DIR__ . $p . '/config.php')) return realpath(__DIR__ . $p);
    }
    return __DIR__;
}
define('PRIVADO', pastaPrivada());
if (!is_file(PRIVADO . '/config.php')) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(500);
    echo json_encode(['error' => 'Arquivo config.php não encontrado. Ele deve ficar na pasta Guardar (ao lado de public_html).'], JSON_UNESCAPED_UNICODE);
    exit;
}
$config = require PRIVADO . '/config.php';

function responder($status, $dados) {
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}
class ApiErro extends Exception {
    public $status;
    function __construct($status, $msg) { parent::__construct($msg); $this->status = $status; }
}
function erro($status, $msg) { throw new ApiErro($status, $msg); }
require_once __DIR__ . '/seguranca.php';
require_once __DIR__ . '/ia.php';
require_once __DIR__ . '/teste.php';
require_once __DIR__ . '/turmas.php';
require_once __DIR__ . '/quiz.php';
function agora() { return gmdate('Y-m-d\TH:i:s\Z'); }
function txt($v, $max) {
    $v = is_string($v) ? trim($v) : '';
    return mb_substr($v, 0, $max);
}

// ---------------------------------------------------------------------
// Banco de dados (SQLite)
// ---------------------------------------------------------------------
function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pasta = PRIVADO . '/dados';
    if (!is_dir($pasta)) @mkdir($pasta, 0755, true);
    if (!file_exists($pasta . '/.htaccess')) {
        @file_put_contents($pasta . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        erro(500, 'O servidor não tem SQLite ativado. Avise o responsável pelo app.');
    }
    $pdo = new PDO('sqlite:' . $pasta . '/teacher.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
    $pdo->exec("
      CREATE TABLE IF NOT EXISTS usuarios(
        id INTEGER PRIMARY KEY AUTOINCREMENT, nome TEXT NOT NULL, email TEXT NOT NULL UNIQUE,
        igreja TEXT, senha_hash TEXT NOT NULL, admin INTEGER DEFAULT 0, ativo INTEGER DEFAULT 1, criado TEXT);
      CREATE TABLE IF NOT EXISTS sessoes(
        token_hash TEXT PRIMARY KEY, usuario_id INTEGER NOT NULL, expira INTEGER NOT NULL);
      CREATE TABLE IF NOT EXISTS posts(
        id INTEGER PRIMARY KEY AUTOINCREMENT, usuario_id INTEGER NOT NULL, licao TEXT, tipo TEXT,
        titulo TEXT, texto TEXT, aula TEXT, criado TEXT);
      CREATE TABLE IF NOT EXISTS comentarios(
        id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER NOT NULL, usuario_id INTEGER NOT NULL,
        texto TEXT, criado TEXT);
      CREATE TABLE IF NOT EXISTS curtidas(
        post_id INTEGER NOT NULL, usuario_id INTEGER NOT NULL, PRIMARY KEY(post_id, usuario_id));
      CREATE TABLE IF NOT EXISTS uso(
        dia TEXT NOT NULL, usuario_id INTEGER NOT NULL, n INTEGER DEFAULT 0, PRIMARY KEY(dia, usuario_id));
      CREATE TABLE IF NOT EXISTS aulas(
        id INTEGER PRIMARY KEY AUTOINCREMENT, usuario_id INTEGER NOT NULL, titulo TEXT, dados TEXT,
        criado TEXT, atualizado TEXT);
      CREATE TABLE IF NOT EXISTS api_chaves(
        id INTEGER PRIMARY KEY AUTOINCREMENT, usuario_id INTEGER NOT NULL, nome TEXT, nivel TEXT NOT NULL,
        token_hash TEXT NOT NULL UNIQUE, prefixo TEXT, criado TEXT, ultimo_uso TEXT, revogada INTEGER DEFAULT 0);
      CREATE INDEX IF NOT EXISTS idx_aulas_usuario ON aulas(usuario_id, id DESC);
      CREATE INDEX IF NOT EXISTS idx_posts_criado ON posts(id DESC);
      CREATE INDEX IF NOT EXISTS idx_com_post ON comentarios(post_id);
    ");
    migrarBanco($pdo);
    testeMigrar($pdo);
    turmaMigrar($pdo);
    return $pdo;
}

function publicoUsuario($u) {
    return ['id' => (int)$u['id'], 'nome' => $u['nome'], 'email' => $u['email'],
            'igreja' => $u['igreja'], 'admin' => (bool)$u['admin'], 'aceite' => !empty($u['aceite_termos']),
            'avulso' => ehAvulso($u), 'teste' => testeResumo($u)];
}

function criarSessao($uid) {
    $token = bin2hex(random_bytes(32));
    $st = db()->prepare('INSERT INTO sessoes(token_hash, usuario_id, expira) VALUES(?,?,?)');
    $st->execute([hash('sha256', $token), $uid, time() + 60 * 60 * 24 * 30]);
    db()->prepare('DELETE FROM sessoes WHERE expira < ?')->execute([time()]);
    return $token;
}

function usuarioAtual($obrigatorio = true) {
    if (!empty($GLOBALS['CTX_USUARIO'])) return $GLOBALS['CTX_USUARIO'];
    $token = $_SERVER['HTTP_X_TOKEN'] ?? '';
    if ($token !== '') {
        $st = db()->prepare('SELECT u.* FROM sessoes s JOIN usuarios u ON u.id = s.usuario_id
                             WHERE s.token_hash = ? AND s.expira > ?');
        $st->execute([hash('sha256', $token), time()]);
        $u = $st->fetch();
        if ($u && (int)$u['ativo'] === 1) return $u;
    }
    if ($obrigatorio) erro(401, 'Faça login para continuar.');
    return null;
}

function exigirAdmin($u) { if (!(int)$u['admin']) erro(403, 'Somente o administrador pode fazer isso.'); }

function codigosConvite($config) {
    $c = $config['convites'] ?? ($config['senhas'] ?? []);
    return array_values(array_filter((array)$c, fn($x) => is_string($x) && $x !== '' && strpos($x, 'TROQUE') === false));
}

// ---------------------------------------------------------------------
// Ações
// ---------------------------------------------------------------------

// ---------------------------------------------------------------------
// Chaves de API (níveis: leitura < escrita < admin)
// ---------------------------------------------------------------------
const NIVEIS = ['leitura' => 1, 'escrita' => 2, 'admin' => 3];
// Nível mínimo para cada ação quando o acesso é por chave de API.
// Ações fora desta lista não podem ser usadas por chave (só pelo app, com login).
const NIVEL_ACAO = [
    'eu' => 'leitura', 'posts' => 'leitura', 'comentarios' => 'leitura', 'post_aula' => 'leitura',
    'aulas_minhas' => 'leitura', 'aula_abrir' => 'leitura',
    'post_criar' => 'escrita', 'comentar' => 'escrita', 'curtir' => 'escrita', 'post_apagar' => 'escrita',
    'comentario_apagar' => 'escrita', 'aula_salvar' => 'escrita', 'aula_apagar' => 'escrita',
    'admin_usuarios' => 'admin', 'admin_alterar' => 'admin', 'admin_nova_senha' => 'admin',
];

function chaveDaRequisicao() {
    if (!empty($GLOBALS['CHAVE_API'])) return $GLOBALS['CHAVE_API'];
    $k = $_SERVER['HTTP_X_API_KEY'] ?? '';
    if ($k === '') {
        $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (stripos($auth, 'Bearer ') === 0) $k = trim(substr($auth, 7));
    }
    return $k;
}

// Se a requisição traz uma chave de API, identifica o usuário e o nível. Retorna o nível ou null.
function autenticarChave() {
    $k = chaveDaRequisicao();
    if ($k === '' || strpos($k, 'tebd_') !== 0) return null;
    $st = db()->prepare('SELECT c.id AS chave_id, c.nivel, u.* FROM api_chaves c JOIN usuarios u ON u.id = c.usuario_id
                         WHERE c.token_hash = ? AND c.revogada = 0');
    $st->execute([hash('sha256', $k)]);
    $r = $st->fetch();
    if (!$r || (int)$r['ativo'] !== 1) erro(401, 'Chave de API inválida ou revogada.');
    $nivel = $r['nivel'];
    if ($nivel === 'admin' && !(int)$r['admin']) $nivel = 'escrita';   // dono deixou de ser admin
    db()->prepare('UPDATE api_chaves SET ultimo_uso = ? WHERE id = ?')->execute([agora(), $r['chave_id']]);
    $GLOBALS['CTX_USUARIO'] = $r;
    $GLOBALS['NIVEL_CHAVE'] = $nivel;
    return $nivel;
}

function exigirNivelChave($acao) {
    $nivel = $GLOBALS['NIVEL_CHAVE'] ?? null;
    if ($nivel === null) return;  // acesso normal pelo app (login)
    $precisa = NIVEL_ACAO[$acao] ?? null;
    if ($precisa === null) erro(403, 'Esta ação não está disponível por chave de API.');
    if (NIVEIS[$nivel] < NIVEIS[$precisa]) erro(403, "Esta chave é de nível \"$nivel\". A ação exige nível \"$precisa\".");
}


// ---------------------------------------------------------------------
// Ações
// ---------------------------------------------------------------------
function executar($acao, $in) {
    global $config;
    if (autenticarChave() !== null) exigirNivelChave($acao);

switch ($acao) {

// ----- Contas -----
case 'cadastrar': {
    $nome = txt($in['nome'] ?? '', 80);
    $email = mb_strtolower(txt($in['email'] ?? '', 120));
    $igreja = txt($in['igreja'] ?? '', 80);
    $senha = is_string($in['senha'] ?? null) ? $in['senha'] : '';
    $convite = is_string($in['convite'] ?? null) ? trim($in['convite']) : '';
    $ip = 'ip:' . ipCliente(); $lim = limitesTentativa();

    if ($convite === '') {   // sem convite: professor avulso com teste grátis (se o cadastro aberto estiver ligado)
        exigirPoucasTentativas([[$ip, $lim['por_ip']]]);
        return cadastrarAvulso($in);
    }
    exigirPoucasTentativas([['convite:' . ipCliente(), $lim['convite']], [$ip, $lim['por_ip']]]);
    $cv = conferirConvite($config, $convite);
    if (!$cv['ok']) {
        registrarTentativa('convite:' . ipCliente()); registrarTentativa($ip);
        sleep(1); erro(403, 'Código de convite inválido. Peça o código ao responsável.');
    }
    if (mb_strlen($nome) < 2) erro(400, 'Digite seu nome.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) erro(400, 'E-mail inválido.');
    if (strlen($senha) < 8) erro(400, 'A senha precisa ter pelo menos 8 caracteres.');
    if (empty($in['aceite'])) erro(400, 'Para criar a conta, leia e aceite a Política de Privacidade e os Termos de Uso.');
    if ($cv['igreja']) $igreja = $cv['igreja'];   // convite da igreja define a igreja

    $hash = password_hash($senha, PASSWORD_DEFAULT);   // calcula sempre (mesmo tempo de resposta)
    $existe = db()->prepare('SELECT id FROM usuarios WHERE email = ?');
    $existe->execute([$email]);
    $aprovar = precisaAprovacao($config);
    $neutra = ['pendente' => true, 'mensagem' => 'Cadastro recebido. Assim que o responsável aprovar, você poderá entrar com seu e-mail e senha. Se você já tinha conta, use "Entrar".'];
    if ($existe->fetch()) {
        if ($aprovar) return $neutra;   // não revela se o e-mail já tem conta
        erro(400, 'Não foi possível criar a conta com estes dados. Se você já tem conta, use "Entrar".');
    }
    // Ninguém vira administrador sozinho: só os e-mails da lista 'admins' do config.php.
    $admin = emailEhAdminConfig($config, $email) ? 1 : 0;
    $ativo = ($aprovar && !$admin) ? 2 : 1;   // 2 = aguardando aprovação
    $st = db()->prepare('INSERT INTO usuarios(nome, email, igreja, senha_hash, admin, ativo, criado, aceite_termos, aceite_versao) VALUES(?,?,?,?,?,?,?,?,?)');
    $st->execute([$nome, $email, $igreja, $hash, $admin, $ativo, agora(), agora(), VERSAO_TERMOS]);
    $uid = (int)db()->lastInsertId();
    if ($ativo === 2) return $neutra;
    $u = db()->query('SELECT * FROM usuarios WHERE id = ' . $uid)->fetch();
    return ['token' => criarSessao($uid), 'usuario' => publicoUsuario($u)];
}

case 'entrar': {
    $email = mb_strtolower(txt($in['email'] ?? '', 120));
    $senha = is_string($in['senha'] ?? null) ? $in['senha'] : '';
    $lim = limitesTentativa();
    $kEmail = 'email:' . $email; $kIp = 'ip:' . ipCliente();
    exigirPoucasTentativas([[$kEmail, $lim['por_email']], [$kIp, $lim['por_ip']]]);
    $st = db()->prepare('SELECT * FROM usuarios WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if (!$u || !password_verify($senha, $u['senha_hash'])) {
        registrarTentativa($kEmail); registrarTentativa($kIp);
        sleep(1); erro(401, 'E-mail ou senha incorretos.');
    }
    limparTentativas($kEmail);
    if ((int)$u['ativo'] === 2) erro(403, 'Sua conta está aguardando a aprovação do responsável.');
    if ((int)$u['ativo'] !== 1) erro(403, 'Sua conta está bloqueada. Fale com o responsável.');
    if (!(int)$u['admin'] && !ehAvulso($u) && emailEhAdminConfig($config, $u['email'])) {
        db()->prepare('UPDATE usuarios SET admin = 1 WHERE id = ?')->execute([$u['id']]);
        $u['admin'] = 1;
    }
    return ['token' => criarSessao((int)$u['id']), 'usuario' => publicoUsuario($u)];
}

case 'cadastro_info': {   // público: a tela de cadastro sabe se o convite é obrigatório
    $T = testeConfig();
    return ['aberto' => $T['aberto'], 'aulas_gratis' => $T['aulas']];
}

case 'eu': {
    $u = usuarioAtual();
    return ['usuario' => publicoUsuario($u)];
}

case 'sair': {
    $token = $_SERVER['HTTP_X_TOKEN'] ?? '';
    if ($token) db()->prepare('DELETE FROM sessoes WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    return ['ok' => true];
}

case 'trocar_senha': {
    $u = usuarioAtual();
    $atual = is_string($in['atual'] ?? null) ? $in['atual'] : '';
    $nova = is_string($in['nova'] ?? null) ? $in['nova'] : '';
    if (!password_verify($atual, $u['senha_hash'])) erro(401, 'Senha atual incorreta.');
    if (strlen($nova) < 8) erro(400, 'A nova senha precisa ter pelo menos 8 caracteres.');
    db()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash($nova, PASSWORD_DEFAULT), $u['id']]);
    // sai dos outros aparelhos (mantém só esta sessão)
    db()->prepare('DELETE FROM sessoes WHERE usuario_id = ? AND token_hash <> ?')->execute([$u['id'], hash('sha256', $_SERVER['HTTP_X_TOKEN'] ?? '')]);
    return ['ok' => true];
}

// ----- Sala dos Professores -----
case 'posts': {
    $u = usuarioAtual();
    exigirIgreja($u);
    $busca = txt($in['busca'] ?? '', 80);
    $tipo = txt($in['tipo'] ?? '', 20);
    $antes = (int)($in['antes'] ?? 0);
    $where = []; $p = [':eu' => $u['id']];
    if ($busca !== '') { $where[] = '(p.licao LIKE :b OR p.titulo LIKE :b OR p.texto LIKE :b OR u.nome LIKE :b)'; $p[':b'] = '%' . $busca . '%'; }
    if ($tipo !== '') { $where[] = 'p.tipo = :t'; $p[':t'] = $tipo; }
    if ($antes > 0) { $where[] = 'p.id < :a'; $p[':a'] = $antes; }
    $sql = 'SELECT p.id, p.usuario_id, p.licao, p.tipo, p.titulo, p.texto, p.criado,
              (p.aula IS NOT NULL AND p.aula <> \'\') AS tem_aula,
              u.nome AS autor, u.igreja AS igreja,
              (SELECT COUNT(*) FROM curtidas c WHERE c.post_id = p.id) AS curtidas,
              (SELECT COUNT(*) FROM curtidas c WHERE c.post_id = p.id AND c.usuario_id = :eu) AS eu_curti,
              (SELECT COUNT(*) FROM comentarios m WHERE m.post_id = p.id) AS comentarios
            FROM posts p JOIN usuarios u ON u.id = p.usuario_id'
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . ' ORDER BY p.id DESC LIMIT 20';
    $st = db()->prepare($sql);
    $st->execute($p);
    $lista = [];
    foreach ($st->fetchAll() as $r) {
        $r['id'] = (int)$r['id'];
        $r['tem_aula'] = (bool)$r['tem_aula'];
        $r['curtidas'] = (int)$r['curtidas'];
        $r['eu_curti'] = (bool)$r['eu_curti'];
        $r['comentarios'] = (int)$r['comentarios'];
        $r['pode_apagar'] = ((int)$r['usuario_id'] === (int)$u['id']) || (bool)$u['admin'];
        unset($r['usuario_id']);
        $lista[] = $r;
    }
    return ['posts' => $lista];
}

case 'post_criar': {
    $u = usuarioAtual();
    exigirIgreja($u);
    $tipos = ['ideia', 'duvida', 'experiencia', 'aula'];
    $tipo = in_array($in['tipo'] ?? '', $tipos, true) ? $in['tipo'] : 'ideia';
    $licao = txt($in['licao'] ?? '', 100);
    $titulo = txt($in['titulo'] ?? '', 160);
    $texto = txt($in['texto'] ?? '', 8000);
    if ($titulo === '' && $texto === '') erro(400, 'Escreva um título ou um texto.');
    $aula = null;
    if (isset($in['aula']) && is_array($in['aula'])) {
        unset($in['aula']['T']);   // o texto da revista nunca vai para a Sala
        $aula = json_encode($in['aula'], JSON_UNESCAPED_UNICODE);
        if (strlen($aula) > 600000) erro(400, 'A aula é grande demais para compartilhar.');
    }
    $hoje = db()->prepare("SELECT COUNT(*) FROM posts WHERE usuario_id = ? AND criado >= ?");
    $hoje->execute([$u['id'], gmdate('Y-m-d\TH:i:s\Z', strtotime('today'))]);   // meia-noite de Brasília
    if ((int)$hoje->fetchColumn() >= 40) erro(429, 'Limite de publicações de hoje atingido.');
    $st = db()->prepare('INSERT INTO posts(usuario_id, licao, tipo, titulo, texto, aula, criado) VALUES(?,?,?,?,?,?,?)');
    $st->execute([$u['id'], $licao, $tipo, $titulo, $texto, $aula, agora()]);
    return ['id' => (int)db()->lastInsertId()];
}

case 'post_aula': {
    exigirIgreja(usuarioAtual());
    $st = db()->prepare('SELECT aula FROM posts WHERE id = ?');
    $st->execute([(int)($in['id'] ?? 0)]);
    $a = $st->fetchColumn();
    if (!$a) erro(404, 'Aula não encontrada.');
    return ['aula' => json_decode($a, true)];
}

case 'post_apagar': {
    $u = usuarioAtual();
    exigirIgreja($u);
    $id = (int)($in['id'] ?? 0);
    $st = db()->prepare('SELECT usuario_id FROM posts WHERE id = ?');
    $st->execute([$id]);
    $dono = $st->fetchColumn();
    if ($dono === false) erro(404, 'Publicação não encontrada.');
    if ((int)$dono !== (int)$u['id'] && !(int)$u['admin']) erro(403, 'Você só pode apagar suas publicações.');
    db()->prepare('DELETE FROM comentarios WHERE post_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM curtidas WHERE post_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM posts WHERE id = ?')->execute([$id]);
    return ['ok' => true];
}

case 'curtir': {
    $u = usuarioAtual();
    exigirIgreja($u);
    $id = (int)($in['id'] ?? 0);
    $st = db()->prepare('SELECT 1 FROM curtidas WHERE post_id = ? AND usuario_id = ?');
    $st->execute([$id, $u['id']]);
    if ($st->fetch()) db()->prepare('DELETE FROM curtidas WHERE post_id = ? AND usuario_id = ?')->execute([$id, $u['id']]);
    else db()->prepare('INSERT OR IGNORE INTO curtidas(post_id, usuario_id) VALUES(?,?)')->execute([$id, $u['id']]);
    $n = db()->prepare('SELECT COUNT(*) FROM curtidas WHERE post_id = ?');
    $n->execute([$id]);
    return ['curtidas' => (int)$n->fetchColumn()];
}

case 'comentarios': {
    $u = usuarioAtual();
    exigirIgreja($u);
    $st = db()->prepare('SELECT m.id, m.usuario_id, m.texto, m.criado, u.nome AS autor, u.igreja
                         FROM comentarios m JOIN usuarios u ON u.id = m.usuario_id
                         WHERE m.post_id = ? ORDER BY m.id ASC LIMIT 200');
    $st->execute([(int)($in['post_id'] ?? 0)]);
    $lista = [];
    foreach ($st->fetchAll() as $r) {
        $r['id'] = (int)$r['id'];
        $r['pode_apagar'] = ((int)$r['usuario_id'] === (int)$u['id']) || (bool)$u['admin'];
        unset($r['usuario_id']);
        $lista[] = $r;
    }
    return ['comentarios' => $lista];
}

case 'comentar': {
    $u = usuarioAtual();
    exigirIgreja($u);
    $pid = (int)($in['post_id'] ?? 0);
    $texto = txt($in['texto'] ?? '', 3000);
    if ($texto === '') erro(400, 'Escreva o comentário.');
    $ex = db()->prepare('SELECT 1 FROM posts WHERE id = ?');
    $ex->execute([$pid]);
    if (!$ex->fetch()) erro(404, 'Publicação não encontrada.');
    db()->prepare('INSERT INTO comentarios(post_id, usuario_id, texto, criado) VALUES(?,?,?,?)')
        ->execute([$pid, $u['id'], $texto, agora()]);
    return ['ok' => true];
}

case 'comentario_apagar': {
    $u = usuarioAtual();
    exigirIgreja($u);
    $id = (int)($in['id'] ?? 0);
    $st = db()->prepare('SELECT usuario_id FROM comentarios WHERE id = ?');
    $st->execute([$id]);
    $dono = $st->fetchColumn();
    if ($dono === false) erro(404, 'Comentário não encontrado.');
    if ((int)$dono !== (int)$u['id'] && !(int)$u['admin']) erro(403, 'Você só pode apagar seus comentários.');
    db()->prepare('DELETE FROM comentarios WHERE id = ?')->execute([$id]);
    return ['ok' => true];
}

// ----- Minhas aulas -----
case 'aula_salvar': {
    $u = usuarioAtual();
    $id = (int)($in['id'] ?? 0);
    $titulo = txt($in['titulo'] ?? '', 160);
    if (!isset($in['aula']) || !is_array($in['aula'])) erro(400, 'Nada para salvar.');
    $aulaIn = $in['aula'];
    // anotações sempre como objeto {aba: texto} (lista vazia virava [] e as anotações sumiam)
    $aulaIn['N'] = (object)(is_array($aulaIn['N'] ?? null) ? $aulaIn['N'] : []);
    $dados = json_encode($aulaIn, JSON_UNESCAPED_UNICODE);
    if (strlen($dados) > 800000) erro(400, 'A aula é grande demais para salvar.');
    if ($id > 0) {
        $st = db()->prepare('UPDATE aulas SET titulo = ?, dados = ?, atualizado = ? WHERE id = ? AND usuario_id = ?');
        $st->execute([$titulo, $dados, agora(), $id, $u['id']]);
        if ($st->rowCount() > 0) return ['id' => $id];
    }
    $n = db()->prepare('SELECT COUNT(*) FROM aulas WHERE usuario_id = ?');
    $n->execute([$u['id']]);
    if ((int)$n->fetchColumn() >= 300) erro(400, 'Você já tem muitas aulas salvas. Apague algumas antigas.');
    db()->prepare('INSERT INTO aulas(usuario_id, titulo, dados, criado, atualizado) VALUES(?,?,?,?,?)')
        ->execute([$u['id'], $titulo, $dados, agora(), agora()]);
    return ['id' => (int)db()->lastInsertId()];
}

case 'aulas_minhas': {
    $u = usuarioAtual();
    $st = db()->prepare('SELECT id, titulo, criado, atualizado FROM aulas WHERE usuario_id = ? ORDER BY atualizado DESC LIMIT 200');
    $st->execute([$u['id']]);
    $lista = array_map(function ($r) { $r['id'] = (int)$r['id']; return $r; }, $st->fetchAll());
    return ['aulas' => $lista];
}

case 'aula_abrir': {
    $u = usuarioAtual();
    $st = db()->prepare('SELECT id, titulo, dados FROM aulas WHERE id = ? AND usuario_id = ?');
    $st->execute([(int)($in['id'] ?? 0), $u['id']]);
    $r = $st->fetch();
    if (!$r) erro(404, 'Aula não encontrada.');
    return ['id' => (int)$r['id'], 'titulo' => $r['titulo'], 'aula' => json_decode($r['dados'], true)];
}

case 'aula_apagar': {
    $u = usuarioAtual();
    db()->prepare('DELETE FROM aulas WHERE id = ? AND usuario_id = ?')->execute([(int)($in['id'] ?? 0), $u['id']]);
    return ['ok' => true];
}

// ----- Administração -----
case 'admin_usuarios': {
    $u = usuarioAtual(); exigirAdmin($u);
    $hoje = date('Y-m-d');
    $st = db()->prepare('SELECT u.id, u.nome, u.email, u.igreja, u.admin, u.ativo, u.criado, u.aceite_termos, COALESCE(u.avulso,0) AS avulso,
        (SELECT COUNT(*) FROM teste_aulas t WHERE t.usuario_id = u.id AND (t.pendentes + t.sucessos) > 0) AS aulas_gratis,
        (SELECT COUNT(*) FROM posts p WHERE p.usuario_id = u.id) AS posts,
        (SELECT COALESCE(SUM(n),0) FROM uso s WHERE s.usuario_id = u.id) AS pedidos_total,
        (SELECT COALESCE(SUM(n),0) FROM uso s WHERE s.usuario_id = u.id AND s.dia = ?) AS pedidos_hoje
        FROM usuarios u ORDER BY u.id ASC');
    $st->execute([$hoje]);
    $lista = array_map(function ($r) {
        foreach (['id','admin','ativo','posts','pedidos_total','pedidos_hoje','avulso','aulas_gratis'] as $k) $r[$k] = (int)$r[$k];
        return $r;
    }, $st->fetchAll());
    $T = testeConfig();
    return ['usuarios' => $lista, 'uso_ia' => iaResumoUso(),
            'teste' => ['aberto' => $T['aberto'], 'aulas' => $T['aulas'], 'teto_dia' => $T['teto_dia']]];
}

case 'admin_alterar': {
    $u = usuarioAtual(); exigirAdmin($u);
    $id = (int)($in['id'] ?? 0);
    if ($id === (int)$u['id']) erro(400, 'Você não pode alterar a sua própria conta aqui.');
    if (isset($in['ativo'])) {
        db()->prepare('UPDATE usuarios SET ativo = ? WHERE id = ?')->execute([$in['ativo'] ? 1 : 0, $id]);   // aprovar = ativar
        if (!$in['ativo']) db()->prepare('DELETE FROM sessoes WHERE usuario_id = ?')->execute([$id]);
    }
    if (!empty($in['admin'])) {   // professor avulso (teste grátis) nunca vira administrador
        $av = db()->prepare('SELECT COALESCE(avulso,0) FROM usuarios WHERE id = ?'); $av->execute([$id]);
        if ((int)$av->fetchColumn() === 1) erro(400, 'Professor do teste grátis (sem igreja) não pode ser administrador.');
    }
    if (isset($in['admin'])) db()->prepare('UPDATE usuarios SET admin = ? WHERE id = ?')->execute([$in['admin'] ? 1 : 0, $id]);
    return ['ok' => true];
}

case 'admin_nova_senha': {
    $u = usuarioAtual(); exigirAdmin($u);
    $id = (int)($in['id'] ?? 0);
    $nova = substr(str_replace(['+','/','='], '', base64_encode(random_bytes(9))), 0, 8);
    db()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash($nova, PASSWORD_DEFAULT), $id]);
    db()->prepare('DELETE FROM sessoes WHERE usuario_id = ?')->execute([$id]);
    return ['senha' => $nova];
}

// ----- IA -----
case 'ia': {
    return iaPedido(usuarioAtual(), $in);
}

// ----- Minha conta (LGPD) -----
case 'aceitar_termos': {
    $u = usuarioAtual();
    db()->prepare('UPDATE usuarios SET aceite_termos = ?, aceite_versao = ? WHERE id = ?')->execute([agora(), VERSAO_TERMOS, $u['id']]);
    return ['ok' => true];
}

case 'conta_exportar': {
    $u = usuarioAtual();
    $q = function ($sql) use ($u) { $st = db()->prepare($sql); $st->execute([$u['id']]); return $st->fetchAll(); };
    $aulas = array_map(function ($r) { $r['dados'] = json_decode($r['dados'], true); return $r; },
        $q('SELECT id, titulo, dados, criado, atualizado FROM aulas WHERE usuario_id = ?'));
    return ['exportado_em' => agora(),
        'conta' => ['nome' => $u['nome'], 'email' => $u['email'], 'igreja' => $u['igreja'], 'criado' => $u['criado'],
                    'aceite_termos' => $u['aceite_termos'] ?? null, 'aceite_versao' => $u['aceite_versao'] ?? null],
        'publicacoes' => $q('SELECT id, licao, tipo, titulo, texto, criado FROM posts WHERE usuario_id = ?'),
        'comentarios' => $q('SELECT id, post_id, texto, criado FROM comentarios WHERE usuario_id = ?'),
        'aulas' => $aulas,
        'uso_ia' => $q('SELECT dia, n AS pedidos FROM uso WHERE usuario_id = ?'),
        'turmas' => $q('SELECT id, nome, classe, faixa_etaria, nivel, qtd_alunos, duracao, linha, observacoes, criado FROM turmas WHERE usuario_id = ?')];
}

case 'conta_excluir': {
    $u = usuarioAtual();
    if (!empty($GLOBALS['NIVEL_CHAVE'])) erro(403, 'Esta ação não está disponível por chave de API.');
    $senha = is_string($in['senha'] ?? null) ? $in['senha'] : '';
    if (!password_verify($senha, $u['senha_hash'])) { sleep(1); erro(401, 'Senha incorreta.'); }
    if ((int)$u['admin']) {
        $outros = (int)db()->query('SELECT COUNT(*) FROM usuarios WHERE admin = 1 AND ativo = 1 AND id <> ' . (int)$u['id'])->fetchColumn();
        if ($outros === 0) erro(400, 'Você é o único administrador. Passe a administração para outro professor antes de excluir a conta.');
    }
    $id = (int)$u['id']; $pdo = db();
    $pdo->exec('BEGIN');
    try {
        $pdo->prepare('DELETE FROM comentarios WHERE post_id IN (SELECT id FROM posts WHERE usuario_id = ?)')->execute([$id]);
        $pdo->prepare('DELETE FROM curtidas WHERE post_id IN (SELECT id FROM posts WHERE usuario_id = ?)')->execute([$id]);
        // o uso da IA continua contando no limite do dia, mas sem ligação com a pessoa
        $pdo->prepare('INSERT INTO uso(dia, usuario_id, n, tok_in, tok_out, falhas)
            SELECT dia, 0, n, tok_in, tok_out, falhas FROM uso WHERE usuario_id = ? AND true
            ON CONFLICT(dia, usuario_id) DO UPDATE SET n = n + excluded.n, tok_in = tok_in + excluded.tok_in,
            tok_out = tok_out + excluded.tok_out, falhas = falhas + excluded.falhas')->execute([$id]);
        turmaExcluirDoUsuario($pdo, $id);   // turmas, quizzes, respostas e dúvidas
        foreach (['comentarios', 'curtidas', 'posts', 'aulas', 'sessoes', 'api_chaves', 'uso', 'teste_aulas', 'teste_extras'] as $t) {
            $pdo->prepare("DELETE FROM $t WHERE usuario_id = ?")->execute([$id]);
        }
        $pdo->prepare('DELETE FROM tentativas WHERE chave = ?')->execute(['email:' . $u['email']]);
        $pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$id]);
        $pdo->exec('COMMIT');
    } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
    return ['ok' => true];
}

// ----- Chaves de API (só pelo app, com login de administrador) -----
case 'chaves_listar': {
    $u = usuarioAtual(); exigirAdmin($u);
    $st = db()->prepare('SELECT id, nome, nivel, prefixo, criado, ultimo_uso, revogada FROM api_chaves WHERE usuario_id = ? ORDER BY id DESC');
    $st->execute([$u['id']]);
    return ['chaves' => array_map(function ($r) { $r['id'] = (int)$r['id']; $r['revogada'] = (bool)$r['revogada']; return $r; }, $st->fetchAll())];
}

case 'chave_criar': {
    $u = usuarioAtual(); exigirAdmin($u);
    $nome = txt($in['nome'] ?? '', 60);
    $nivel = $in['nivel'] ?? '';
    if (!isset(NIVEIS[$nivel])) erro(400, 'Nível inválido. Use leitura, escrita ou admin.');
    if ($nome === '') $nome = 'Chave ' . $nivel;
    $token = 'tebd_' . bin2hex(random_bytes(20));
    db()->prepare('INSERT INTO api_chaves(usuario_id, nome, nivel, token_hash, prefixo, criado) VALUES(?,?,?,?,?,?)')
        ->execute([$u['id'], $nome, $nivel, hash('sha256', $token), substr($token, 0, 12), agora()]);
    return ['id' => (int)db()->lastInsertId(), 'token' => $token, 'nivel' => $nivel, 'nome' => $nome];
}

case 'chave_revogar': {
    $u = usuarioAtual(); exigirAdmin($u);
    db()->prepare('UPDATE api_chaves SET revogada = 1 WHERE id = ? AND usuario_id = ?')->execute([(int)($in['id'] ?? 0), $u['id']]);
    return ['ok' => true];
}

default:
    $r = executarTurma($acao, $in);   // turmas, quiz e memória (turmas.php e quiz.php)
    if ($r !== null) return $r;
    erro(400, 'Ação desconhecida.');
}
}
