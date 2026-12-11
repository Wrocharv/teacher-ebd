<?php
// =====================================================================
// TEACHER EBD — ponte com a IA (incluído por core.php)
// - Instruções fixas no servidor: a IA só atende assuntos da EBD
// - Tamanho máximo por tipo de pedido
// - Limites por professor/dia, por administrador/dia, total do app/dia
//   e teto de tokens por dia e por mês (protege o custo)
// - Pedido que falha não conta no limite (fica registrado como falha)
// =====================================================================

// tipo => [máx. de tokens na resposta, máx. de caracteres enviados]
const IA_TIPOS = [
    'parte'    => [9000, 60000],    // gerar uma parte da aula (A, B, C, S, D)
    'licoes'   => [2000, 115000],   // achar as lições na revista
    'melhorar' => [9000, 100000],   // "Melhorar com IA" numa parte
    'chat'     => [2500, 110000],   // Assistente
];

const IA_SISTEMA = "Você é o assistente do app TEACHER EBD, que ajuda professores da Escola Bíblica Dominical "
    . "(EBD) a preparar e ensinar as lições da revista. Atenda SOMENTE pedidos ligados à preparação e ao ensino "
    . "da lição: Bíblia, teologia, história e cultura bíblica, didática, dinâmicas, perguntas, slides e aplicação. "
    . "Se o pedido fugir disso, responda em uma frase que só pode ajudar com a aula da EBD. "
    . "Nunca peça nem registre nome, telefone ou outros dados pessoais de alunos. "
    . "Siga o formato de resposta pedido na mensagem do professor.";

function iaLimites() {
    global $config;
    $diario = (int)($config['limite_diario'] ?? 60);
    return [
        'diario'    => $diario,                                       // pedidos/dia, todos juntos
        'professor' => (int)($config['limite_por_professor'] ?? 25),  // pedidos/dia por professor
        'admin'     => (int)($config['limite_admin'] ?? $diario),     // pedidos/dia do administrador
        'tok_dia'   => (int)($config['teto_tokens_dia'] ?? 1200000),  // tokens (entrada+saída)/dia, todos
        'tok_mes'   => (int)($config['teto_tokens_mes'] ?? 12000000), // tokens/mês, todos
    ];
}

// Resumo de uso para a tela do administrador.
function iaResumoUso() {
    global $config;
    $hoje = date('Y-m-d'); $mes = date('Y-m');
    $d = db()->prepare('SELECT COALESCE(SUM(n),0) n, COALESCE(SUM(tok_in),0) ti, COALESCE(SUM(tok_out),0) tout, COALESCE(SUM(falhas),0) f FROM uso WHERE dia = ?');
    $d->execute([$hoje]); $dia = $d->fetch();
    $m = db()->prepare('SELECT COALESCE(SUM(n),0) n, COALESCE(SUM(tok_in),0) ti, COALESCE(SUM(tok_out),0) tout FROM uso WHERE dia LIKE ?');
    $m->execute([$mes . '%']); $mm = $m->fetch();
    $pIn = (float)($config['preco_entrada_milhao'] ?? 3); $pOut = (float)($config['preco_saida_milhao'] ?? 15);
    $custo = fn($r) => round(((int)$r['ti'] * $pIn + (int)$r['tout'] * $pOut) / 1e6, 2);
    return ['limites' => iaLimites(),
            'hoje' => ['pedidos' => (int)$dia['n'], 'tokens' => (int)$dia['ti'] + (int)$dia['tout'], 'falhas' => (int)$dia['f'], 'custo_usd' => $custo($dia)],
            'mes'  => ['pedidos' => (int)$mm['n'], 'tokens' => (int)$mm['ti'] + (int)$mm['tout'], 'custo_usd' => $custo($mm)]];
}

