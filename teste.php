<?php
// =====================================================================
// TEACHER EBD — cadastro aberto e teste grátis (incluído por core.php)
// - Quem se cadastra SEM código de convite vira "professor avulso":
//   sem igreja, nunca administrador, sem acesso à Sala dos Professores.
// - Teste grátis travado no SERVIDOR: N aulas por conta (padrão 2),
//   poucas perguntas ao Assistente e um teto diário de aulas grátis
//   para o site inteiro (protege a conta da IA).
// - Limite de cadastros por rede (IP) por hora.
// Tudo configurável no config.php (veja config.exemplo.php, item 8).
// =====================================================================

function testeConfig() {
    global $config;
    $t = (array)($config['teste_gratis'] ?? []);
    $extras = (array)($t['extras'] ?? []);
    return [
        'aberto'        => !empty($config['cadastro_aberto']),          // desligado se faltar no config.php
        'aulas'         => max(0, (int)($t['aulas_por_conta'] ?? 2)),   // aulas grátis por conta
        'pedidos_aula'  => max(5, (int)($t['pedidos_por_aula'] ?? 10)), // 5 partes + tentativas de novo
        'teto_dia'      => max(0, (int)($t['teto_aulas_dia'] ?? 10)),   // aulas grátis novas por dia, site inteiro
        'cad_ip_hora'   => max(1, (int)($t['cadastros_por_ip_hora'] ?? 3)),
        'extras'        => [
            'chat'     => max(0, (int)($extras['chat'] ?? 10)),     // perguntas ao Assistente (conta inteira)
            'melhorar' => max(0, (int)($extras['melhorar'] ?? 6)),  // "Melhorar com IA"
            'licoes'   => max(0, (int)($extras['licoes'] ?? 6)),    // achar as lições na revista
            'simulador'=> max(0, (int)($extras['simulador'] ?? 6)), // simulador de perguntas difíceis
            'duvidas'  => max(0, (int)($extras['duvidas'] ?? 3)),   // organizar dúvidas do quiz com IA
        ],
    ];
}

function testeMigrar($pdo) {
    $cols = array_column($pdo->query('PRAGMA table_info(usuarios)')->fetchAll(), 'name');
    if (!in_array('avulso', $cols, true)) $pdo->exec('ALTER TABLE usuarios ADD COLUMN avulso INTEGER DEFAULT 0');
    $pdo->exec("CREATE TABLE IF NOT EXISTS teste_aulas(
        usuario_id INTEGER NOT NULL, ref TEXT NOT NULL, dia TEXT NOT NULL,
        pendentes INTEGER DEFAULT 0, sucessos INTEGER DEFAULT 0, falhas INTEGER DEFAULT 0, criado TEXT,
        PRIMARY KEY(usuario_id, ref));
      CREATE INDEX IF NOT EXISTS idx_teste_dia ON teste_aulas(dia);
      CREATE TABLE IF NOT EXISTS teste_extras(
        usuario_id INTEGER NOT NULL, tipo TEXT NOT NULL,
        pendentes INTEGER DEFAULT 0, sucessos INTEGER DEFAULT 0, PRIMARY KEY(usuario_id, tipo));");
}

function ehAvulso($u) { return !empty($u['avulso']); }

// A Sala dos Professores mostra nomes e igrejas: o professor avulso não entra.
function exigirIgreja($u) {
    if (ehAvulso($u)) erro(403, 'A Sala dos Professores é só para professores ligados a uma igreja cadastrada. No teste grátis ela fica fechada.');
}

