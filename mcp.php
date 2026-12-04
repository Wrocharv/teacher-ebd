<?php
// =====================================================================
// TEACHER EBD — servidor MCP (Model Context Protocol, transporte HTTP)
// Permite conectar o app ao Claude (ou outro cliente MCP) como conector.
//
// Autenticação (uma destas):
//   - URL com a chave:      https://SEU-SITE/mcp.php?chave=tebd_...
//   - Cabeçalho:            Authorization: Bearer tebd_...
// As ferramentas disponíveis dependem do nível da chave: leitura, escrita ou admin.
// =====================================================================
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__ . '/core.php';

const MCP_VERSOES = ['2025-06-18', '2025-03-26', '2024-11-05'];

// Ferramentas: nome => [nível, ação do núcleo, descrição, propriedades, obrigatórias]
const FERRAMENTAS = [
    'quem_sou_eu' => ['leitura', 'eu', 'Mostra o usuário dono desta chave (nome, igreja, se é administrador).', [], []],
    'listar_publicacoes' => ['leitura', 'posts', 'Lista as publicações da Sala dos Professores (20 por vez, das mais novas para as mais antigas). Use "antes" com o id da última para ver mais.', [
        'busca' => ['type' => 'string', 'description' => 'Texto para buscar na lição, título, texto ou nome do professor'],
        'tipo' => ['type' => 'string', 'enum' => ['ideia', 'duvida', 'experiencia', 'aula'], 'description' => 'Filtrar por tipo'],
        'antes' => ['type' => 'integer', 'description' => 'Mostrar publicações com id menor que este (paginação)'],
    ], []],
    'ler_comentarios' => ['leitura', 'comentarios', 'Lê os comentários de uma publicação.', [
        'post_id' => ['type' => 'integer', 'description' => 'Id da publicação'],
    ], ['post_id']],
    'abrir_aula_compartilhada' => ['leitura', 'post_aula', 'Abre a aula completa (roteiro, slides, perguntas etc.) anexada a uma publicação do tipo "aula".', [
        'id' => ['type' => 'integer', 'description' => 'Id da publicação'],
    ], ['id']],
    'listar_minhas_aulas' => ['leitura', 'aulas_minhas', 'Lista as aulas salvas em "Minhas aulas" do dono da chave.', [], []],
    'abrir_minha_aula' => ['leitura', 'aula_abrir', 'Abre uma aula salva em "Minhas aulas" (conteúdo completo em JSON).', [
        'id' => ['type' => 'integer', 'description' => 'Id da aula'],
    ], ['id']],

    'publicar' => ['escrita', 'post_criar', 'Cria uma publicação na Sala dos Professores.', [
        'tipo' => ['type' => 'string', 'enum' => ['ideia', 'duvida', 'experiencia', 'aula'], 'description' => 'Tipo da publicação'],
        'titulo' => ['type' => 'string', 'description' => 'Título (até 160 caracteres)'],
        'texto' => ['type' => 'string', 'description' => 'Texto (até 8000 caracteres). Não cole o texto da revista.'],
        'licao' => ['type' => 'string', 'description' => 'Lição relacionada, ex.: "Lição 8 — 22/11" (opcional)'],
    ], ['tipo', 'titulo']],
    'comentar' => ['escrita', 'comentar', 'Comenta numa publicação.', [
        'post_id' => ['type' => 'integer', 'description' => 'Id da publicação'],
        'texto' => ['type' => 'string', 'description' => 'Comentário (até 3000 caracteres)'],
    ], ['post_id', 'texto']],
    'curtir' => ['escrita', 'curtir', 'Curte ou descurte uma publicação.', [
        'id' => ['type' => 'integer', 'description' => 'Id da publicação'],
    ], ['id']],
    'apagar_publicacao' => ['escrita', 'post_apagar', 'Apaga uma publicação (do próprio dono; administrador apaga qualquer uma).', [
        'id' => ['type' => 'integer', 'description' => 'Id da publicação'],
    ], ['id']],
    'apagar_comentario' => ['escrita', 'comentario_apagar', 'Apaga um comentário (do próprio dono; administrador apaga qualquer um).', [
        'id' => ['type' => 'integer', 'description' => 'Id do comentário'],
    ], ['id']],
    'salvar_aula' => ['escrita', 'aula_salvar', 'Cria ou atualiza uma aula em "Minhas aulas". Para atualizar, informe o id e envie a aula completa (mesmo formato de abrir_minha_aula).', [
        'id' => ['type' => 'integer', 'description' => 'Id da aula para atualizar (omita para criar nova)'],
        'titulo' => ['type' => 'string', 'description' => 'Título da aula'],
        'aula' => ['type' => 'object', 'description' => 'Conteúdo da aula: {A, B, C, D, N}'],
    ], ['titulo', 'aula']],
    'apagar_minha_aula' => ['escrita', 'aula_apagar', 'Apaga uma aula de "Minhas aulas".', [
        'id' => ['type' => 'integer', 'description' => 'Id da aula'],
    ], ['id']],

    'listar_professores' => ['admin', 'admin_usuarios', 'Lista todos os professores cadastrados, com publicações e uso da IA (hoje e total).', [], []],
    'alterar_professor' => ['admin', 'admin_alterar', 'Bloqueia/desbloqueia um professor ou dá/tira acesso de administrador.', [
        'id' => ['type' => 'integer', 'description' => 'Id do professor'],
        'ativo' => ['type' => 'boolean', 'description' => 'false para bloquear, true para desbloquear'],
        'admin' => ['type' => 'boolean', 'description' => 'true para tornar administrador, false para tirar'],
    ], ['id']],
    'gerar_nova_senha' => ['admin', 'admin_nova_senha', 'Gera uma senha nova para um professor que esqueceu a dele (mostra a senha uma vez).', [
        'id' => ['type' => 'integer', 'description' => 'Id do professor'],
    ], ['id']],
];

