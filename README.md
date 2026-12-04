# TEACHER EBD

Assistente de preparação de aulas da Escola Bíblica Dominical + Sala dos Professores.

## Arquivos
- `index.html` — o app (telas)
- `privacidade.html` — Política de Privacidade e Termos de Uso
- `api.php` — entrada da API usada pelas telas
- `core.php` — contas, Sala dos Professores, Minhas aulas, Minha conta
- `ia.php` — ponte com a IA: instruções fixas, tamanho máximo por tipo de pedido, limites e teto de tokens
- `seguranca.php` — bloqueio por tentativas erradas, convites por igreja, administradores, migração do banco
- `mcp.php` — conector MCP
- `backup.php` — cópia de segurança diária do banco (só roda pela tarefa agendada)
- `.htaccess` — protege os arquivos internos e acrescenta cabeçalhos de segurança
- `config.exemplo.php` — modelo da configuração

## No servidor (não vai para o GitHub)
Ficam na pasta `Guardar`, ao lado de `public_html` (fora do site):
- `config.php` — chave da IA, convites por igreja, administradores e limites (copie de `config.exemplo.php`)
- `dados/` — banco SQLite com contas, publicações e aulas salvas
- `backups/` — cópias diárias do banco (30 dias)

## Cópia de segurança
Tarefa agendada (cron) diária no painel da hospedagem:
`/usr/bin/php /home/SEU_USUARIO/domains/SEU_SITE/public_html/backup.php`

## API e MCP
Chaves criadas em **⚙️ Professores → Chaves de API e conexão MCP**, com nível `leitura`, `escrita` ou `admin`.
**MCP**: `https://SEU-SITE/mcp.php` com `Authorization: Bearer tebd_...`.
**API**: `POST https://SEU-SITE/api.php?acao=NOME` com corpo JSON e `Authorization: Bearer tebd_...`.

| Nível | Ações |
|---|---|
| leitura | `eu`, `posts`, `comentarios`, `post_aula`, `aulas_minhas`, `aula_abrir` |
| escrita | + `post_criar`, `comentar`, `curtir`, `post_apagar`, `comentario_apagar`, `aula_salvar`, `aula_apagar` |
| admin | + `admin_usuarios`, `admin_alterar`, `admin_nova_senha` |

Uso da IA, cadastro, login, chaves e Minha conta só pelo app, com login.