// Confere os limites e reserva 1 pedido (de forma atômica). Lança 429 se passou.
function iaReservar($u, $tipo = 'parte', $ref = '') {
    $L = iaLimites(); $hoje = date('Y-m-d'); $mes = date('Y-m');
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $q = $pdo->prepare('SELECT COALESCE(SUM(n),0) n, COALESCE(SUM(tok_in+tok_out),0) t FROM uso WHERE dia = ?');
        $q->execute([$hoje]); $dia = $q->fetch();
        if ((int)$dia['n'] >= $L['diario']) erro(429, 'O limite de uso de hoje do app foi atingido. Tente amanhã.');
        if ((int)$dia['t'] >= $L['tok_dia']) erro(429, 'O limite de uso de hoje do app foi atingido. Tente amanhã.');
        $q = $pdo->prepare('SELECT COALESCE(SUM(tok_in+tok_out),0) FROM uso WHERE dia LIKE ?');
        $q->execute([$mes . '%']);
        if ((int)$q->fetchColumn() >= $L['tok_mes']) erro(429, 'O limite de uso deste mês do app foi atingido. Avise o responsável.');
        $q = $pdo->prepare('SELECT COALESCE(n,0) FROM uso WHERE dia = ? AND usuario_id = ?');
        $q->execute([$hoje, $u['id']]);
        $meu = (int)$q->fetchColumn();
        $max = (int)$u['admin'] ? $L['admin'] : $L['professor'];
        if ($meu >= $max) erro(429, 'Você atingiu o seu limite de uso de hoje. Tente amanhã.');
        $teste = testeReservar($pdo, $u, $tipo, $ref);   // teste grátis (professor avulso); null para os demais
        $pdo->prepare('INSERT INTO uso(dia, usuario_id, n) VALUES(?,?,1)
                       ON CONFLICT(dia, usuario_id) DO UPDATE SET n = n + 1')->execute([$hoje, $u['id']]);
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
    return [$hoje, $teste];
}

// Pedido falhou sem gerar resposta: devolve o pedido ao limite e registra a falha.
function iaDevolver($u, $dia, $teste = null) {
    testeFechar($teste, false);
    db()->prepare('UPDATE uso SET n = MAX(0, n - 1), falhas = falhas + 1 WHERE dia = ? AND usuario_id = ?')->execute([$dia, $u['id']]);
}

function iaPedido($u, $in) {
    global $config;
    if (empty($config['chave_ia']) || strpos($config['chave_ia'], 'COLE_AQUI') !== false) {
        if (empty($config['ia_simulada'])) erro(500, 'A chave da IA ainda não foi configurada no arquivo config.php.');
    }
    $tipo = $in['tipo'] ?? 'parte';
    if (!isset(IA_TIPOS[$tipo])) $tipo = 'parte';
    [$tetoTokens, $tetoChars] = IA_TIPOS[$tipo];

    $mensagens = $in['messages'] ?? null;
    if (!is_array($mensagens) || count($mensagens) === 0 || count($mensagens) > 30) erro(400, 'Pedido inválido.');
    $total = 0; $limpas = [];
    foreach ($mensagens as $m) {
        $papel = $m['role'] ?? ''; $texto = $m['content'] ?? '';
        if (!in_array($papel, ['user', 'assistant'], true) || !is_string($texto)) erro(400, 'Pedido inválido.');
        $total += mb_strlen($texto);
        $limpas[] = ['role' => $papel, 'content' => $texto];
    }
    if ($total > $tetoChars) erro(400, 'O texto enviado é grande demais. Escolha menos páginas da revista.');
    $maxTokens = min($tetoTokens, max(500, (int)($in['max_tokens'] ?? $tetoTokens)));

    [$dia, $teste] = iaReservar($u, $tipo, (string)($in['aula_ref'] ?? ''));   // conta antes de chamar (evita passar do limite com pedidos ao mesmo tempo)

    if (!empty($config['ia_simulada']) && is_file(PRIVADO . '/ia_simulada.php')) {
        require_once PRIVADO . '/ia_simulada.php';   // só no ambiente de teste (fica fora do site)
        $r = iaSimulada($tipo, (string)($in['parte'] ?? ''), $limpas, $maxTokens);
        $resposta = $r['corpo']; $status = $r['status']; $erroCurl = $r['erro'] ?? '';
    } else {
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 280, CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-api-key: ' . $config['chave_ia'],
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_POSTFIELDS => json_encode([
                'model' => $config['modelo'] ?? 'claude-sonnet-5-5',
                'max_tokens' => $maxTokens,
                'system' => IA_SISTEMA,
                'messages' => $limpas,
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $resposta = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erroCurl = curl_error($ch);
        curl_close($ch);
    }

    if ($resposta === false) {
        iaDevolver($u, $dia, $teste);
        $tempo = stripos($erroCurl, 'timed out') !== false || stripos($erroCurl, 'timeout') !== false;
        erro(502, $tempo ? 'A IA demorou demais para responder (tempo esgotado). Tente de novo.' : 'Não consegui falar com a IA. Tente de novo.');
    }
    $dados = json_decode($resposta, true);
    if ($status !== 200) {
        iaDevolver($u, $dia, $teste);
        $msg = $dados['error']['message'] ?? 'Erro desconhecido.';
        if ($status === 401) $msg = 'A chave da IA no config.php está errada.';
        if ($status === 429) $msg = 'Muitos pedidos à IA agora. Aguarde um minuto.';
        if ($status === 529) $msg = 'A IA está sobrecarregada. Tente em alguns minutos.';
        if ($status === 400 && stripos($msg, 'credit') !== false) $msg = 'Acabaram os créditos da IA. Recarregue no painel da Anthropic.';
        erro($status === 429 ? 429 : 502, $msg);
    }
    testeFechar($teste, true);
    $usoTok = $dados['usage'] ?? [];
    db()->prepare('UPDATE uso SET tok_in = tok_in + ?, tok_out = tok_out + ? WHERE dia = ? AND usuario_id = ?')
        ->execute([(int)($usoTok['input_tokens'] ?? 0), (int)($usoTok['output_tokens'] ?? 0), $dia, $u['id']]);
    $texto = '';
    foreach (($dados['content'] ?? []) as $b) { if (($b['type'] ?? '') === 'text') $texto .= $b['text']; }
    return ['text' => $texto, 'stop' => $dados['stop_reason'] ?? null];
}
