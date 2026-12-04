<?php
// =====================================================================
// TEACHER EBD — API do app (usada pelas telas e por outros sistemas)
//   Pelo app: cabeçalho X-Token (login).
//   Por chave de API: cabeçalho "Authorization: Bearer tebd_..." ou "X-Api-Key: tebd_..."
//   Uso: POST api.php?acao=NOME com corpo JSON.
// =====================================================================
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/core.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['error' => 'Método não permitido. Use POST.']);
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) $in = [];
$acao = $_GET['acao'] ?? ($in['acao'] ?? '');

try {
    responder(200, executar($acao, $in));
} catch (ApiErro $e) {
    responder($e->status, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    responder(500, ['error' => 'Erro interno no servidor.']);
}
