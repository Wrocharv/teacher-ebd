<?php
// =====================================================================
// TEACHER EBD — proteções de conta (incluído por core.php)
// - Bloqueio depois de várias tentativas erradas (login e código de convite)
// - Convites por igreja e administradores definidos no config.php
// - Migração do banco (colunas e tabelas novas, sem apagar nada)
// =====================================================================

// Limites de tentativa (podem ser trocados no config.php em 'tentativas')
function limitesTentativa() {
    global $config;
    $c = $config['tentativas'] ?? [];
    return [
        'por_email' => (int)($c['por_email'] ?? 5),     // erros de senha por e-mail
        'por_ip'    => (int)($c['por_ip'] ?? 20),       // erros de qualquer tipo por aparelho/rede
        'convite'   => (int)($c['convite'] ?? 5),       // códigos de convite errados por aparelho/rede
        'janela'    => (int)($c['janela_min'] ?? 15) * 60,  // em segundos
    ];
}

function ipCliente() {
    // Só o REMOTE_ADDR (não dá para falsificar pelo cabeçalho).
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'sem-ip'), 0, 64);
}

function migrarBanco($pdo) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS tentativas(
        chave TEXT NOT NULL, quando INTEGER NOT NULL);
      CREATE INDEX IF NOT EXISTS idx_tent ON tentativas(chave, quando);");
    $cols = array_column($pdo->query('PRAGMA table_info(usuarios)')->fetchAll(), 'name');
    if (!in_array('aceite_termos', $cols, true)) $pdo->exec('ALTER TABLE usuarios ADD COLUMN aceite_termos TEXT');
    if (!in_array('aceite_versao', $cols, true)) $pdo->exec('ALTER TABLE usuarios ADD COLUMN aceite_versao TEXT');
    $cols = array_column($pdo->query('PRAGMA table_info(uso)')->fetchAll(), 'name');
    if (!in_array('tok_in', $cols, true)) $pdo->exec('ALTER TABLE uso ADD COLUMN tok_in INTEGER DEFAULT 0');
    if (!in_array('tok_out', $cols, true)) $pdo->exec('ALTER TABLE uso ADD COLUMN tok_out INTEGER DEFAULT 0');
    if (!in_array('falhas', $cols, true)) $pdo->exec('ALTER TABLE uso ADD COLUMN falhas INTEGER DEFAULT 0');
}

function contarTentativas($chave) {
    $lim = limitesTentativa();
    $st = db()->prepare('SELECT COUNT(*) FROM tentativas WHERE chave = ? AND quando > ?');
    $st->execute([$chave, time() - $lim['janela']]);
    return (int)$st->fetchColumn();
}

function registrarTentativa($chave) {
    db()->prepare('INSERT INTO tentativas(chave, quando) VALUES(?,?)')->execute([$chave, time()]);
    // limpeza ocasional
    if (random_int(1, 20) === 1) db()->prepare('DELETE FROM tentativas WHERE quando < ?')->execute([time() - 86400]);
}

function limparTentativas($chave) {
    db()->prepare('DELETE FROM tentativas WHERE chave = ?')->execute([$chave]);
}

// Barra a ação se passou do limite. $quais = lista de [chave, limite].
function exigirPoucasTentativas($quais) {
    $lim = limitesTentativa();
    foreach ($quais as [$chave, $max]) {
        if (contarTentativas($chave) >= $max) {
            $min = (int)ceil($lim['janela'] / 60);
            erro(429, "Muitas tentativas erradas. Por segurança, espere $min minutos e tente de novo.");
        }
    }
}

// Convites: no config.php, 'convites' => ['CODIGO-FORTE' => 'Nome da igreja', ...]
// (lista simples antiga também funciona, sem igreja fixa).
// Devolve ['ok' => bool, 'igreja' => string|null].
function conferirConvite($config, $convite) {
    $lista = $config['convites'] ?? ($config['senhas'] ?? []);
    foreach ((array)$lista as $k => $v) {
        $codigo = is_string($k) ? $k : $v;
        $igreja = is_string($k) ? $v : null;
        if (!is_string($codigo) || $codigo === '' || strpos($codigo, 'TROQUE') !== false) continue;
        if (hash_equals($codigo, $convite)) return ['ok' => true, 'igreja' => is_string($igreja) && $igreja !== '' ? $igreja : null];
    }
    return ['ok' => false, 'igreja' => null];
}

function emailEhAdminConfig($config, $email) {
    $lista = array_map(fn($e) => mb_strtolower(trim((string)$e)), (array)($config['admins'] ?? []));
    return in_array(mb_strtolower($email), $lista, true);
}

function precisaAprovacao($config) {
    return !array_key_exists('aprovar_cadastro', $config) || (bool)$config['aprovar_cadastro'];
}

// Versão do texto de privacidade/termos aceito no cadastro.
const VERSAO_TERMOS = '2026-12-04-provisorio';
