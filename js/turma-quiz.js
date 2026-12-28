// =====================================================================
// TEACHER EBD — Fase 1 (telas): painel do quiz, modal "Criar quiz da semana"
// e "Simulador de perguntas difíceis". Depende de js/turma.js (window.TEBDT).
// Só fala com a API pela ponte window.TEBD. Nenhum PHP aqui.
// =====================================================================
(function () {
  var T = window.TEBD;
  if (!T) return;
  var esc = T.esc, api = T.api, toast = T.toast, modal = T.modal, arr = T.arr;
  var S = window.TEBDT = window.TEBDT || {};
  var ABERTA_PADRAO = "O que ficou difícil ou que dúvida você ainda tem sobre a lição?";
  var PILOTO = "O quiz para alunos está em fase de teste e ainda não foi liberado para todos os professores. Em breve!";

  async function turmasAtivas() {
    try { var j = await api("turmas_minhas", {}); S.turmas = j.turmas || []; S.classes = j.classes || []; S.quizLiberado = !!j.quiz_liberado; return j; }
    catch (e) { return { turmas: S.turmas || [], quiz_liberado: S.quizLiberado }; }
  }

  // ---------------- Modal "Criar quiz da semana" ----------------
  window.TEBD_quiz = async function () {
    var data = T.data() || {};
    if (!data.A) { toast("Prepare a aula primeiro."); return; }
    await turmasAtivas();
    if (!S.quizLiberado) { modal('<h3>📲 Quiz da semana</h3><p>' + esc(PILOTO) + '</p><div class="row" style="margin-top:12px"><button class="btn" onclick="this.closest(\'.modal\').remove()">Entendi</button></div>'); return; }

    var ativ = (S.turmas || []).filter(function (t) { return t.ativa; });
    var selId = S.sel && S.sel.turma ? S.sel.turma.id : (ativ[0] ? ativ[0].id : "");
    var ps = arr(data.C && data.C.revisao).slice(0, 10).map(function (x) { return { p: x.p || "", opcoes: arr(x.opcoes).slice(0, 5).map(String), correta: +x.correta || 0 }; });
    if (!ps.length) ps = [{ p: "", opcoes: ["", ""], correta: 0 }];

    var checklist = '<div class="box" style="margin-top:14px"><b>Antes de enviar o link, confira:</b>' +
      '<ul class="clean" style="margin:8px 0 0">' +
      '<li>Envie só no grupo da sua turma — não publique o link aberto na internet nem em grupos de estranhos.</li>' +
      '<li>Alunos menores de idade: avise os pais/responsáveis que a turma vai responder um quiz da lição e peça a autorização deles (o quiz é anônimo e não pede nome).</li>' +
      '<li>Não peça o nome, telefone ou dados pessoais dos alunos — nem no apelido, nem na pergunta aberta.</li>' +
      '<li>Você é responsável pelo uso do link na sua turma; o app não envia nada por você.</li></ul>' +
      '<label class="aceite" style="margin-top:10px"><input type="checkbox" id="qConfirmo"> Li e confirmo</label></div>';

    var m = modal('<div class="row" style="justify-content:space-between"><h3 style="margin:0">📲 Quiz da semana</h3></div>' +
      '<label>Turma</label><select id="qTurma">' + ativ.map(function (t) { return '<option value="' + t.id + '"' + (String(t.id) === String(selId) ? " selected" : "") + ">" + esc(t.nome) + " (" + esc(t.classe) + ")</option>"; }).join("") + '<option value="__nova">➕ Criar turma rápido</option></select>' +
      '<label style="margin-top:10px">Título do quiz</label><input type="text" id="qTitulo" maxlength="120" value="' + esc(data.A.titulo || "Quiz da semana") + '">' +
      '<h4 style="margin:14px 0 2px">Perguntas (máx. 10)</h4><p class="muted" style="font-size:.84rem;margin:0 0 6px">Marque a opção certa. Edite ou remova à vontade.</p><div id="qPs"></div>' +
      '<button class="btn sm sec" id="qAddP" type="button" style="margin-top:4px">➕ Adicionar pergunta</button>' +
      '<label style="margin-top:14px">Pergunta aberta (o aluno escreve a dúvida)</label><textarea id="qAberta" maxlength="200">' + esc((data.C && data.C.quiz_aberta) || ABERTA_PADRAO) + '</textarea>' +
      '<label style="margin-top:10px">Prazo (dias até encerrar)</label><input type="number" id="qDias" min="1" max="14" value="7" style="max-width:120px">' +
      checklist +
      '<p class="err" id="qErr" style="display:none"></p>' +
      '<div class="row" style="margin-top:14px"><button class="btn" id="qOk" disabled>Criar quiz</button><button class="btn sec" id="qX">Cancelar</button></div>' +
      '<div id="qFeito"></div>');
    m.querySelector(".card").classList.add("wide");

    var cont = m.querySelector("#qPs");
    function sync() {
      cont.querySelectorAll("[data-pi]").forEach(function (card) {
        var pi = +card.getAttribute("data-pi");
        if (!ps[pi]) return;
        ps[pi].p = card.querySelector(".qp-t").value;
        ps[pi].opcoes = Array.prototype.map.call(card.querySelectorAll(".qp-o"), function (inp) { return inp.value; });
        var r = card.querySelector(".qp-c:checked");
        ps[pi].correta = r ? +r.value : 0;
      });
    }
    function renderPs() {
      cont.innerHTML = ps.map(function (p, i) {
        var ops = p.opcoes.map(function (o, j) {
          return '<div class="row" style="gap:8px;margin:4px 0"><input type="radio" class="qp-c" name="qc' + i + '" value="' + j + '"' + (j === p.correta ? " checked" : "") + ' style="width:auto">' +
            '<input type="text" class="qp-o" maxlength="160" value="' + esc(o) + '" placeholder="Opção ' + "ABCDE"[j] + '" style="flex:1">' +
            (p.opcoes.length > 2 ? '<button type="button" class="btn sm sec" data-delo="' + i + "," + j + '">✕</button>' : "") + "</div>";
        }).join("");
        return '<div class="qa" data-pi="' + i + '" style="padding:12px"><div class="row" style="justify-content:space-between"><b>Pergunta ' + (i + 1) + "</b>" +
          '<button type="button" class="btn sm sec" data-delp="' + i + '" style="color:#8a1c1c">🗑️ Remover</button></div>' +
          '<input type="text" class="qp-t" maxlength="300" value="' + esc(p.p) + '" placeholder="Texto da pergunta" style="margin:6px 0">' +
          ops + (p.opcoes.length < 5 ? '<button type="button" class="btn sm sec" data-addo="' + i + '">➕ Opção</button>' : "") + "</div>";
      }).join("");
    }
    renderPs();
    cont.addEventListener("click", function (e) {
      var b = e.target.closest("button"); if (!b) return;
      sync();
      if (b.hasAttribute("data-delp")) { if (ps.length > 1) ps.splice(+b.getAttribute("data-delp"), 1); }
      else if (b.hasAttribute("data-addo")) { var pi = +b.getAttribute("data-addo"); if (ps[pi].opcoes.length < 5) ps[pi].opcoes.push(""); }
      else if (b.hasAttribute("data-delo")) { var pr = b.getAttribute("data-delo").split(","), p2 = +pr[0], o2 = +pr[1]; if (ps[p2].opcoes.length > 2) { ps[p2].opcoes.splice(o2, 1); if (ps[p2].correta >= ps[p2].opcoes.length) ps[p2].correta = 0; } }
      else return;
      renderPs();
    });
    m.querySelector("#qAddP").onclick = function () { sync(); if (ps.length < 10) { ps.push({ p: "", opcoes: ["", ""], correta: 0 }); renderPs(); } };
    m.querySelector("#qConfirmo").onchange = function () { m.querySelector("#qOk").disabled = !this.checked; };
    m.querySelector("#qX").onclick = function () { m.remove(); };
    m.querySelector("#qTurma").onchange = function () {
      var sel = this;
      if (sel.value === "__nova") { sel.value = selId || ""; if (S.novaTurmaModal) S.novaTurmaModal(function (id) { turmasAtivas().then(function () { var o = document.createElement("option"); o.value = id; var t = (S.turmas || []).filter(function (x) { return String(x.id) === String(id); })[0]; o.textContent = t ? t.nome + " (" + t.classe + ")" : "Nova turma"; sel.insertBefore(o, sel.lastChild); sel.value = String(id); }); }); }
    };
    m.querySelector("#qOk").onclick = async function () {
      var b = this, err = m.querySelector("#qErr"); err.style.display = "none";
      var aulaId = T.aulaId();
      if (!aulaId) { err.style.display = "block"; err.textContent = "A aula ainda está salvando, tente em 2 segundos."; return; }
      sync();
      var turmaId = m.querySelector("#qTurma").value;
      if (!turmaId || turmaId === "__nova") { err.style.display = "block"; err.textContent = "Escolha uma turma."; return; }
      var perguntas = ps.map(function (p) { return { p: (p.p || "").trim(), opcoes: p.opcoes.map(function (o) { return (o || "").trim(); }).filter(Boolean), correta: p.correta }; });
      for (var i = 0; i < perguntas.length; i++) { if (!perguntas[i].p || perguntas[i].opcoes.length < 2) { err.style.display = "block"; err.textContent = "Confira a pergunta " + (i + 1) + ": precisa de texto e de 2 a 5 opções."; return; } }
      b.disabled = true; b.textContent = "Criando…";
      try {
        var j = await api("quiz_criar", { turma_id: turmaId, aula_id: aulaId, titulo: m.querySelector("#qTitulo").value.trim(), perguntas: perguntas, aberta: m.querySelector("#qAberta").value.trim(), dias: parseInt(m.querySelector("#qDias").value, 10) || 7 });
        mostrarFeito(m, j.codigo, m.querySelector("#qTitulo").value.trim());
      } catch (e) { err.style.display = "block"; err.textContent = e.message; b.disabled = false; b.textContent = "Criar quiz"; }
    };
  };

  function mostrarFeito(m, codigo, titulo) {
    var url = S.quizUrl(codigo);
    var card = m.querySelector(".card"), feito = m.querySelector("#qFeito"), btnRow = m.querySelector("#qX").parentNode;
    // Esconde o formulário; deixa só o cabeçalho, o resultado e os botões.
    Array.prototype.forEach.call(card.children, function (c, i) { if (i !== 0 && c !== feito && c !== btnRow) c.style.display = "none"; });
    m.querySelector("#qOk").style.display = "none";
    m.querySelector("#qX").textContent = "Fechar";
    m.querySelector("#qFeito").innerHTML = '<div class="box" style="margin-top:14px"><b>✅ Quiz criado!</b><p style="margin:6px 0">Mande este link no grupo da sua turma. Os alunos respondem pelo celular, sem cadastro.</p>' +
      '<input type="text" id="qUrl" readonly value="' + esc(url) + '" style="margin-bottom:8px">' +
      '<div class="row"><button class="btn sm" id="qCopy" type="button">🔗 Copiar link</button>' +
      '<button class="btn sm sec" id="qWa" type="button">📲 Mandar no grupo do WhatsApp</button></div></div>';
    m.querySelector("#qCopy").onclick = function () { var el = m.querySelector("#qUrl"); el.select(); if (navigator.clipboard) navigator.clipboard.writeText(url).then(function () { toast("Link copiado!"); }, function () {}); else { document.execCommand("copy"); toast("Link copiado!"); } };
    m.querySelector("#qWa").onclick = function () { window.open(S.quizWhatsUrl(titulo, url), "_blank", "noopener"); };
  }

  // ---------------- Painel do quiz ----------------
  S.abrirPainel = async function (quizId) {
    var v = document.querySelector("#viewTurmas");
    v.innerHTML = '<div class="card"><div class="loading"><div class="spinner"></div>Carregando painel…</div></div>';
    var j;
    try { j = await api("quiz_painel", { id: quizId }); } catch (e) { v.innerHTML = '<div class="card"><div class="err">' + esc(e.message) + "</div></div>"; return; }
    var q = j.quiz, part = j.participantes || [], total = j.total || 0;
    var head = '<div class="card"><button class="btn sm sec" data-act="abrir" data-id="' + q.turma_id + '">← Voltar à turma</button>' +
      '<h2 style="margin:10px 0 2px">' + esc(q.titulo || "Quiz") + "</h2>" +
      '<p class="muted" style="margin:0">Código ' + esc(q.codigo) + " · " + (q.aberto ? "aberto" : "encerrado") + "</p>" +
      '<div class="row" style="margin:12px 0 0">' +
      '<span class="pill">👥 ' + j.respostas + " resposta" + (j.respostas === 1 ? "" : "s") + "</span>" +
      '<span class="pill">🎯 média ' + (j.media == null ? "—" : j.media + "/" + total) + "</span></div>" +
      '<div class="row" style="margin-top:10px"><button class="btn sm sec" data-act="qlink" data-codigo="' + esc(q.codigo) + '">🔗 Copiar link</button>' +
      '<button class="btn sm sec" data-act="qwhats" data-codigo="' + esc(q.codigo) + '" data-titulo="' + esc(q.titulo || "") + '">📲 Mandar no grupo</button>' +
      '<button class="btn sm sec" id="pbFechar">' + (q.aberto ? "⏹️ Encerrar" : "▶️ Reabrir") + "</button></div>" +
      '<p class="muted" style="font-size:.82rem;margin:12px 0 0">As respostas são apagadas ' + (j.retencao_dias || 120) + " dias depois do fim do quiz; os números ficam.</p></div>";

    var porP = '<div class="card"><h3 class="sec-title" style="margin-top:0">Por pergunta</h3>' +
      (j.perguntas || []).map(barPergunta).join("") + "</div>";

    var listaPart = '<div class="card"><h3 class="sec-title" style="margin-top:0">Quem respondeu</h3>' +
      (part.length ? part.map(function (pa, i) {
        return '<div class="qa"><div class="row" style="justify-content:space-between"><b>' + esc(pa.apelido || "Anônimo") + '</b><span class="pill">' + pa.acertos + "/" + total + "</span></div>" +
          (pa.aberta ? '<div class="box" style="margin-top:6px">' + esc(pa.aberta) + '</div><button class="btn sm sec" data-gd="' + i + '" type="button">💾 Guardar como dúvida da turma</button>' : "") + "</div>";
      }).join("") : '<p class="muted">Ninguém respondeu ainda. Mande o link no grupo da turma.</p>') + "</div>";

    var temas = '<div class="card"><div class="row" style="justify-content:space-between"><h3 class="sec-title" style="margin:0">Dúvidas organizadas</h3>' +
      '<button class="btn sm" id="pbDuvidas" type="button">✨ Organizar dúvidas com IA</button></div><div id="pbTemas" style="margin-top:10px">' + temasHTML(j.duvidas_ia) + "</div></div>";

    v.innerHTML = head + porP + listaPart + temas;

    v.querySelector("#pbFechar").onclick = async function () { try { await api("quiz_fechar", { id: quizId, reabrir: !q.aberto }); toast("Pronto!"); S.abrirPainel(quizId); } catch (e) { toast(e.message); } };
    Array.prototype.forEach.call(v.querySelectorAll("[data-gd]"), function (btn) {
      btn.onclick = async function () {
        var pa = part[+btn.getAttribute("data-gd")];
        try { await api("duvida_criar", { turma_id: q.turma_id, texto: pa.aberta, origem: "quiz" }); btn.textContent = "✔ guardada"; btn.disabled = true; }
        catch (e) { toast(e.message); }
      };
    });
    v.querySelector("#pbDuvidas").onclick = async function () {
      var b = this; b.disabled = true; b.textContent = "Organizando…";
      try { var r = await api("quiz_duvidas_ia", { id: quizId }); v.querySelector("#pbTemas").innerHTML = temasHTML(r.temas, true); }
      catch (e) { v.querySelector("#pbTemas").innerHTML = '<div class="err">' + esc(e.message) + "</div>"; }
      b.disabled = false; b.textContent = "✨ Organizar dúvidas com IA";
    };
  };

  function barPergunta(p) {
    var total = (p.escolhas || []).reduce(function (s, n) { return s + (+n || 0); }, 0);
    var opts = (p.opcoes || []).map(function (o, j) {
      var n = (p.escolhas && p.escolhas[j]) || 0, cor = j === p.correta;
      var pw = total ? Math.round(100 * n / total) : 0;
      return '<div style="margin:4px 0"><div class="row" style="justify-content:space-between;gap:8px"><span>' + (cor ? "✅ " : "") + esc(o) + '</span><span class="muted">' + n + "</span></div>" +
        '<div style="background:#f0ece2;border-radius:6px;height:7px;overflow:hidden"><div style="background:' + (cor ? "var(--ok)" : "var(--muted)") + ";height:100%;width:" + pw + '%"></div></div></div>';
    }).join("");
    return '<div class="qa"><b>' + esc(p.p) + "</b>" +
      '<div class="muted" style="font-size:.84rem;margin:4px 0">' + (p.pct == null ? "sem respostas" : p.pct + "% acertaram") + "</div>" +
      '<div style="background:var(--soft);border-radius:8px;height:10px;overflow:hidden;margin-bottom:8px"><div style="background:var(--brand);height:100%;width:' + (p.pct || 0) + '%"></div></div>' + opts + "</div>";
  }
  function temasHTML(temas, novo) {
    temas = arr(temas);
    if (!temas.length) return '<p class="muted">' + (novo ? "A IA não encontrou dúvidas para organizar." : "Toque em “Organizar dúvidas com IA” para agrupar as respostas abertas em temas.") + "</p>";
    return temas.map(function (t) { return '<div class="qa"><b>' + esc(t.tema || "") + "</b>" + (t.quantos ? ' <span class="pill">' + t.quantos + "</span>" : "") + "<div>" + esc(t.resumo || "") + "</div></div>"; }).join("");
  }

  // ---------------- Simulador de perguntas difíceis ----------------
  window.TEBD_renderSimulador = function (painel) {
    if (!painel) return;
    painel.innerHTML = "<h2>🎯 Simulador de perguntas difíceis</h2>" +
      '<p class="muted">A IA faz o papel dos seus alunos e levanta perguntas difíceis sobre a lição; depois você responde e ela comenta a sua resposta.</p>' +
      '<button class="btn" id="simGerar" type="button">Gerar perguntas difíceis</button><div id="simErr"></div><div id="simLista" style="margin-top:14px"></div>';
    painel.querySelector("#simGerar").onclick = async function () {
      var b = this, err = painel.querySelector("#simErr"), lista = painel.querySelector("#simLista");
      err.innerHTML = "";
      if (!(T.data() || {}).A) { err.innerHTML = '<div class="faltam">⚠️ Espere a aula terminar de ser preparada. O simulador usa a lição.</div>'; return; }
      b.disabled = true; b.textContent = "Gerando…";
      try {
        var txt = await T.callAI([{ role: "user", content: T.ctx() + "\n\nTAREFA\nFaça o papel de alunos desta classe (idade e perfil acima). Escreva 6 perguntas difíceis, sinceras ou provocativas que esses alunos fariam sobre esta lição. Retorne este JSON: {\"perguntas\":[{\"pergunta\":\"\",\"por_que_e_dificil\":\"1 frase\"}]}" }], 2500, { tipo: "simulador" });
        var j = T.parseJSON(txt);
        lista.innerHTML = arr(j.perguntas).map(function (p, i) {
          return '<div class="qa" data-sim="' + i + '"><b>' + esc(p.pergunta) + "</b>" + (p.por_que_e_dificil ? '<div class="muted" style="font-size:.85rem;margin-top:2px">Por que é difícil: ' + esc(p.por_que_e_dificil) + "</div>" : "") +
            '<div style="margin-top:8px"><label style="font-size:.85rem">Sua resposta</label><textarea class="sim-r" maxlength="800" placeholder="Escreva como você responderia a este aluno"></textarea>' +
            '<div class="row" style="margin-top:6px"><button class="btn sm" type="button" data-coment="' + i + '">Pedir comentário</button>' +
            (S.sel && S.sel.turma ? '<button class="btn sm sec" type="button" data-simduv="' + i + '">💾 Guardar como dúvida da turma</button>' : "") + "</div>" +
            '<div class="sim-out"></div></div></div>';
        }).join("") || '<p class="muted">A IA não devolveu perguntas. Tente de novo.</p>';
        wireSim(lista, arr(j.perguntas));
      } catch (e) { err.innerHTML = '<div class="err">' + esc(e.message || "Não consegui gerar as perguntas.") + "</div>"; }
      b.disabled = false; b.textContent = "Gerar outras perguntas";
    };
  };

  function wireSim(lista, perguntas) {
    lista.addEventListener("click", async function (e) {
      var b = e.target.closest("button"); if (!b) return;
      var card = b.closest("[data-sim]"); if (!card) return;
      var idx = +card.getAttribute("data-sim"), p = perguntas[idx] || {};
      if (b.hasAttribute("data-simduv")) {
        if (!(S.sel && S.sel.turma)) { toast("Escolha uma turma na etapa 3 primeiro."); return; }
        try { await api("duvida_criar", { turma_id: S.sel.turma.id, texto: p.pergunta || "", origem: "simulador" }); b.textContent = "✔ guardada"; b.disabled = true; }
        catch (err) { toast(err.message); }
        return;
      }
      if (b.hasAttribute("data-coment")) {
        var resp = card.querySelector(".sim-r").value.trim();
        if (!resp) { toast("Escreva a sua resposta primeiro."); return; }
        var out = card.querySelector(".sim-out");
        b.disabled = true; b.textContent = "Pedindo…"; out.innerHTML = '<div class="loading"><div class="spinner"></div>Comentando…</div>';
        try {
          var txt = await T.callAI([{ role: "user", content: T.ctx() + "\n\nTAREFA\nUm aluno perguntou: \"" + (p.pergunta || "") + "\"\nRESPOSTA DO PROFESSOR: \"" + resp + "\"\nComente a resposta do professor com respeito. Retorne este JSON: {\"bom\":\"o que foi bom\",\"faltou\":\"o que faltou ou pode melhorar\",\"textos_de_apoio\":[\"referências bíblicas no formato Livro cap.vers\"],\"resposta_modelo\":\"resposta curta adequada à idade\"}" }], 2500, { tipo: "simulador" });
          var j = T.parseJSON(txt);
          out.innerHTML = (j.bom ? '<div class="box"><b>👍 O que foi bom:</b> ' + esc(j.bom) + "</div>" : "") +
            (j.faltou ? '<div class="box"><b>🧩 O que faltou:</b> ' + esc(j.faltou) + "</div>" : "") +
            (j.resposta_modelo ? '<div class="box"><b>💬 Resposta modelo:</b> ' + esc(j.resposta_modelo) + "</div>" : "") +
            (arr(j.textos_de_apoio).length ? '<div style="margin-top:8px"><b>📖 Textos de apoio</b><ul class="clean">' + arr(j.textos_de_apoio).map(function (r) { return '<li><span class="ref">' + esc(r) + "</span></li>"; }).join("") + "</ul></div>" : "");
          if (window.TEBD_refs) window.TEBD_refs(out);
        } catch (err2) { out.innerHTML = '<div class="err">' + esc(err2.message || "Não consegui comentar.") + "</div>"; }
        b.disabled = false; b.textContent = "Pedir comentário de novo";
      }
    });
  }
})();