// ----- Cadastro sem convite -----
function cadastrarAvulso($in) {
    $T = testeConfig();
    if (!$T['aberto']) erro(403, 'Por enquanto, o cadastro pede o código de convite da sua igreja.');
    $kIp = 'cad:' . ipCliente();
    $st = db()->prepare('SELECT COUNT(*) FROM tentativas WHERE chave = ? AND quando > ?');
    $st->execute([$kIp, time() - 3600]);
    if ((int)$st->fetchColumn() >= $T['cad_ip_hora']) erro(429, 'Muitos cadastros feitos desta rede na última hora. Tente de novo mais tarde.');

    $email = mb_strtolower(txt($in['email'] ?? '', 120));
    $senha = is_string($in['senha'] ?? null) ? $in['senha'] : '';
    $nome = txt($in['nome'] ?? '', 80);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) erro(400, 'E-mail inválido.');
    if (strlen($senha) < 8) erro(400, 'A senha precisa ter pelo menos 8 caracteres.');
    if (empty($in['aceite'])) erro(400, 'Para criar a conta, leia e aceite a Política de Privacidade e os Termos de Uso.');
    if (mb_strlen($nome) < 2) $nome = 'Professor(a)';

    registrarTentativa($kIp);   // conta toda tentativa válida (mesmo e-mail repetido)
    $hash = password_hash($senha, PASSWORD_DEFAULT);
    $ex = db()->prepare('SELECT id FROM usuarios WHERE email = ?');
    $ex->execute([$email]);
    if ($ex->fetch()) erro(400, 'Não foi possível criar a conta com estes dados. Se você já tem conta, use "Entrar".');
    // avulso: sem igreja, nunca admin (mesmo que o e-mail esteja na lista 'admins'), ativo na hora
    $st = db()->prepare('INSERT INTO usuarios(nome, email, igreja, senha_hash, admin, ativo, criado, aceite_termos, aceite_versao, avulso)
                         VALUES(?,?,NULL,?,0,1,?,?,?,1)');
    $st->execute([$nome, $email, $hash, agora(), agora(), VERSAO_TERMOS]);
    $uid = (int)db()->lastInsertId();
    $u = db()->query('SELECT * FROM usuarios WHERE id = ' . $uid)->fetch();
    return ['token' => criarSessao($uid), 'usuario' => publicoUsuario($u)];
}

// ----- Resumo para a tela -----
function testeResumo($u) {
    if (!ehAvulso($u)) return null;
    $T = testeConfig();
    $st = db()->prepare('SELECT COUNT(*) FROM teste_aulas WHERE usuario_id = ? AND (pendentes + sucessos) > 0');
    $st->execute([$u['id']]);
    $usadas = (int)$st->fetchColumn();
    $st = db()->prepare('SELECT COALESCE(SUM(sucessos + pendentes),0) FROM teste_extras WHERE usuario_id = ? AND tipo = ?');
    $st->execute([$u['id'], 'chat']);
    return ['aulas_usadas' => min($usadas, $T['aulas']), 'aulas_limite' => $T['aulas'],
            'perguntas_usadas' => (int)$st->fetchColumn(), 'perguntas_limite' => $T['extras']['chat']];
}

const TESTE_FIM = 'Seu teste grátis terminou: você já usou as aulas grátis. Em breve o TEACHER EBD terá assinatura para continuar. Suas aulas continuam salvas em Minhas aulas.';

