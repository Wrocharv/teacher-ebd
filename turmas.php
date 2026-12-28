<?php
// =====================================================================
// TEACHER EBD — turmas e memória da turma (incluído por core.php)
// - A turma é do professor que criou. TODA leitura passa por turmaDoUsuario().
// - Memória da turma: aulas dadas, perguntas do quiz com mais erros e dúvidas
//   abertas. Vira um texto curto que entra no pedido da próxima aula ("Retomada").
// - Só acrescenta tabelas novas; nenhuma tabela antiga é alterada.
// =====================================================================

const CLASSES = ['Maternal', 'Primários', 'Juniores', 'Pré-adolescentes', 'Adolescentes', 'Jovens', 'Adultos',
                 'Discipulado / Novos convertidos', 'Crianças'];

function turmaMigrar($pdo) {
    $pdo->exec("
      CREATE TABLE IF NOT EXISTS turmas(
        id INTEGER PRIMARY KEY AUTOINCREMENT, usuario_id INTEGER NOT NULL, nome TEXT NOT NULL, classe TEXT NOT NULL,
        faixa_etaria TEXT, nivel TEXT, qtd_alunos INTEGER, duracao INTEGER DEFAULT 45, linha TEXT, observacoes TEXT,
        ativa INTEGER DEFAULT 1, criado TEXT);
      CREATE INDEX IF NOT EXISTS idx_turmas_usuario ON turmas(usuario_id);
      CREATE TABLE IF NOT EXISTS turma_aulas(
        id INTEGER PRIMARY KEY AUTOINCREMENT, turma_id INTEGER NOT NULL, aula_id INTEGER NOT NULL,
        domingo TEXT, tema TEXT, criado TEXT, UNIQUE(turma_id, aula_id));
      CREATE TABLE IF NOT EXISTS quizzes(
        id INTEGER PRIMARY KEY AUTOINCREMENT, turma_id INTEGER NOT NULL, aula_id INTEGER,
        codigo TEXT NOT NULL UNIQUE, titulo TEXT, perguntas TEXT NOT NULL, resumo TEXT,
        abre TEXT, fecha TEXT, ativo INTEGER DEFAULT 1, criado TEXT);
      CREATE INDEX IF NOT EXISTS idx_quiz_turma ON quizzes(turma_id);
      CREATE TABLE IF NOT EXISTS quiz_participantes(
        id INTEGER PRIMARY KEY AUTOINCREMENT, quiz_id INTEGER NOT NULL, apelido TEXT,
        aparelho_hash TEXT NOT NULL, acertos INTEGER DEFAULT 0, aberta TEXT, criado TEXT,
        UNIQUE(quiz_id, aparelho_hash));
      CREATE TABLE IF NOT EXISTS quiz_respostas(
        participante_id INTEGER NOT NULL, pergunta INTEGER NOT NULL, resposta INTEGER, correta INTEGER,
        PRIMARY KEY(participante_id, pergunta));
      CREATE TABLE IF NOT EXISTS duvidas(
        id INTEGER PRIMARY KEY AUTOINCREMENT, turma_id INTEGER NOT NULL, quiz_id INTEGER,
        origem TEXT, texto TEXT NOT NULL, tema TEXT, status TEXT DEFAULT 'aberta', criado TEXT);
      CREATE INDEX IF NOT EXISTS idx_duvidas_turma ON duvidas(turma_id, status);
      CREATE TABLE IF NOT EXISTS ia_tipo_uso(
        dia TEXT NOT NULL, usuario_id INTEGER NOT NULL, tipo TEXT NOT NULL, n INTEGER DEFAULT 0,
        PRIMARY KEY(dia, usuario_id, tipo));
    ");
}

// A ÚNICA porta de entrada para ler uma turma. Turma de outro professor = "não encontrada".
function turmaDoUsuario($u, $id) {
    $st = db()->prepare('SELECT * FROM turmas WHERE id = ? AND usuario_id = ?');
    $st->execute([(int)$id, (int)$u['id']]);
    $t = $st->fetch();
    if (!$t) erro(404, 'Turma não encontrada.');
    return $t;
}

function turmaCampos($in) {
    $nome = txt($in['nome'] ?? '', 60);
    $classe = txt($in['classe'] ?? '', 40);
    if (mb_strlen($nome) < 2) erro(400, 'Dê um nome para a turma (ex.: Jovens — domingo de manhã).');
    if (!in_array($classe, CLASSES, true)) erro(400, 'Escolha a classe da turma.');
    $dur = (int)($in['duracao'] ?? 45);
    if (!in_array($dur, [30, 45, 60, 90], true)) $dur = 45;
    $qtd = (int)($in['qtd_alunos'] ?? 0);
    return [
        'nome' => $nome, 'classe' => $classe,
        'faixa_etaria' => txt($in['faixa_etaria'] ?? '', 40), 'nivel' => txt($in['nivel'] ?? '', 60),
        'qtd_alunos' => ($qtd > 0 && $qtd < 1000) ? $qtd : null, 'duracao' => $dur,
        'linha' => txt($in['linha'] ?? '', 80), 'observacoes' => txt($in['observacoes'] ?? '', 400),
    ];
}

function turmaPublica($t) {
    return ['id' => (int)$t['id'], 'nome' => $t['nome'], 'classe' => $t['classe'], 'faixa_etaria' => $t['faixa_etaria'],
            'nivel' => $t['nivel'], 'qtd_alunos' => $t['qtd_alunos'] === null ? null : (int)$t['qtd_alunos'],
            'duracao' => (int)$t['duracao'], 'linha' => $t['linha'], 'observacoes' => $t['observacoes'],
            'ativa' => (bool)$t['ativa'], 'criado' => $t['criado']];
}

// ----- Memória da turma -----
// Junta o resumo dos quizzes (fica guardado mesmo depois que as respostas são apagadas) e as dúvidas abertas.
function turmaMemoria($t) {
    $tid = (int)$t['id'];
    $st = db()->prepare('SELECT ta.aula_id, ta.domingo, ta.tema, ta.criado FROM turma_aulas ta WHERE ta.turma_id = ? ORDER BY ta.id DESC LIMIT 6');
    $st->execute([$tid]);
    $aulas = array_map(fn($r) => ['aula_id' => (int)$r['aula_id'], 'domingo' => $r['domingo'], 'tema' => $r['tema']], $st->fetchAll());

    $st = db()->prepare('SELECT id, titulo, perguntas, resumo, criado FROM quizzes WHERE turma_id = ? ORDER BY id DESC LIMIT 3');
    $st->execute([$tid]);
    $dificeis = [];
    foreach ($st->fetchAll() as $q) {
        $P = json_decode($q['perguntas'], true) ?: [];
        $R = json_decode((string)$q['resumo'], true) ?: [];
        $n = (int)($R['n'] ?? 0);
        if ($n < 1) continue;
        foreach (($R['acertos'] ?? []) as $i => $ac) {
            $pct = (int)round(100 * $ac / $n);
            if ($pct < 70 && isset($P['perguntas'][$i])) {
                $dificeis[] = ['quiz_id' => (int)$q['id'], 'aula' => $q['titulo'], 'pergunta' => $P['perguntas'][$i]['p'], 'acerto' => $pct, 'respostas' => $n];
            }
        }
    }
    usort($dificeis, fn($a, $b) => $a['acerto'] <=> $b['acerto']);
    $dificeis = array_slice($dificeis, 0, 5);

    $st = db()->prepare("SELECT id, origem, texto, tema, criado FROM duvidas WHERE turma_id = ? AND status = 'aberta' ORDER BY id DESC LIMIT 8");
    $st->execute([$tid]);
    $duvidas = array_map(fn($r) => ['id' => (int)$r['id'], 'origem' => $r['origem'], 'texto' => $r['texto'], 'tema' => $r['tema']], $st->fetchAll());

    // Texto curto para o pedido à IA (até ~800 caracteres). Só temas, nunca apelidos.
    $L = [];
    if ($aulas) $L[] = 'Aulas já dadas: ' . implode('; ', array_map(fn($a) => $a['tema'], array_slice($aulas, 0, 3))) . '.';
    foreach (array_slice($dificeis, 0, 3) as $d) $L[] = 'No quiz, só ' . $d['acerto'] . '% acertaram: "' . mb_substr($d['pergunta'], 0, 140) . '"';
    foreach (array_slice($duvidas, 0, 4) as $d) $L[] = 'Dúvida da turma: ' . mb_substr(($d['tema'] ? $d['tema'] . ' — ' : '') . $d['texto'], 0, 160);
    $texto = '';
    if ($dificeis || $duvidas) $texto = mb_substr(implode("\n", $L), 0, 800);
    return ['aulas' => $aulas, 'dificeis' => $dificeis, 'duvidas' => $duvidas, 'texto' => $texto];
}

function turmaExcluirDoUsuario($pdo, $uid) {
    $ids = $pdo->prepare('SELECT id FROM turmas WHERE usuario_id = ?');
    $ids->execute([$uid]);
    foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $tid) turmaApagarTudo($pdo, (int)$tid);
    $pdo->prepare('DELETE FROM ia_tipo_uso WHERE usuario_id = ?')->execute([$uid]);
}
function turmaApagarTudo($pdo, $tid) {
    $pdo->prepare('DELETE FROM quiz_respostas WHERE participante_id IN (SELECT p.id FROM quiz_participantes p JOIN quizzes q ON q.id = p.quiz_id WHERE q.turma_id = ?)')->execute([$tid]);
    $pdo->prepare('DELETE FROM quiz_participantes WHERE quiz_id IN (SELECT id FROM quizzes WHERE turma_id = ?)')->execute([$tid]);
    foreach (['quizzes', 'duvidas', 'turma_aulas'] as $t) $pdo->prepare("DELETE FROM $t WHERE turma_id = ?")->execute([$tid]);
    $pdo->prepare('DELETE FROM turmas WHERE id = ?')->execute([$tid]);
}

