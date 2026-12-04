<?php
// =====================================================================
// TEACHER EBD — cópia de segurança diária do banco (SQLite)
// Rode pela TAREFA AGENDADA (cron) da Hostinger, uma vez por dia:
//   /usr/bin/php /home/SEU_USUARIO/domains/SEU_SITE/public_html/backup.php
// Grava em Guardar/backups/teacher-AAAA-MM-DD.sqlite (fora do site) e guarda 30 dias.
// Pela web este arquivo é bloqueado (.htaccess) e só roda na linha de comando.
// Restaurar: copie o arquivo do dia para Guardar/dados/teacher.sqlite (com o site parado
// ou em horário sem uso) e apague teacher.sqlite-wal e teacher.sqlite-shm se existirem.
// =====================================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('America/Sao_Paulo');

$privado = null;
foreach (['/../Guardar', '/../guardar', '/../privado'] as $p) {
    if (is_file(__DIR__ . $p . '/config.php')) { $privado = realpath(__DIR__ . $p); break; }
}
if (!$privado) $privado = __DIR__;
$banco = $privado . '/dados/teacher.sqlite';
$pasta = $privado . '/backups';
$manter = (int)($argv[1] ?? 30);

if (!is_file($banco)) { fwrite(STDERR, "Banco não encontrado: $banco\n"); exit(1); }
if (!is_dir($pasta) && !mkdir($pasta, 0700, true)) { fwrite(STDERR, "Não consegui criar $pasta\n"); exit(1); }
@file_put_contents($pasta . '/.htaccess', "Require all denied\n");

$destino = $pasta . '/teacher-' . date('Y-m-d') . '.sqlite';
if (is_file($destino)) unlink($destino);
try {
    $pdo = new PDO('sqlite:' . $banco);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA busy_timeout=10000');
    // Cópia consistente mesmo com o app em uso (inclui o que está no arquivo -wal)
    $pdo->exec('VACUUM INTO ' . $pdo->quote($destino));
    $pdo = null;
    $ok = new PDO('sqlite:' . $destino);
    $check = $ok->query('PRAGMA integrity_check')->fetchColumn();
    $usuarios = (int)$ok->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    $ok = null;
    if ($check !== 'ok') throw new Exception('verificação falhou: ' . $check);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO no backup: ' . $e->getMessage() . "\n"); exit(1);
}
chmod($destino, 0600);

// apaga cópias mais velhas que $manter dias
$apagadas = 0;
foreach (glob($pasta . '/teacher-*.sqlite') as $f) {
    if (filemtime($f) < time() - $manter * 86400) { unlink($f); $apagadas++; }
}
$linha = date('c') . " ok " . basename($destino) . ' ' . filesize($destino) . " bytes, $usuarios usuários, $apagadas antigas apagadas\n";
file_put_contents($pasta . '/backup.log', $linha, FILE_APPEND);
echo $linha;