function rpcResultado($id, $resultado) { return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultado]; }
function rpcErro($id, $codigo, $msg) { return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $codigo, 'message' => $msg]]; }

function ferramentasDoNivel($nivel) {
    $lista = [];
    foreach (FERRAMENTAS as $nome => [$nv, $acao, $desc, $props, $obrig]) {
        if (NIVEIS[$nv] > NIVEIS[$nivel]) continue;
        $schema = ['type' => 'object', 'properties' => (object)$props];
        if ($obrig) $schema['required'] = $obrig;
        $lista[] = ['name' => $nome, 'description' => $desc . " (nível: $nv)", 'inputSchema' => $schema];
    }
    return $lista;
}

function tratar($msg, $nivel) {
    $id = $msg['id'] ?? null;
    $metodo = $msg['method'] ?? '';
    $params = $msg['params'] ?? [];
    $notificacao = !array_key_exists('id', $msg);

    switch ($metodo) {
        case 'initialize':
            $pedida = $params['protocolVersion'] ?? '';
            return rpcResultado($id, [
                'protocolVersion' => in_array($pedida, MCP_VERSOES, true) ? $pedida : MCP_VERSOES[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'teacher-ebd', 'title' => 'TEACHER EBD', 'version' => '1.0.0'],
                'instructions' => "Conector do app TEACHER EBD (Escola Bíblica Dominical). Nível desta chave: $nivel. "
                    . 'Use as ferramentas para ler e gerenciar a Sala dos Professores, as aulas salvas e (no nível admin) os professores.',
            ]);
        case 'ping':
            return rpcResultado($id, new stdClass());
        case 'tools/list':
            return rpcResultado($id, ['tools' => ferramentasDoNivel($nivel)]);
        case 'tools/call':
            $nome = $params['name'] ?? '';
            $args = $params['arguments'] ?? [];
            if (!isset(FERRAMENTAS[$nome])) return rpcErro($id, -32602, "Ferramenta desconhecida: $nome");
            [$nv, $acao] = FERRAMENTAS[$nome];
            if (NIVEIS[$nv] > NIVEIS[$nivel]) {
                return rpcResultado($id, ['isError' => true, 'content' => [['type' => 'text', 'text' => "Esta chave é de nível \"$nivel\"; a ferramenta $nome exige \"$nv\"."]]]);
            }
            try {
                $res = executar($acao, is_array($args) ? $args : []);
                return rpcResultado($id, [
                    'content' => [['type' => 'text', 'text' => json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]],
                    'structuredContent' => is_array($res) ? $res : ['valor' => $res],
                ]);
            } catch (ApiErro $e) {
                return rpcResultado($id, ['isError' => true, 'content' => [['type' => 'text', 'text' => $e->getMessage()]]]);
            }
        default:
            if ($notificacao) return null;  // notifications/initialized etc.
            return rpcErro($id, -32601, "Método não suportado: $metodo");
    }
}

// ----- Requisição HTTP -----
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    responder(405, ['error' => 'Este endereço é um servidor MCP. Conecte-o como conector (POST JSON-RPC).']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['error' => 'Método não permitido.']);

$GLOBALS['CHAVE_API'] = $_GET['chave'] ?? '';
try {
    $nivel = autenticarChave();
    if ($nivel === null) {
        header('WWW-Authenticate: Bearer realm="teacher-ebd"');
        responder(401, rpcErro(null, -32001, 'Informe uma chave de API do TEACHER EBD (?chave=tebd_... na URL ou Authorization: Bearer).'));
    }
} catch (ApiErro $e) {
    header('WWW-Authenticate: Bearer realm="teacher-ebd"');
    responder(401, rpcErro(null, -32001, $e->getMessage()));
}

$corpo = json_decode(file_get_contents('php://input'), true);
if (!is_array($corpo)) responder(400, rpcErro(null, -32700, 'JSON inválido.'));

$lote = isset($corpo[0]) && is_array($corpo[0]);
$mensagens = $lote ? $corpo : [$corpo];
$respostas = [];
foreach ($mensagens as $m) {
    if (!is_array($m)) { $respostas[] = rpcErro(null, -32600, 'Mensagem inválida.'); continue; }
    try { $r = tratar($m, $nivel); } catch (Throwable $e) { $r = rpcErro($m['id'] ?? null, -32603, 'Erro interno.'); }
    if ($r !== null) $respostas[] = $r;
}
if (!$respostas) { http_response_code(202); exit; }
responder(200, $lote ? $respostas : $respostas[0]);
