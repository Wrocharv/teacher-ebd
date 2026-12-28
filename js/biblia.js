// =====================================================================
// TEACHER EBD — conferência das referências bíblicas (no navegador, custo zero)
// - Tabela dos 66 livros com o número de versículos de cada capítulo
//   (contagem da versificação tradicional; tolera +1 versículo por diferença de edição).
// - Referência que NÃO existe (ex.: João 22.5) aparece em vermelho e não vai para a tela de apresentação.
// - Referência válida vira link "conferir" para a Bíblia online (Almeida Revista e Corrigida).
// =====================================================================
(function(){
const LIVROS=[["Gênesis",["gn","gen","genesis"],[31,25,24,26,32,22,24,22,29,32,32,20,18,24,21,16,27,33,38,18,34,24,20,67,34,35,46,22,35,43,55,32,20,31,29,43,36,30,23,23,57,38,34,34,28,34,31,22,33,26]],["Êxodo",["ex","exo","exodo"],[22,25,22,31,23,30,25,32,35,29,10,51,22,31,27,36,16,27,25,26,36,31,33,18,40,37,21,43,46,38,18,35,23,35,35,38,29,31,43,38]],["Levítico",["lv","lev","levitico"],[17,16,17,35,19,30,38,36,24,20,47,8,59,57,33,34,16,30,37,27,24,33,44,23,55,46,34]],["Números",["nm","num","numeros"],[54,34,51,49,31,27,89,26,23,36,35,16,33,45,41,50,13,32,22,29,35,41,30,25,18,65,23,31,40,16,54,42,56,29,34,13]],["Deuteronômio",["dt","deut","deuteronomio"],[46,37,29,49,33,25,26,20,29,22,32,32,18,29,23,22,20,22,21,20,23,30,25,22,19,19,26,68,29,20,30,52,29,12]],["Josué",["js","jos","josue"],[18,24,17,24,15,27,26,35,27,43,23,24,33,15,63,10,18,28,51,9,45,34,16,33]],["Juízes",["jz","jui","juizes"],[36,23,31,24,31,40,25,35,57,18,40,15,25,20,20,31,13,31,30,48,25]],["Rute",["rt","rute"],[22,23,18,22]],["1 Samuel",["1sm","1sam","1samuel"],[28,36,21,22,12,21,17,22,27,27,15,25,23,52,35,23,58,30,24,42,15,23,29,22,44,25,12,25,11,31,13]],["2 Samuel",["2sm","2sam","2samuel"],[27,32,39,12,25,23,29,18,13,19,27,31,39,33,37,23,29,33,43,26,22,51,39,25]],["1 Reis",["1rs","1re","1reis"],[53,46,28,34,18,38,51,66,28,29,43,33,34,31,34,34,24,46,21,43,29,53]],["2 Reis",["2rs","2re","2reis"],[18,25,27,44,27,33,20,29,37,36,21,21,25,29,38,20,41,37,37,21,26,20,37,20,30]],["1 Crônicas",["1cr","1cro","1cronicas"],[54,55,24,43,26,81,40,40,44,14,47,40,14,17,29,43,27,17,19,8,30,19,32,31,31,32,34,21,30]],["2 Crônicas",["2cr","2cro","2cronicas"],[17,18,17,22,14,42,22,18,31,19,23,16,22,15,19,14,19,34,11,37,20,12,21,27,28,23,9,27,36,27,21,33,25,33,27,23]],["Esdras",["ed","esd","esdras"],[11,70,13,24,17,22,28,36,15,44]],["Neemias",["ne","nee","neemias"],[11,20,32,23,19,19,73,18,38,39,36,47,31]],["Ester",["et","est","ester"],[22,23,15,17,14,14,10,17,32,3]],["Jó",["jó"],[22,13,26,21,27,30,21,22,35,22,20,25,28,22,35,22,16,21,29,29,34,30,17,25,6,14,23,28,25,31,40,22,33,37,16,33,24,41,30,24,34,17]],["Salmos",["sl","sal","salmo","salmos"],[6,12,8,8,12,10,17,9,20,18,7,8,6,7,5,11,15,50,14,9,13,31,6,10,22,12,14,9,11,12,24,11,22,22,28,12,40,22,13,17,13,11,5,26,17,11,9,14,20,23,19,9,6,7,23,13,11,11,17,12,8,12,11,10,13,20,7,35,36,5,24,20,28,23,10,12,20,72,13,19,16,8,18,12,13,17,7,18,52,17,16,15,5,23,11,13,12,9,9,5,8,28,22,35,45,48,43,13,31,7,10,10,9,8,18,19,2,29,176,7,8,9,4,8,5,6,5,6,8,8,3,18,3,3,21,26,9,8,24,13,10,7,12,15,21,10,20,14,9,6]],["Provérbios",["pv","pr","prov","proverbios"],[33,22,35,27,23,35,27,36,18,32,31,28,25,35,33,33,28,24,29,30,31,29,35,34,28,28,27,28,27,33,31]],["Eclesiastes",["ec","ecl","eclesiastes"],[18,26,22,16,20,12,29,17,18,20,10,14]],["Cânticos",["ct","can","cantico","canticos","cantares","cantaresdesalomao","canticodoscanticos"],[17,17,11,16,16,13,13,14]],["Isaías",["is","isa","isaias"],[31,22,26,6,30,13,25,22,21,34,16,6,22,32,9,14,14,7,25,6,17,25,18,23,12,21,13,29,24,33,9,20,24,17,10,22,38,22,8,31,29,25,28,28,25,13,15,22,26,11,23,15,12,17,13,12,21,14,21,22,11,12,19,12,25,24]],["Jeremias",["jr","jer","jeremias"],[19,37,25,31,31,30,34,22,26,25,23,17,27,22,21,21,27,23,15,18,14,30,40,10,38,24,22,17,32,24,40,44,26,22,19,32,21,28,18,16,18,22,13,30,5,28,7,47,39,46,64,34]],["Lamentações",["lm","lam","lamentacoes","lamentacoesdejeremias"],[22,22,66,22,22]],["Ezequiel",["ez","eze","ezequiel"],[28,10,27,17,17,14,27,18,11,22,25,28,23,23,8,63,24,32,14,49,32,31,49,27,17,21,36,26,21,26,18,32,33,31,15,38,28,23,29,49,26,20,27,31,25,24,23,35]],["Daniel",["dn","dan","daniel"],[21,49,30,37,31,28,28,27,27,21,45,13]],["Oseias",["os","ose","oseias"],[11,23,5,19,15,11,16,14,17,15,12,14,16,9]],["Joel",["jl","joel"],[20,32,21]],["Amós",["am","amos"],[15,16,15,13,27,14,17,14,15]],["Obadias",["ob","obd","obadias","abdias"],[21]],["Jonas",["jn","jon","jonas"],[17,10,10,11]],["Miqueias",["mq","miq","miqueias"],[16,13,12,13,15,16,20]],["Naum",["na","naum"],[15,13,19]],["Habacuque",["hc","hab","habacuque"],[17,20,19]],["Sofonias",["sf","sof","sofonias"],[18,15,20]],["Ageu",["ag","ageu"],[15,23]],["Zacarias",["zc","zac","zacarias"],[21,13,10,14,11,15,14,23,17,12,17,14,9,21]],["Malaquias",["ml","mal","malaquias"],[14,17,18,6]],["Mateus",["mt","mat","mateus"],[25,23,17,25,48,34,29,34,38,42,30,50,58,36,39,28,27,35,30,34,46,46,39,51,46,75,66,20]],["Marcos",["mc","mr","mar","marcos"],[45,28,35,41,43,56,37,38,50,52,33,44,37,72,47,20]],["Lucas",["lc","luc","lucas"],[80,52,38,44,39,49,50,56,62,42,54,59,35,35,32,31,37,43,48,47,38,71,56,53]],["João",["jo","joao"],[51,25,36,54,47,71,53,59,41,42,57,50,38,31,27,33,26,40,42,31,25]],["Atos",["at","atos","atosdosapostolos"],[26,47,26,37,42,15,60,40,43,48,30,25,52,28,41,40,34,28,41,38,40,30,35,27,27,32,44,31]],["Romanos",["rm","rom","romanos"],[32,29,31,25,21,23,25,39,33,21,36,21,14,23,33,27]],["1 Coríntios",["1co","1cor","1corintios"],[31,16,23,21,13,20,40,13,27,33,34,31,13,40,58,24]],["2 Coríntios",["2co","2cor","2corintios"],[24,17,18,18,21,18,16,24,15,18,33,21,14]],["Gálatas",["gl","gal","galatas"],[24,21,29,31,26,18]],["Efésios",["ef","efe","efesios"],[23,22,21,32,33,24]],["Filipenses",["fp","fl","fil","filipenses"],[30,30,21,23]],["Colossenses",["cl","col","colossenses"],[29,23,25,18]],["1 Tessalonicenses",["1ts","1tes","1tessalonicenses"],[10,20,13,18,28]],["2 Tessalonicenses",["2ts","2tes","2tessalonicenses"],[12,17,18]],["1 Timóteo",["1tm","1tim","1timoteo"],[20,15,16,16,25,21]],["2 Timóteo",["2tm","2tim","2timoteo"],[18,26,17,22]],["Tito",["tt","tit","tito"],[16,15,15]],["Filemom",["fm","flm","filemom","filemon"],[25]],["Hebreus",["hb","heb","hebreus"],[14,18,19,16,14,20,28,13,28,39,40,29,25]],["Tiago",["tg","tia","tiago"],[27,26,18,17,20]],["1 Pedro",["1pe","1pd","1ped","1pedro"],[25,25,22,19,14]],["2 Pedro",["2pe","2pd","2ped","2pedro"],[21,22,18]],["1 João",["1jo","1joao"],[10,29,24,21,21]],["2 João",["2jo","2joao"],[13]],["3 João",["3jo","3joao"],[14]],["Judas",["jd","jud","judas"],[25]],["Apocalipse",["ap","apc","apoc","apocalipse"],[20,29,22,11,14,17,17,13,21,11,19,17,18,20,8,21,18,24,21,15,27,21]]];
const semAcento=s=>s.normalize("NFD").replace(/[̀-ͯ]/g,"");
const MAPA={};
LIVROS.forEach((l,i)=>{l[1].forEach(a=>{MAPA[a]=i});MAPA[semAcento(l[0].toLowerCase()).replace(/\s+/g,"")]=i});
// Acha o livro pelo texto escrito (aceita "1 Sm", "I Samuel", "1º Samuel", "Jó" x "Jo"=João).
function livroDe(raw){
  let s=raw.trim().toLowerCase().replace(/\.$/,"");
  if(/^j[óò]$|^j[óò]\b/.test(s))return 17;   // Jó (com acento) ≠ Jo (João)
  s=s.replace(/^(iii|ii|i)\s+(?=[a-zà-ú])/,m=>({"i":"1","ii":"2","iii":"3"})[m.trim()]);
  s=s.replace(/^([1-3])\s*[ºª°oa]?\s*/,"$1");
  s=semAcento(s).replace(/[\s.]+/g,"");
  return MAPA.hasOwnProperty(s)?MAPA[s]:-1;
}
// Ex.: "Jo 3.16", "João 3:16-18", "1 Co 13", "Sl 23.1,4"
const RE=/((?:[1-3]\s*[ºª°]?\s*|I{1,3}\s+)?[A-ZÀ-Ú][a-zà-ú]{1,}\.?(?:\s+(?:dos|de|das)\s+[A-Za-zà-ú]+)?)\s*(\d{1,3})(?:\s*[.:]\s*(\d{1,3})(?:\s*[-–]\s*(\d{1,3}))?((?:\s*,\s*\d{1,3}(?:\s*[-–]\s*\d{1,3})?)*))?/g;
function conferir(m){
  const i=livroDe(m[1]);if(i<0)return null;
  const caps=LIVROS[i][2];let cap=+m[2],v1=m[3]?+m[3]:null,v2=m[4]?+m[4]:null;
  if(caps.length===1&&!v1&&cap>1){v1=cap;cap=1}   // livro de 1 capítulo: "Jd 24" = Judas 1.24
  const nomeCap=`${LIVROS[i][0]} ${cap}`;
  let ok=cap>=1&&cap<=caps.length,motivo=ok?"":`${LIVROS[i][0]} tem ${caps.length} capítulo${caps.length>1?"s":""}`;
  const extra=m[5]?m[5].split(",").map(x=>x.trim()).filter(Boolean).flatMap(x=>x.split(/[-–]/).map(Number)):[];
  if(ok)for(const v of [v1,v2,...extra].filter(x=>x!=null)){
    if(v<1||v>caps[cap-1]+1){ok=false;motivo=`${nomeCap} tem ${caps[cap-1]} versículos`;break}
  }
  if(ok&&v1&&v2&&v2<v1){ok=false;motivo="intervalo de versículos invertido"}
  const busca=`${LIVROS[i][0]} ${cap}${v1?":"+v1+(v2?"-"+v2:""):""}`;
  return {ok,motivo,livro:LIVROS[i][0],cap,v1,v2,link:"https://www.biblegateway.com/passage/?search="+encodeURIComponent(busca)+"&version=ARC"};
}
// Todas as referências encontradas num texto. soVers=true: em texto corrido, só "cap.vers" (evita falso alarme).
function achar(texto,soVers){
  const out=[];RE.lastIndex=0;let m;
  while((m=RE.exec(texto))){
    if(soVers&&!m[3])continue;
    const r=conferir(m);if(r){r.ini=m.index;r.fim=m.index+m[0].length;r.txt=m[0];out.push(r)}
  }
  return out;
}
// true = a referência (campo "ref") cita algo que não existe na Bíblia
window.TEBD_refInvalida=ref=>achar(String(ref||""),false).some(r=>!r.ok);
window.TEBD_biblia={achar,livroDe,conferir:t=>achar(String(t||""),false)};

// Marca as referências dentro de um painel já desenhado
const PULAR=new Set(["SCRIPT","STYLE","TEXTAREA","INPUT","SELECT","BUTTON","A","OPTION"]);
function estilo(){
  if(document.getElementById("tebd-biblia-css"))return;
  const st=document.createElement("style");st.id="tebd-biblia-css";
  st.textContent=".ref-ok{color:var(--brand,#1d4ea8);text-decoration:underline dotted;white-space:nowrap}.ref-ok:after{content:' ↗';font-size:.75em}"+
    ".ref-bad{color:#8a1c1c;background:#fde8e8;border-radius:4px;padding:0 3px;white-space:nowrap}.ref-aviso{font-size:.85rem;color:#8a1c1c;margin:6px 0}";
  document.head.appendChild(st);
}
window.TEBD_refs=painel=>{
  if(!painel)return;estilo();
  const nos=[],w=document.createTreeWalker(painel,NodeFilter.SHOW_TEXT,{acceptNode:n=>{
    for(let p=n.parentNode;p&&p!==painel;p=p.parentNode){if(PULAR.has(p.tagName)||(p.classList&&p.classList.contains("tools")))return NodeFilter.FILTER_REJECT}
    return /\d/.test(n.nodeValue)?NodeFilter.FILTER_ACCEPT:NodeFilter.FILTER_SKIP}});
  while(w.nextNode())nos.push(w.currentNode);
  let ruins=0;
  nos.forEach(n=>{
    const t=n.nodeValue;
    // campo que é só a referência (título da passagem, texto áureo, slide): aceita "Livro cap" sem versículo
    const so=t.trim().length<40&&!/[a-zà-ú]{4,}\s+[a-zà-ú]{4,}\s+[a-zà-ú]{4,}/i.test(t.replace(/^[^\d]*\d/,""));
    const refs=achar(t,!so);if(!refs.length)return;
    const f=document.createDocumentFragment();let pos=0;
    refs.forEach(r=>{
      f.appendChild(document.createTextNode(t.slice(pos,r.ini)));
      let el;
      if(r.ok){el=document.createElement("a");el.className="ref-ok";el.href=r.link;el.target="_blank";el.rel="noopener";el.title="Conferir na Bíblia (abre o site Bible Gateway, versão ARC)"}
      else{el=document.createElement("span");el.className="ref-bad";el.title="Esta referência não existe na Bíblia: "+r.motivo+". Confira antes de usar.";ruins++}
      el.textContent=r.txt+(r.ok?"":" ⚠️");f.appendChild(el);pos=r.fim;
    });
    f.appendChild(document.createTextNode(t.slice(pos)));n.parentNode.replaceChild(f,n);
  });
  painel.querySelectorAll(":scope > .ref-aviso").forEach(x=>x.remove());
  if(ruins){const d=document.createElement("div");d.className="ref-aviso";d.textContent=`⚠️ ${ruins} referência${ruins>1?"s":""} marcada${ruins>1?"s":""} em vermelho não existe${ruins>1?"m":""} na Bíblia (a IA errou). Confira antes de usar; ela${ruins>1?"s":""} não aparece${ruins>1?"m":""} na apresentação dos slides.`;painel.insertBefore(d,painel.firstChild)}
};
})();
