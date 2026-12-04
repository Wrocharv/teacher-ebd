# TEACHER EBD

Assistente de preparação de aulas da Escola Bíblica Dominical + Sala dos Professores.

## Arquivos
- `index.html` — o app (telas)
- `api.php` — servidor: contas, Sala dos Professores, Minhas aulas e ponte com a IA
- `.htaccess` — protege `config.php`, a pasta `dados/` e `.git`
- `config.exemplo.php` — modelo da configuração

## No servidor (não vai para o GitHub)
Ficam na pasta `Guardar`, ao lado de `public_html` (fora do site):
- `config.php` — chave da IA, código de convite e limites (copie de `config.exemplo.php`)
- `dados/` — banco SQLite com contas, publicações e aulas salvas

## API e MCP
Chaves criadas em **⚙️ Professores → Chaves de API e conexão MCP**, com nível `leitura`, `escrita` ou `admin`.

**MCP** (conector do Claude): `https://SEU-SITE/mcp.php?chave=tebd_...`
(ou `Authorization: Bearer tebd_...`). As ferramentas listadas dependem do nível da chave.

**API**: `POST https://SEU-SITE/api.php?acao=NOME` com corpo JSON e cabeçalho
`Authorization: Bearer tebd_...` (ou `X-Api-Key`).

| Nível | Ações |
|---|---|
| leitura | `eu`, `posts`, `comentarios`, `post_aula`, `aulas_minhas`, `aula_abrir` |
| escrita | + `post_criar`, `comentar`, `curtir`, `post_apagar`, `comentario_apagar`, `aula_salvar`, `aula_apagar` |
| admin | + `admin_usuarios`, `admin_alterar`, `admin_nova_senha` |

Uso da IA, cadastro, login e criação de chaves só pelo app, com login.
