<?php
// =====================================================================
// TEACHER EBD — cópia de segurança do banco para FORA da Hostinger
// O servidor de backup (VPS do dono) chama este endereço uma vez por dia:
//   POST copia.php   com "Authorization: Bearer tebd_..." (chave de API de um ADMINISTRADOR do app)
// Devolve o banco inteiro (cópia consistente, VACUUM INTO) compactado e CIFRADO com a chave
// pública abaixo (AES-256-GCM + RSA-OAEP 4096). Só quem tem a chave privada (guardada no
// servidor de backup) consegue abrir. Mesmo que alguém pegue a resposta, não lê nada.
// Limite: 4 cópias por hora por rede. Formato: "TEBDBK1\n" + tam(2) + chave cifrada + iv(12) + tag(16) + dados.
// =====================================================================
header('Cache-Control: no-store');
require __DIR__ . '/core.php';

const COPIA_CHAVE_PUBLICA = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIICIjANBgkqhkiG9w0BAQEFAAOCAg8AMIICCgKCAgEAxhXrA86Oq4w0b+yL3uwf
W3r3LlNeXpnWOwhxXl3dXcJjKscjvw5gfH/N11zDR+TmJZ7m3FOu7jxJrqBcS+VG
sQK7L7P9SAf8lwwnmryayDv8JN0tWuaaVJ3EehVpJQ+sByYJCaB+2e1ujIRQPqt2
EfeuczfSt7rWzJ03M3pKCF09Qsw9SSbhRJrtrKcwo4MrBsjaWeHNIje8WA7Ff9r3
8f4F9s9FFH0kGNTTILl8gpugXxeJD1HkGS1YkePtxW1mAGEp/fLbshHYSq2avxyM
AiFizEby2sbrvUqbUWLkawxNzVQ8+J6awq9mpi4cAnlsuIS6mX/VAog4ekMc6S+5
fsGtKudMO/v3QIUZew9AA/DfSIeyvLdPHAIEqc5storwDVUc/196Dz7fVxejI+hS
94o0B/74dFIV65HTlmk1LdH4ueR2/vfAEwcN95gQYmxlGHD3BDnHEiKDECAvSoO1
Rc2jHdeksVOWFeD9TqeqqJZHD8jXgq7ltVgsVgODjUqkNZwCBZEhP3v1JtdjjNjD
O/dP3QDxKHifIbccO2G8zF1V6Ep8O52ZfFNKmwia49cmAFVS9cv+0mZ+GLNe7/D1
5ptUzt2MW0Lf8PL7iHHssMDttC4uDWAfLcOHkllZbiYkmq+xbbbuQqu41xC8TJf9
STHIXW5CRh5BurojLerYzKsCAwEAAQ==
-----END PUBLIC KEY-----
PEM;

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') erro(405, 'Use POST.');
    $k = 'copia:' . ipCliente();
    exigirPoucasTentativas([[$k, 4]]);
    registrarTentativa($k);
    if (autenticarChave() === null) erro(401, 'Precisa da chave de API de um administrador.');
    $u = usuarioAtual();
    if (!(int)$u['admin']) erro(403, 'Somente a chave de um administrador pode baixar a cópia.');
    if (!function_exists('openssl_public_encrypt') || !function_exists('gzencode')) erro(500, 'O servidor não tem openssl/zlib.');

    $pasta = PRIVADO . '/backups';
    if (!is_dir($pasta)) @mkdir($pasta, 0700, true);
    @file_put_contents($pasta . '/.htaccess', "Require all denied\n");
    $tmp = $pasta . '/copia-' . bin2hex(random_bytes(8)) . '.sqlite';
    db()->exec('VACUUM INTO ' . db()->quote($tmp));
    $dados = gzencode(file_get_contents($tmp), 6);
    @unlink($tmp);
    if ($dados === false || strlen($dados) < 100) erro(500, 'Falha ao preparar a cópia.');

    $chave = random_bytes(32); $iv = random_bytes(12); $tag = '';
    $cifrado = openssl_encrypt($dados, 'aes-256-gcm', $chave, OPENSSL_RAW_DATA, $iv, $tag, 'TEBDBK1', 16);
    if ($cifrado === false || !openssl_public_encrypt($chave, $embrulho, COPIA_CHAVE_PUBLICA, OPENSSL_PKCS1_OAEP_PADDING)) erro(500, 'Falha ao cifrar a cópia.');
    @file_put_contents($pasta . '/copia.log', date('c') . ' ok ' . strlen($dados) . " bytes para usuario " . (int)$u['id'] . "\n", FILE_APPEND);
    header('Content-Type: application/octet-stream');
    header('X-Tebd-Sha256: ' . hash('sha256', $dados));
    echo "TEBDBK1\n" . pack('n', strlen($embrulho)) . $embrulho . $iv . $tag . $cifrado;
} catch (ApiErro $e) {
    header('Content-Type: application/json; charset=utf-8');
    responder($e->status, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    header('Content-Type: application/json; charset=utf-8');
    responder(500, ['error' => 'Erro interno no servidor.']);
}
