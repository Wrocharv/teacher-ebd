// =====================================================================
// TEACHER EBD — Fase 1 (telas): turmas, memória da turma e integração com a
// etapa "3. Personalize a aula". O painel do quiz, o modal "Criar quiz" e o
// simulador ficam em js/turma-quiz.js (carregado logo depois deste).
// Nada de PHP aqui: só fala com a API pela ponte window.TEBD.
// =====================================================================
(function () {
  var T = window.TEBD;
  if (!T) return;
  var esc = T.esc, api = T.api, toast = T.toast, modal = T.modal;
  var $ = function (s, el) { return (el || document).querySelector(s); };
  // Estado partilhado com js/turma-quiz.js
  var S = window.TEBDT = window.TEBDT || {};
  S.sel = S.sel || null;            // {turma, memoria} da turma escolhida na etapa 3
  S.ligadas = S.ligadas || {};      // aulas já ligadas à turma ("turmaId:aulaId")
  S.quizLiberado = false;           // modo piloto: só admin cria quiz até o dono liberar
  var SEL_KEY = "tebd_turma_sel";

  function getSel() { try { return localStorage.getItem(SEL_KEY) || ""; } catch (e) { return ""; } }
  function storeSel(v) { try { v ? localStorage.setItem(SEL_KEY, v) : localStorage.removeItem(SEL_KEY); } catch (e) {} }

  // Link público do quiz e mensagem pronta para o professor colar no grupo (o app NUNCA envia por ele).
  S.quizUrl = function (codigo) { return location.origin + location.pathname.replace(/[^/]*$/, "") + "quiz.html?c=" + encodeURIComponent(codigo); };
  S.quizWhatsUrl = function (titulo, url) {
    return "https://wa.me/?text=" + encodeURIComponent("📖 Quiz da semana — " + (titulo || "") +
      "\nResponda pelo celular, leva 3 minutos (não precisa de cadastro, só um apelido):\n" + url);
  };

  function optTexts(id) { return Array.prototype.map.call(document.querySelectorAll("#" + id + " option"), function (o) { return o.textContent; }); }
  function perfilTexto(t) {
    var p = [];
    if (t.faixa_etaria) p.push(t.faixa_etaria);
    if (t.qtd_alunos) p.push("cerca de " + t.qtd_alunos + " alunos");
    if (t.observacoes) p.push(t.observacoes);
    return p.join("; ");
  }
  async function fetchTurmas() {
    var j = await api("turmas_minhas", {});
    S.turmas = j.turmas || [];
    S.classes = j.classes || [];
    S.quizLiberado = !!j.quiz_liberado;
    return j;
  }

  // ---------------- ETAPA 3: escolher a turma ----------------
  function injectSec3() {
    var sec3 = $("#sec3");
    if (!sec3 || $("#tebdTurmaBox")) return;
    var grid = sec3.querySelector(".grid");
    var box = document.createElement("div");
    box.id = "tebdTurmaBox";
    box.style.margin = "0 0 16px";
    box.innerHTML = '<label>Turma</label><select id="tebdTurmaSel"><option value="">Nenhuma (aula avulsa)</option></select>' +
      '<p class="muted" style="font-size:.84rem;margin:6px 0 0">Escolha uma turma para a aula lembrar as dificuldades e dúvidas das aulas anteriores.</p>' +
      '<div id="tebdRetomada" class="box hidden" style="margin-top:12px"></div>';
    if (grid) sec3.insertBefore(box, grid); else sec3.appendChild(box);
    $("#tebdTurmaSel").onchange = onSelChange;
    // Popular a lista quando a etapa 3 aparecer (não há evento de login para isso).
    try {
      var obs = new MutationObserver(function () { if (!sec3.classList.contains("hidden")) loadTurmaSelect(); });
      obs.observe(sec3, { attributes: true, attributeFilter: ["class"] });
    } catch (e) {}
  }

  function onSelChange() {
    var sel = $("#tebdTurmaSel"), v = sel.value;
    if (v === "__nova") {
      sel.value = getSel() || "";
      novaTurmaModal(function (id) {
        storeSel(String(id));
        loadTurmaSelect().then(function () { var s = $("#tebdTurmaSel"); if (s) { s.value = String(id); selectTurma(id); } });
      });
      return;
    }
    selectTurma(v);
  }

  async function selectTurma(id) {
    if (!id) { S.sel = null; storeSel(""); renderRetomada(null); return; }
    var t = (S.turmas || []).filter(function (x) { return String(x.id) === String(id); })[0];
    if (!t) { S.sel = null; return; }
    T.setPerfil({ classe: t.classe, duracao: String(t.duracao), nivel: t.nivel, linha: t.linha, perfil: perfilTexto(t) });
    S.sel = { turma: t, memoria: null };
    storeSel(String(id));
    renderRetomada(null);
    try { var j = await api("turma_memoria", { id: t.id }); if (S.sel && String(S.sel.turma.id) === String(id)) { S.sel.memoria = j.memoria; renderRetomada(j.memoria); } } catch (e) {}
  }

  function renderRetomada(m) {
    var box = $("#tebdRetomada");
    if (!box) return;
    if (m && m.texto && m.texto.trim()) {
      box.innerHTML = "<b>🔁 Retomada:</b> a próxima aula vai começar retomando:<br>" + esc(m.texto).replace(/\n/g, "<br>");
      box.classList.remove("hidden");
    } else { box.innerHTML = ""; box.classList.add("hidden"); }
  }

  async function loadTurmaSelect() {
    var sel = $("#tebdTurmaSel");
    if (!sel || !T.me()) return;
    try { await fetchTurmas(); } catch (e) { return; }
    var ativ = (S.turmas || []).filter(function (t) { return t.ativa; });
    var cur = sel.value;
    sel.innerHTML = '<option value="">Nenhuma (aula avulsa)</option>' +
      ativ.map(function (t) { return '<option value="' + t.id + '">' + esc(t.nome) + " (" + esc(t.classe) + ")</option>"; }).join("") +
      '<option value="__nova">➕ Criar turma</option>';
    var stored = getSel();
    if (stored && ativ.some(function (t) { return String(t.id) === String(stored); })) {
      sel.value = stored;
      if (!S.sel || String(S.sel.turma.id) !== String(stored)) selectTurma(stored);
    } else if (cur && cur !== "__nova" && ativ.some(function (t) { return String(t.id) === String(cur); })) {
      sel.value = cur;
    } else { sel.value = ""; if (S.sel) selectTurma(""); }
  }

  // Texto acrescentado ao CONTEXTO DA AULA (logo depois de "Perfil da turma"). NÃO escapar: vai para a IA.
  window.TEBD_ctxExtra = function () {
    if (!S.sel || !S.sel.turma) return "";
    var t = S.sel.turma, s = "Turma: " + t.nome + " (" + t.classe + ")";
    var m = S.sel.memoria;
    if (m && m.texto && m.texto.trim()) {
      s += "\nMEMÓRIA DA TURMA (dificuldades e dúvidas das aulas anteriores):\n" + m.texto +
        "\nNo plano_aula, inclua uma etapa \"Retomada\" de 3 a 5 minutos logo depois da Introdução, retomando esses pontos (a soma dos minutos continua igual à duração).";
    }
    return s;
  };

  // A aula salva entra no histórico da turma — uma vez por aula.
  window.TEBD_onSalvo = async function (aulaId, data) {
    if (!S.sel || !S.sel.turma || !aulaId) return;
    var key = S.sel.turma.id + ":" + aulaId;
    if (S.ligadas[key]) return;
    S.ligadas[key] = true;
    try { await api("turma_aula_ligar", { turma_id: S.sel.turma.id, aula_id: aulaId, tema: (data && data.A && data.A.titulo) || "" }); }
    catch (e) { delete S.ligadas[key]; }
  };

  // ---------------- VIEW "Minhas turmas" (#viewTurmas) ----------------
  function view() { return $("#viewTurmas"); }
  function show(html) { view().innerHTML = html; }

  async function loadList() {
    show('<div class="card"><div class="loading"><div class="spinner"></div>Carregando turmas…</div></div>');
    var j;
    try { j = await fetchTurmas(); } catch (e) { show('<div class="card"><div class="err">' + esc(e.message) + "</div></div>"); return; }
    var ts = j.turmas || [];
    var cards = ts.length ? ts.map(turmaCard).join("") :
      '<p class="muted">Você ainda não tem turmas. Crie a primeira para a aula lembrar das dúvidas e dificuldades da sua classe.</p>';
    show('<div class="card"><div class="row" style="justify-content:space-between">' +
      '<div><h2 style="margin:0">🧑‍🏫 Minhas turmas</h2><p class="muted" style="margin:4px 0 0">Acompanhe cada classe: aulas, quizzes e dúvidas.</p></div>' +
      '<button class="btn" data-act="nova">➕ Nova turma</button></div>' +
      '<div style="margin-top:16px">' + cards + "</div></div>");
  }

  function turmaCard(t) {
    var tag = t.ativa ? "" : '<span class="pill" style="background:#efe8db;color:#6b7280">arquivada</span>';
    return '<div class="qa" style="padding:14px">' +
      '<div class="row" style="justify-content:space-between">' +
      '<div><b style="font-size:1.05rem">' + esc(t.nome) + "</b> " + tag +
      '<div class="muted" style="font-size:.9rem;margin-top:2px">' + esc(t.classe) + (t.faixa_etaria ? " · " + esc(t.faixa_etaria) : "") + "</div></div>" +
      '<button class="btn sm" data-act="abrir" data-id="' + t.id + '">Abrir turma</button></div>' +
      '<div style="margin-top:8px">' +
      '<span class="pill">📚 ' + t.n_aulas + " aula" + (t.n_aulas === 1 ? "" : "s") + "</span>" +
      '<span class="pill">📲 ' + t.n_quizzes + " quiz" + (t.n_quizzes === 1 ? "" : "zes") + "</span>" +
      '<span class="pill" style="background:#fdf0dc;color:#8a5a12">❓ ' + t.n_duvidas + " dúvida" + (t.n_duvidas === 1 ? "" : "s") + " aberta" + (t.n_duvidas === 1 ? "" : "s") + "</span>" +
      "</div></div>";
  }

  async function openTurma(id) {
    S.currentTurma = id;
    show('<div class="card"><div class="loading"><div class="spinner"></div>Abrindo…</div></div>');
    var j;
    try { j = await api("turma_abrir", { id: id }); } catch (e) { show('<div class="card"><div class="err">' + esc(e.message) + "</div></div>"); return; }
    var t = j.turma, qs = j.quizzes || [], m = j.memoria || {};
    var det = [];
    if (t.faixa_etaria) det.push("Faixa etária: " + esc(t.faixa_etaria));
    if (t.qtd_alunos) det.push("Cerca de " + t.qtd_alunos + " alunos");
    if (t.duracao) det.push("Aula de " + t.duracao + " min");
    if (t.nivel) det.push(esc(t.nivel));
    if (t.linha) det.push(esc(t.linha));
    var head = '<div class="card"><div class="row" style="justify-content:space-between">' +
      '<div><button class="btn sm sec" data-act="lista">← Minhas turmas</button></div>' +
      '<div class="row"><button class="btn sm sec" data-act="editar" data-id="' + t.id + '">✏️ Editar</button>' +
      '<button class="btn sm sec" data-act="arquivar" data-id="' + t.id + '" data-ativa="' + (t.ativa ? 1 : 0) + '">' + (t.ativa ? "📦 Arquivar" : "♻️ Reativar") + "</button>" +
      '<button class="btn sm sec" data-act="apagar" data-id="' + t.id + '" style="color:#8a1c1c">🗑️ Apagar</button></div></div>' +
      "<h2 style=\"margin:10px 0 2px\">" + esc(t.nome) + "</h2>" +
      '<p class="muted" style="margin:0">' + esc(t.classe) + (det.length ? " · " + det.join(" · ") : "") + "</p>" +
      (t.observacoes ? '<div class="box" style="margin-top:10px">' + esc(t.observacoes) + "</div>" : "") +
      '<div class="row" style="margin-top:14px"><button class="btn" data-act="preparar" data-id="' + t.id + '">✨ Preparar próxima aula desta turma</button></div></div>';

    var quizHtml = '<div class="card"><h3 class="sec-title" style="margin-top:0">📲 Quizzes da turma</h3>' +
      (qs.length ? qs.map(quizRow).join("") : '<p class="muted">Nenhum quiz ainda. Prepare uma aula, abra a aba <b>Perguntas</b> e toque em <b>Criar quiz da semana</b>.</p>') + "</div>";

    show(head + quizHtml + memoriaBloco(m, t.id));
  }

  function quizRow(q) {
    var st = q.aberto ? '<span class="pill" style="background:#e8f3ec;color:#2f7a4f">aberto</span>' : '<span class="pill" style="background:#efe8db;color:#6b7280">encerrado</span>';
    return '<div class="qa" style="padding:12px"><div class="row" style="justify-content:space-between">' +
      "<div><b>" + esc(q.titulo || "Quiz") + "</b> " + st +
      '<div class="muted" style="font-size:.86rem;margin-top:2px">' + q.respostas + " resposta" + (q.respostas === 1 ? "" : "s") + " · código " + esc(q.codigo) + "</div></div></div>" +
      '<div class="row" style="margin-top:8px">' +
      '<button class="btn sm sec" data-act="qpainel" data-qid="' + q.id + '">📊 Ver painel</button>' +
      '<button class="btn sm sec" data-act="qlink" data-codigo="' + esc(q.codigo) + '">🔗 Copiar link</button>' +
      '<button class="btn sm sec" data-act="qwhats" data-codigo="' + esc(q.codigo) + '" data-titulo="' + esc(q.titulo || "") + '">📲 Mandar no grupo</button>' +
      '<button class="btn sm sec" data-act="qfechar" data-qid="' + q.id + '" data-reabrir="' + (q.aberto ? 0 : 1) + '">' + (q.aberto ? "⏹️ Encerrar" : "▶️ Reabrir") + "</button></div></div>";
  }

  function memoriaBloco(m, tid) {
    var h = '<div class="card"><h3 class="sec-title" style="margin-top:0">🧠 Memória da turma</h3>';
    var aulas = m.aulas || [], dif = m.dificeis || [], duv = m.duvidas || [];
    h += '<h4 style="margin:8px 0 4px">Aulas dadas</h4>' + (aulas.length ? '<ul class="clean">' + aulas.map(function (a) { return "<li>" + (a.domingo ? esc(a.domingo) + " — " : "") + esc(a.tema || "Aula") + "</li>"; }).join("") + "</ul>" : '<p class="muted">Nenhuma aula ligada ainda.</p>');
    h += '<h4 style="margin:12px 0 4px">Perguntas com mais erros</h4>' + (dif.length ? dif.map(function (d) { return '<div class="qa"><b>' + d.acerto + "% acertaram</b> — " + esc(d.pergunta) + '<div class="muted" style="font-size:.84rem">' + esc(d.aula || "") + " · " + d.respostas + " respostas</div></div>"; }).join("") : '<p class="muted">Sem dados de quiz ainda.</p>');
    h += '<div class="row" style="justify-content:space-between;margin:12px 0 4px"><h4 style="margin:0">Dúvidas abertas</h4><button class="btn sm sec" data-act="dnova" data-tid="' + tid + '">✏️ Anotar uma dúvida</button></div>';
    h += duv.length ? duv.map(function (d) {
      return '<div class="qa"><div>' + (d.tema ? "<b>" + esc(d.tema) + ":</b> " : "") + esc(d.texto) + ' <span class="pill" style="background:#f3f0e8;color:#6b7280">' + esc(d.origem || "") + "</span></div>" +
        '<div class="row" style="margin-top:6px"><button class="btn sm" data-act="dretomada" data-did="' + d.id + '">✔ retomada</button>' +
        '<button class="btn sm sec" data-act="ddescartar" data-did="' + d.id + '">descartar</button></div></div>';
    }).join("") : '<p class="muted">Nenhuma dúvida aberta.</p>';
    return h + "</div>";
  }

  // ---------------- Criar / editar turma ----------------
  function formHTML(t) {
    t = t || {};
    var classes = (S.classes && S.classes.length) ? S.classes : [t.classe || "Adultos"];
    var opt = function (list, val) { return list.map(function (x) { return '<option' + (x === val ? " selected" : "") + ">" + esc(x) + "</option>"; }).join(""); };
    var durs = [30, 45, 60, 90];
    return '<label>Nome da turma</label><input type="text" id="tfNome" maxlength="60" value="' + esc(t.nome || "") + '" placeholder="Ex.: Jovens — domingo de manhã">' +
      '<label>Classe</label><select id="tfClasse">' + opt(classes, t.classe) + "</select>" +
      '<label>Faixa etária (opcional)</label><input type="text" id="tfFaixa" maxlength="40" value="' + esc(t.faixa_etaria || "") + '" placeholder="Ex.: 15 a 17 anos">' +
      '<label>Profundidade</label><select id="tfNivel"><option value=""' + (!t.nivel ? " selected" : "") + ">(usar a do app)</option>" + opt(optTexts("nivel"), t.nivel) + "</select>" +
      '<label>Nº aproximado de alunos (opcional)</label><input type="number" id="tfQtd" min="1" max="999" value="' + (t.qtd_alunos || "") + '">' +
      '<label>Duração da aula</label><select id="tfDur">' + durs.map(function (d) { return '<option value="' + d + '"' + ((+t.duracao || 45) === d ? " selected" : "") + ">" + d + " minutos</option>"; }).join("") + "</select>" +
      '<label>Linha teológica</label><select id="tfLinha"><option value=""' + (!t.linha ? " selected" : "") + ">(usar a do app)</option>" + opt(optTexts("linha"), t.linha) + "</select>" +
      '<label>Observações (opcional)</label><textarea id="tfObs" maxlength="400" placeholder="Ex.: muitos novos convertidos; turma participativa">' + esc(t.observacoes || "") + "</textarea>" +
      '<p class="muted" style="font-size:.84rem;margin:6px 0 0">⚠️ Não escreva nomes de alunos nem dados pessoais (telefone, endereço, situação de alguém).</p>';
  }
  function lerForm(box) {
    return {
      nome: box.querySelector("#tfNome").value.trim(),
      classe: box.querySelector("#tfClasse").value,
      faixa_etaria: box.querySelector("#tfFaixa").value.trim(),
      nivel: box.querySelector("#tfNivel").value,
      qtd_alunos: parseInt(box.querySelector("#tfQtd").value, 10) || 0,
      duracao: parseInt(box.querySelector("#tfDur").value, 10) || 45,
      linha: box.querySelector("#tfLinha").value,
      observacoes: box.querySelector("#tfObs").value.trim()
    };
  }

  async function ensureClasses() { if (!S.classes || !S.classes.length) { try { await fetchTurmas(); } catch (e) {} } }

  async function novaTurmaModal(onCreated) {
    await ensureClasses();
    var m = modal('<h3>➕ Nova turma</h3>' + formHTML(null) +
      '<p class="err" id="tfErr" style="display:none"></p><div class="row" style="margin-top:14px"><button class="btn" id="tfOk">Criar turma</button><button class="btn sec" id="tfX">Cancelar</button></div>');
    m.querySelector("#tfX").onclick = function () { m.remove(); };
    m.querySelector("#tfOk").onclick = async function () {
      var b = m.querySelector("#tfOk"), err = m.querySelector("#tfErr");
      var dados = lerForm(m);
      if (dados.nome.length < 2) { err.style.display = "block"; err.textContent = "Dê um nome para a turma."; return; }
      b.disabled = true; b.textContent = "Criando…";
      try {
        var j = await api("turma_criar", dados);
        m.remove(); toast("Turma criada!");
        if (onCreated) onCreated(j.id);
      } catch (e) { err.style.display = "block"; err.textContent = e.message; b.disabled = false; b.textContent = "Criar turma"; }
    };
  }
  S.novaTurmaModal = novaTurmaModal;

  async function editTurmaModal(id) {
    await ensureClasses();
    var t = (S.turmas || []).filter(function (x) { return String(x.id) === String(id); })[0];
    if (!t) { try { var j = await api("turma_abrir", { id: id }); t = j.turma; } catch (e) { toast(e.message); return; } }
    var m = modal('<h3>✏️ Editar turma</h3>' + formHTML(t) +
      '<p class="err" id="tfErr" style="display:none"></p><div class="row" style="margin-top:14px"><button class="btn" id="tfOk">Salvar</button><button class="btn sec" id="tfX">Cancelar</button></div>');
    m.querySelector("#tfX").onclick = function () { m.remove(); };
    m.querySelector("#tfOk").onclick = async function () {
      var b = m.querySelector("#tfOk"), err = m.querySelector("#tfErr");
      var dados = lerForm(m); dados.id = id;
      if (dados.nome.length < 2) { err.style.display = "block"; err.textContent = "Dê um nome para a turma."; return; }
      b.disabled = true; b.textContent = "Salvando…";
      try { await api("turma_editar", dados); m.remove(); toast("Turma salva!"); openTurma(id); }
      catch (e) { err.style.display = "block"; err.textContent = e.message; b.disabled = false; b.textContent = "Salvar"; }
    };
  }

  async function anotarDuvidaModal(tid) {
    var m = modal('<h3>✏️ Anotar uma dúvida da turma</h3><label>Dúvida ou dificuldade</label>' +
      '<textarea id="dvT" maxlength="300" placeholder="Ex.: a turma ficou com dúvida sobre a diferença entre fé e presunção"></textarea>' +
      '<p class="muted" style="font-size:.84rem">Não escreva nomes de alunos.</p><p class="err" id="dvErr" style="display:none"></p>' +
      '<div class="row" style="margin-top:12px"><button class="btn" id="dvOk">Salvar dúvida</button><button class="btn sec" id="dvX">Cancelar</button></div>');
    m.querySelector("#dvX").onclick = function () { m.remove(); };
    m.querySelector("#dvOk").onclick = async function () {
      var txt = m.querySelector("#dvT").value.trim(), err = m.querySelector("#dvErr");
      if (txt.length < 3) { err.style.display = "block"; err.textContent = "Escreva a dúvida."; return; }
      try { await api("duvida_criar", { turma_id: tid, texto: txt, origem: "professor" }); m.remove(); toast("Dúvida anotada!"); openTurma(tid); }
      catch (e) { err.style.display = "block"; err.textContent = e.message; }
    };
  }

  // ---------------- Delegação de cliques em #viewTurmas ----------------
  function onClick(e) {
    var b = e.target.closest("[data-act]");
    if (!b || !view().contains(b)) return;
    var act = b.getAttribute("data-act"), id = b.getAttribute("data-id"), qid = b.getAttribute("data-qid");
    if (act === "nova") return novaTurmaModal(function (nid) { storeSel(String(nid)); openTurma(nid); });
    if (act === "lista") return loadList();
    if (act === "abrir") return openTurma(id);
    if (act === "editar") return editTurmaModal(id);
    if (act === "preparar") { storeSel(String(id)); selectTurma(id); T.showView("preparar"); return; }
    if (act === "dnova") return anotarDuvidaModal(b.getAttribute("data-tid"));
    if (act === "arquivar") {
      return (async function () {
        try { await api("turma_editar", Object.assign(turmaById(id) || {}, { id: id, ativa: b.getAttribute("data-ativa") === "1" ? 0 : 1 })); openTurma(id); }
        catch (e) { toast(e.message); }
      })();
    }
    if (act === "apagar") {
      if (b.dataset.sure !== "1") { b.dataset.sure = "1"; b.textContent = "Apagar mesmo? (apaga quizzes e dúvidas)"; return; }
      return (async function () { try { await api("turma_apagar", { id: id }); toast("Turma apagada."); storeSel(""); S.sel = null; loadList(); } catch (e) { toast(e.message); } })();
    }
    if (act === "dretomada" || act === "ddescartar") {
      var did = b.getAttribute("data-did");
      return (async function () {
        try { await api("duvida_status", { id: did, status: act === "dretomada" ? "retomada" : "descartada" }); b.closest(".qa").style.opacity = ".4"; b.parentNode.innerHTML = '<span class="muted">' + (act === "dretomada" ? "marcada como retomada" : "descartada") + "</span>"; }
        catch (e) { toast(e.message); }
      })();
    }
    if (act === "qpainel") return S.abrirPainel && S.abrirPainel(qid);
    if (act === "qlink") {
      var url = S.quizUrl(b.getAttribute("data-codigo"));
      if (navigator.clipboard) navigator.clipboard.writeText(url).then(function () { toast("Link copiado!"); }, function () { toast(url); });
      else toast(url);
      return;
    }
    if (act === "qwhats") { window.open(S.quizWhatsUrl(b.getAttribute("data-titulo"), S.quizUrl(b.getAttribute("data-codigo"))), "_blank", "noopener"); return; }
    if (act === "qfechar") {
      return (async function () { try { await api("quiz_fechar", { id: qid, reabrir: b.getAttribute("data-reabrir") === "1" }); toast("Pronto!"); if (S.currentTurma) openTurma(S.currentTurma); } catch (e) { toast(e.message); } })();
    }
  }
  function turmaById(id) { var t = (S.turmas || []).filter(function (x) { return String(x.id) === String(id); })[0]; if (!t) return null; return { nome: t.nome, classe: t.classe, faixa_etaria: t.faixa_etaria, nivel: t.nivel, qtd_alunos: t.qtd_alunos, duracao: t.duracao, linha: t.linha, observacoes: t.observacoes }; }

  S.openTurma = openTurma;   // usado pelo painel (js/turma-quiz.js) para voltar à turma

  // ---------------- Troca de tela ----------------
  window.TEBD_onView = function (v) {
    if (v === "turmas") loadList();
    else if (v === "preparar") loadTurmaSelect();
  };

  injectSec3();
  view().addEventListener("click", onClick);
})();