// ----- Ações (chamadas por executar() no core.php). Devolve null se a ação não é daqui. -----
function executarTurma($acao, $in) {
    switch ($acao) {
    case 'turmas_minhas': {
        $u = usuarioAtual();
        $st = db()->prepare('SELECT t.*, (SELECT COUNT(*) FROM turma_aulas a WHERE a.turma_id = t.id) AS n_aulas,
            (SELECT COUNT(*) FROM quizzes q WHERE q.turma_id = t.id) AS n_quizzes,
            (SELECT COUNT(*) FROM duvidas d WHERE d.turma_id = t.id AND d.status = \'aberta\') AS n_duvidas
            FROM turmas t WHERE t.usuario_id = ? ORDER BY t.ativa DESC, t.id DESC LIMIT 100');
        $st->execute([$u['id']]);
        return ['turmas' => array_map(fn($t) => turmaPublica($t) + ['n_aulas' => (int)$t['n_aulas'], 'n_quizzes' => (int)$t['n_quizzes'], 'n_duvidas' => (int)$t['n_duvidas']], $st->fetchAll()),
                'classes' => CLASSES, 'quiz_liberado' => quizLiberadoPara($u)];
    }
    case 'turma_criar': {
        $u = usuarioAtual();
        $c = turmaCampos($in);
        $n = db()->prepare('SELECT COUNT(*) FROM turmas WHERE usuario_id = ?'); $n->execute([$u['id']]);
        if ((int)$n->fetchColumn() >= 30) erro(400, 'Você já tem 30 turmas. Arquive ou apague alguma antes.');
        db()->prepare('INSERT INTO turmas(usuario_id, nome, classe, faixa_etaria, nivel, qtd_alunos, duracao, linha, observacoes, criado) VALUES(?,?,?,?,?,?,?,?,?,?)')
            ->execute([$u['id'], $c['nome'], $c['classe'], $c['faixa_etaria'], $c['nivel'], $c['qtd_alunos'], $c['duracao'], $c['linha'], $c['observacoes'], agora()]);
        return ['id' => (int)db()->lastInsertId()];
    }
    case 'turma_editar': {
        $u = usuarioAtual();
        $t = turmaDoUsuario($u, $in['id'] ?? 0);
        $c = turmaCampos($in);
        $ativa = array_key_exists('ativa', $in) ? ($in['ativa'] ? 1 : 0) : (int)$t['ativa'];
        db()->prepare('UPDATE turmas SET nome=?, classe=?, faixa_etaria=?, nivel=?, qtd_alunos=?, duracao=?, linha=?, observacoes=?, ativa=? WHERE id=? AND usuario_id=?')
            ->execute([$c['nome'], $c['classe'], $c['faixa_etaria'], $c['nivel'], $c['qtd_alunos'], $c['duracao'], $c['linha'], $c['observacoes'], $ativa, $t['id'], $u['id']]);
        return ['ok' => true];
    }
    case 'turma_apagar': {
        $u = usuarioAtual();
        $t = turmaDoUsuario($u, $in['id'] ?? 0);
        $pdo = db(); $pdo->exec('BEGIN');
        try { turmaApagarTudo($pdo, (int)$t['id']); $pdo->exec('COMMIT'); } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
        return ['ok' => true];
    }
    case 'turma_abrir': {
        $u = usuarioAtual();
        $t = turmaDoUsuario($u, $in['id'] ?? 0);
        $st = db()->prepare('SELECT q.id, q.codigo, q.titulo, q.abre, q.fecha, q.ativo, q.resumo, q.aula_id FROM quizzes q WHERE q.turma_id = ? ORDER BY q.id DESC LIMIT 50');
        $st->execute([$t['id']]);
        $quizzes = array_map(function ($q) {
            $R = json_decode((string)$q['resumo'], true) ?: [];
            return ['id' => (int)$q['id'], 'codigo' => $q['codigo'], 'titulo' => $q['titulo'], 'abre' => $q['abre'], 'fecha' => $q['fecha'],
                    'aberto' => quizAberto($q), 'respostas' => (int)($R['n'] ?? 0), 'aula_id' => $q['aula_id'] === null ? null : (int)$q['aula_id']];
        }, $st->fetchAll());
        return ['turma' => turmaPublica($t), 'quizzes' => $quizzes, 'memoria' => turmaMemoria($t)];
    }
    case 'turma_memoria': {   // usado ao preparar a próxima aula da turma
        $u = usuarioAtual();
        $t = turmaDoUsuario($u, $in['id'] ?? 0);
        return ['turma' => turmaPublica($t), 'memoria' => turmaMemoria($t)];
    }
    case 'turma_aula_ligar': {   // a aula preparada passa a fazer parte do histórico da turma
        $u = usuarioAtual();
        $t = turmaDoUsuario($u, $in['turma_id'] ?? 0);
        $aid = (int)($in['aula_id'] ?? 0);
        $a = db()->prepare('SELECT id, titulo FROM aulas WHERE id = ? AND usuario_id = ?');
        $a->execute([$aid, $u['id']]);
        $aula = $a->fetch();
        if (!$aula) erro(404, 'Aula não encontrada.');
        $tema = txt($in['tema'] ?? '', 160); if ($tema === '') $tema = (string)$aula['titulo'];
        $dom = txt($in['domingo'] ?? '', 10);
        if ($dom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dom)) $dom = '';
        db()->prepare('INSERT INTO turma_aulas(turma_id, aula_id, domingo, tema, criado) VALUES(?,?,?,?,?)
                       ON CONFLICT(turma_id, aula_id) DO UPDATE SET tema = excluded.tema, domingo = COALESCE(NULLIF(excluded.domingo, \'\'), domingo)')
            ->execute([$t['id'], $aid, $dom ?: null, $tema, agora()]);
        return ['ok' => true];
    }
    case 'duvida_criar': {   // o professor anota uma dúvida da turma (ou guarda uma resposta aberta do quiz)
        $u = usuarioAtual();
        $t = turmaDoUsuario($u, $in['turma_id'] ?? 0);
        $texto = limparTextoAluno(txt($in['texto'] ?? '', 300));
        if (mb_strlen($texto) < 3) erro(400, 'Escreva a dúvida.');
        $origem = in_array($in['origem'] ?? '', ['quiz', 'professor', 'simulador'], true) ? $in['origem'] : 'professor';
        $n = db()->prepare("SELECT COUNT(*) FROM duvidas WHERE turma_id = ? AND status = 'aberta'"); $n->execute([$t['id']]);
        if ((int)$n->fetchColumn() >= 60) erro(400, 'Esta turma já tem muitas dúvidas abertas. Marque algumas como retomadas.');
        db()->prepare('INSERT INTO duvidas(turma_id, quiz_id, origem, texto, tema, criado) VALUES(?,?,?,?,?,?)')
            ->execute([$t['id'], null, $origem, $texto, txt($in['tema'] ?? '', 80) ?: null, agora()]);
        return ['id' => (int)db()->lastInsertId()];
    }
    case 'duvida_status': {
        $u = usuarioAtual();
        $st = db()->prepare('SELECT d.id, d.turma_id FROM duvidas d WHERE d.id = ?');
        $st->execute([(int)($in['id'] ?? 0)]);
        $d = $st->fetch();
        if (!$d) erro(404, 'Dúvida não encontrada.');
        turmaDoUsuario($u, $d['turma_id']);   // confere o dono
        $s = in_array($in['status'] ?? '', ['aberta', 'retomada', 'descartada'], true) ? $in['status'] : 'retomada';
        db()->prepare('UPDATE duvidas SET status = ? WHERE id = ?')->execute([$s, $d['id']]);
        return ['ok' => true];
    }
    }
    return executarQuiz($acao, $in);
}

// Texto escrito por aluno (pode ser menor de idade): tira links, e-mails e números longos (telefone, documento).
function limparTextoAluno($s) {
    $s = preg_replace('~https?://\S+|www\.\S+~iu', '[link removido]', $s);
    $s = preg_replace('/[^\s@]+@[^\s@]+\.[^\s@]+/u', '[e-mail removido]', $s);
    $s = preg_replace('/(?:\d[\s.\-()]*){8,}/u', '[número removido] ', $s);
    return trim(preg_replace('/\s+/u', ' ', $s));
}
