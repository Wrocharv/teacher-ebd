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
    'preco_entrada_milhao' => 3,      // US$ por milhão de tokens de entrada (só para o painel estimar o custo)
    'preco_saida_milhao' => 15,       // US$ por milhão de tokens de saída

    // 6) Tentativas erradas antes de bloquear por alguns minutos.
    'tentativas' => ['por_email' => 5, 'por_ip' => 20, 'convite' => 5, 'janela_min' => 15],

    // 7) Modelo da IA (não precisa mexer).
    'modelo' => 'claude-sonnet-5-5',
];