// Chamado DENTRO da transação de iaReservar (erro aqui desfaz tudo).
// Devolve o que foi reservado (para devolver se a IA falhar) ou null se não é teste.
function testeReservar($pdo, $u, $tipo, $ref) {
    if (!ehAvulso($u)) return null;
    $T = testeConfig();
    $uid = (int)$u['id'];
    if ($tipo !== 'parte') {
        $max = $T['extras'][$tipo] ?? 0;
        $q = $pdo->prepare('SELECT COALESCE(pendentes + sucessos, 0) FROM teste_extras WHERE usuario_id = ? AND tipo = ?');
        $q->execute([$uid, $tipo]);
        if ((int)$q->fetchColumn() >= $max) {
            $msg = ['chat' => 'As perguntas ao Assistente do teste grátis acabaram. Em breve o TEACHER EBD terá assinatura para continuar.',
                    'melhorar' => 'O "Melhorar com IA" do teste grátis acabou. Em breve o TEACHER EBD terá assinatura para continuar.',
                    'licoes' => 'A busca automática de lições do teste grátis acabou. Escolha a lição na lista ou cole o texto da lição.',
                    'simulador' => 'O simulador de perguntas do teste grátis acabou. Em breve o TEACHER EBD terá assinatura para continuar.',
                    'duvidas' => 'Organizar dúvidas com IA acabou no teste grátis. Você continua vendo as respostas no painel.'];
            erro(402, $msg[$tipo] ?? TESTE_FIM);
        }
        $pdo->prepare('INSERT INTO teste_extras(usuario_id, tipo, pendentes) VALUES(?,?,1)
                       ON CONFLICT(usuario_id, tipo) DO UPDATE SET pendentes = pendentes + 1')->execute([$uid, $tipo]);
        return ['extra' => $tipo, 'uid' => $uid];
    }
    // Cada aula do teste tem uma referência criada no "Gerar aula" (guardada junto da aula).
    if (!is_string($ref) || !preg_match('/^[a-z0-9]{16,64}$/', $ref)) erro(400, 'Pedido inválido (aula sem referência). Recarregue a página e tente de novo.');
    $q = $pdo->prepare('SELECT pendentes, sucessos FROM teste_aulas WHERE usuario_id = ? AND ref = ?');
    $q->execute([$uid, $ref]);
    $a = $q->fetch();
    if (!$a || ((int)$a['pendentes'] + (int)$a['sucessos']) === 0) {
        // aula nova (ou uma que nunca gerou nada): precisa de vaga na conta e no site hoje
        $q = $pdo->prepare('SELECT COUNT(*) FROM teste_aulas WHERE usuario_id = ? AND (pendentes + sucessos) > 0');
        $q->execute([$uid]);
        if ((int)$q->fetchColumn() >= $T['aulas']) erro(402, TESTE_FIM);
        $q = $pdo->prepare('SELECT COUNT(*) FROM teste_aulas WHERE dia = ? AND (pendentes + sucessos) > 0');
        $q->execute([date('Y-m-d')]);
        if ((int)$q->fetchColumn() >= $T['teto_dia']) erro(429, 'As aulas grátis de hoje já acabaram. Tente de novo amanhã.');
        $pdo->prepare('INSERT INTO teste_aulas(usuario_id, ref, dia, criado) VALUES(?,?,?,?)
                       ON CONFLICT(usuario_id, ref) DO UPDATE SET dia = excluded.dia')->execute([$uid, $ref, date('Y-m-d'), agora()]);
    } elseif ((int)$a['pendentes'] + (int)$a['sucessos'] >= $T['pedidos_aula']) {
        erro(402, 'Esta aula grátis já usou todas as tentativas. ' . 'Em breve o TEACHER EBD terá assinatura para continuar.');
    }
    $pdo->prepare('UPDATE teste_aulas SET pendentes = pendentes + 1 WHERE usuario_id = ? AND ref = ?')->execute([$uid, $ref]);
    return ['ref' => $ref, 'uid' => $uid];
}

// Fecha a reserva: $ok = a IA respondeu (conta), senão devolve (não conta).
function testeFechar($res, $ok) {
    if (!$res) return;
    if (isset($res['extra'])) {
        $sql = $ok ? 'UPDATE teste_extras SET pendentes = MAX(0, pendentes - 1), sucessos = sucessos + 1 WHERE usuario_id = ? AND tipo = ?'
                   : 'UPDATE teste_extras SET pendentes = MAX(0, pendentes - 1) WHERE usuario_id = ? AND tipo = ?';
        db()->prepare($sql)->execute([$res['uid'], $res['extra']]);
        return;
    }
    $sql = $ok ? 'UPDATE teste_aulas SET pendentes = MAX(0, pendentes - 1), sucessos = sucessos + 1 WHERE usuario_id = ? AND ref = ?'
               : 'UPDATE teste_aulas SET pendentes = MAX(0, pendentes - 1), falhas = falhas + 1 WHERE usuario_id = ? AND ref = ?';
    db()->prepare($sql)->execute([$res['uid'], $res['ref']]);
}
