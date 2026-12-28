<?php
// ===============================================
//  TEACHER EBD — CONFIGURAÇÃO
//  Edite SÓ os valores entre aspas abaixo.
//  Este arquivo fica na pasta Guardar (fora do site), nunca no GitHub.
// ===============================================
return [

    // 1) Sua chave da IA (Anthropic). Começa com "sk-ant-".
    //    Pegue em: https://console.anthropic.com  →  API Keys
    'chave_ia' => 'COLE_AQUI_SUA_CHAVE',

    // 2) Códigos de convite: um por igreja/congregação. O professor que usar o código
    //    fica cadastrado naquela igreja. Use códigos fortes (12+ letras e números) e troque a cada turma.
    'convites' => [
        'TROQUE-CODIGO-SEDE' => 'Assembleia de Deus Sede',
        // 'TROQUE-CODIGO-CONGREGACAO' => 'Congregação Bairro X',
    ],

    // 3) Administradores: SÓ estes e-mails viram administradores (ninguém vira admin sozinho).
    'admins' => [
        'seu-email@exemplo.com',
    ],

    // 4) Cadastro novo precisa da sua aprovação em "⚙️ Professores"? (true = sim, recomendado)
    'aprovar_cadastro' => true,

    // 5) Limites de uso da IA (protegem seus créditos). Cada aula completa usa 5 pedidos;
    //    cada pergunta no Assistente ou "Melhorar com IA" usa 1. Pedido que falha não conta.
    'limite_diario' => 60,            // pedidos por dia, todos os professores juntos
    'limite_por_professor' => 25,     // pedidos por dia de cada professor
    'limite_admin' => 40,             // pedidos por dia do administrador
    'teto_tokens_dia' => 1200000,     // tokens por dia, todos juntos (~US$ 8 no pior caso)
    'teto_tokens_mes' => 12000000,    // tokens por mês, todos juntos (~US$ 80 no pior caso)
    // Preço para o painel estimar o custo: vem da tabela do app pelo modelo (Sonnet 5.5 = US$ 2 entrada / US$ 10 saída
    // por milhão). Os dois valores abaixo só valem para modelo fora da tabela ou com 'preco_forcar' => true.
    'preco_entrada_milhao' => 2,
    'preco_saida_milhao' => 10,
    'limite_tipo_dia' => ['simulador' => 15, 'duvidas' => 6],   // por professor/dia: simulador e "organizar dúvidas com IA"

    // 6) Tentativas erradas antes de bloquear por alguns minutos.
    'tentativas' => ['por_email' => 5, 'por_ip' => 20, 'convite' => 5, 'janela_min' => 15],

    // 8) Cadastro aberto com teste grátis (quem chega pela capa, SEM código de convite).
    //    false = só com convite (como antes). true = qualquer pessoa cria conta com e-mail e senha e vira
    //    "professor avulso": sem igreja, sem Sala dos Professores, nunca administrador.
    //    Os limites abaixo são conferidos no servidor. Os limites do item 5 continuam valendo para todos.
    'cadastro_aberto' => false,
    'teste_gratis' => [
        'aulas_por_conta' => 2,          // aulas completas grátis por conta
        'teto_aulas_dia' => 10,          // aulas grátis novas por dia, o site inteiro (~US$ 5 a 8 no pior caso)
        'pedidos_por_aula' => 10,        // pedidos à IA por aula grátis (5 partes + tentativas de novo)
        'cadastros_por_ip_hora' => 3,    // contas novas sem convite por rede (IP) por hora
        'extras' => ['chat' => 10, 'melhorar' => 6, 'licoes' => 6, 'simulador' => 6, 'duvidas' => 3],   // por conta, no teste inteiro
    ],

    // 9) Quiz da semana para alunos (link no grupo da turma). false = MODO PILOTO: só administrador cria quiz.
    //    Ligue (true) só depois da revisão de privacidade (LGPD, alunos menores) e com a política atualizada.
    'quiz_liberado' => false,

    // 7) Modelo da IA (não precisa mexer).
    'modelo' => 'claude-sonnet-5-5',
];
