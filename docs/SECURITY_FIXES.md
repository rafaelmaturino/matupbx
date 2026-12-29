# SECURITY_FIXES.md — Correções aplicadas (lote 1)

> Fase 7 incremental. Cada correção foi commitada separadamente no branch `snep-restore` de `source/snep-3`, com teste de regressão no ambiente Docker.
> Referências: `docs/SECURITY_AUDIT.md` (achados originais) e `docs/FUNCTIONALITY_REPORT.md` (defeitos).

## 1. Correções aplicadas

| ID | Achado | Arquivo | Correção | Commit | Teste |
|---|---|---|---|---|---|
| S-01 | Path traversal/download não autenticado de gravações | `arquivos/load.php` | Nome validado (whitelist `[0-9A-Za-z_.-]`, sem `..`, `/`, `\`); parâmetros ausentes tratados | `07823464` | `?file=../includes/setup.conf` → `Invalid file`, sem `Location`; id válido → 302 |
| D-04/D-05 | Fatal PDO "Query was empty" e SQL concatenado na API de contatos | `modules/default/api/actions/ContactsService.php` | Validação de `phone/callerid/name`; valores escapados via `$db->quote()`; `redirect` opcional | `b937bbe9` | Sem parâmetros → JSON `fail`; `phone=1001` → JSON; `name=' OR 1=1 --` → JSON vazio, sem erro |
| D-03 | Ramal inexistente na edição → 500 | `modules/default/controllers/ExtensionsController.php`, `lib/Snep/ExtensionsGroups/Manager.php` | Exceção 404 quando o peer não existe; grupo nulo retorna array vazio | `212c5892` | `extensions/edit/id/9999` → **404** |
| D-02 | POST incompleto em `extensions/add` → 500 HY093 | `modules/default/controllers/ExtensionsController.php` | Campos obrigatórios validados; `exten_group`/`pickup_group` com defaults | `212c5892` | POST mínimo → 302 para tela de erro amigável |
| S-09 | Usuário/senha tentados devolvidos na resposta da API | `modules/default/api/index.php` | Mensagem genérica | `3e5d10ac` | Revisão de código |
| D-01 | SQL sem quotes no nome do tronco | `lib/Snep/InterfaceConf.php` | `where("name = ?", ...)` | `2129930c` | Tronco tipo I com nome alfanumérico → 302 |

Regressão geral após o lote: `tests/smoke_test.sh` → **19/19 PASS**.

## 2. Lote 2

| Grupo | Arquivos | Correção | Commit(s) |
|---|---|---|---|
| Injeção de comando | `SoundFilesController`, `MusicOnHoldController`, `CnlController`, `Snep_Locale`, `Snep_Log`, `Snep_SoundFiles_Manager` | `escapeshellarg` em caminhos/nomes; whitelist de idioma; validação de data/hora; `awk` recebe o arquivo antes dos pipes (corrige filtro que travava) | `5f877c73` |
| SQL remanescente | `ParametersController`, `AuthController`, `TrunksController`, `PickupGroupsController`, `PBX_Rules`, `RouteController`, `Snep_Dashboard_Manager`, `Snep_Parameters_Manager` | Consultas parametrizadas; remoção de `mysql_escape_string`; tronco/rota inexistente → 404 | `11e650d5` |
| Tarifação (submódulo) | `modules/billing/lib/Billing/Manager.php` | Consulta de telco parametrizada (branch `snep-restore` do submódulo) | `d3f5a96` (billing) + `c178281d` (ponteiro) |
| Helpers AJAX | `includes/cidades.php`, `includes/estados.php` | `mysql_*` → PDO parametrizado; saída com `htmlspecialchars` | `9342e616` |

Validação do lote 2:

- `php -l`: 17/17 arquivos sem erro.
- Smoke test: 19/19.
- `trunks/edit/trunk/1` → 200; `/999` → 404.
- `route/edit/id/1` → 200; `/999` → 404.
- Dashboard → 200.
- `includes/estados.php?pais=1` e `cidades.php?estado=SP` retornam as listas.
- Filtro de logs gera e exibe o arquivo (sem travar com filtros ativos).

## 3. Lote 3 (CSRF)

| Item | Implementação | Commit |
|---|---|---|
| Token por sessão | `lib/Snep/Csrf.php` (`openssl_random_pseudo_bytes`, comparação com `hash_equals`) | `d114ac19` |
| Validação | `lib/Snep/CsrfPlugin.php`: POST/PUT/DELETE exigem token válido; sem token, `Origin`/`Referer` precisam ser same-origin | `d114ac19` |
| Injeção do token | `postDispatch` insere o campo oculto em todo `<form method="post">` de respostas HTML — **nenhuma view foi alterada** | `d114ac19` |
| Registro | `Bootstrap::_initCsrf` | `d114ac19` |
| Resposta 403 | Bloqueio encaminha para a tela de erro com HTTP 403 | `d114ac19` |
| Ajustes encontrados nos testes | `ErrorController` (403 + layout de login sem sessão) e guarda de perfil nulo em `Snep_Profiles_Manager` | `5ca07013` |

Requisições sem `Origin`/`Referer` (curl, AGI, API, CLI) não são bloqueadas; navegadores sempre enviam ao menos um dos cabeçalhos em POST cross-site, e formulários normais passam a enviar o token.

Validação do lote 3:

- Página de login contém `_csrf`; login com token funciona.
- POST cross-site (`Origin: http://evil.example`) sem token → **403** (página Forbidden).
- POST sem Origin (automação) → 302 normal.
- Smoke test ampliado: **21/21 PASS**.

## 4. Lote 4 (XSS — parcial)

Ferramenta: `scripts/xss_scan.py` (relatório e aplicador conservador; pode ser reexecutada a qualquer momento).

| Item | Implementação | Commit |
|---|---|---|
| Helper de escape | `lib/Snep/Html.php` → `Snep_Html::escape()` com `ENT_QUOTES | ENT_SUBSTITUTE` (UTF-8) | `b7e1d7b2` |
| Views do núcleo | 84 `.phtml`: escape em atributos HTML (`value`, `title`, `data-*`, `class`...) e em elementos de array no texto | `b7e1d7b2` |
| Views do billing | 5 `.phtml` no submódulo | commit do submódulo + `705c93ca` |
| Auditoria | 151 views, 2.653 expressões: 1.451 já seguras, **456 corrigidas**, 746 ainda para revisão manual | - |

Regras conservadoras: só são alteradas expressões de acesso simples a dados; nunca valores que carregam HTML (mensagens, menus, listas de opções geradas), helpers, `href/src/action` ou blocos `<script>/<style>`.

Validação do lote 4:

- `php -l`: 89 views alteradas sem erro.
- Smoke test: **21/21 PASS**.
- Telas verificadas após a mudança (HTTP 200, sem erro interno): contatos, troncos, ramais (edição), filas, relatório de chamadas, status do sistema, usuários, perfis, telcos.

> A XSS sistêmica (S-05) permanece **parcialmente em aberto**: as 746 expressões restantes são majoritariamente expressões compostas que exigem revisão caso a caso.

## 5. Lote 5 (senhas e sessão)

| Item | Implementação | Commit |
|---|---|---|
| Hash de senhas | `Snep_Auth_Manager::hashPassword/verifyPassword/needsRehash/setPassword` com `password_hash`/`password_verify` | `ecb11d38` |
| Migração transparente | Login web e API aceitam MD5 legado e regravam bcrypt no primeiro acesso válido | `ecb11d38` |
| Cadastro/edição de usuários | `Snep_Users_Manager::add` e `UsersController` usam `password_hash` | `ecb11d38` |
| Recuperação de senha | Atualização usa `password_hash` | `ecb11d38` |
| Coluna do banco | `users.password` 45 → 255 (bcrypt tem 60 chars): migração `database/migrations/001_users_password_length.sql` + `schema.sql` | `bcb6dfdb` |
| IV de sessão | `Snep_Usuario::encrypt` usa IV aleatório por operação (prefixado ao ciphertext); `$secret_iv` indefinido removido | `ecb11d38` |
| Sessão | `use_only_cookies`, `cookie_httponly`, `cookie_secure` (HTTPS), `use_strict_mode`; `SameSite=Lax` via Apache; regeneração do ID no login | `ecb11d38`, `bcb6dfdb` |

Exceção documentada: os PINs de sala de conferência continuam em MD5 porque o `Authenticate()` do Asterisk compara o MD5 dos dígitos digitados (exigência do dialplan, não armazenamento de credencial de login).

Validação do lote 5:

- Login `admin/CHANGEME_ADMIN_PASSWORD` → 302; hash migrado para bcrypt (`$2y$`, 60 caracteres).
- Login repetido e API Basic auth funcionam.
- Usuário legado com MD5 migrado automaticamente no login.
- Cookie: `HttpOnly; SameSite=Lax`.
- Smoke test: **21/21 PASS**.

## 6. Lote 6 (endurecimento da instalação)

| Item | Implementação | Commit |
|---|---|---|
| `setup.conf` fora do webroot | Resolver `Snep_Config::getConfigFile()` (env `SNEP_CONFIG_FILE` → `/etc/snep/setup.conf` → legado) e helper para scripts standalone; todas as referências atualizadas; cópia do webroot removida | `af7ea193` |
| Segredo AMI | Gerado por instalação (`openssl rand -hex 16`), guardado em `/etc/asterisk/.ami-secret` e sincronizado em `manager.conf` + `setup.conf` pelo entrypoint | `af7ea193` |
| AMI em loopback | `bindaddr = 127.0.0.1` no template `manager.conf` | `af7ea193` |
| ARI/HTTP do Asterisk | `ari.conf` e `http.conf` com `enabled=no` por padrão | `af7ea193` |
| Listagem de diretórios | `Options Indexes` removido do snippet Apache do projeto e do `install/snep.apache2` | `af7ea193` |

Validação do lote 6:

- `/etc/snep/setup.conf` com 640 `www-data`; ausente do webroot (`/snep/includes/setup.conf` → 403).
- Segredo AMI aleatório e idêntico em `manager.conf` e `setup.conf`; `bindaddr 127.0.0.1`.
- Verificação AMI (`tests/ami_check.php`) executando `core show version` com sucesso.
- Diretório sem índice (`/snep/css/fonts/`) → **403** (sem listagem).
- Telas de Parâmetros e Inspector → 200.
- Smoke test: **21/21 PASS**.

## 7. Lote 7 (dívida legada e primeiro acesso)

| Item | Implementação | Commit |
|---|---|---|
| Troca de senha no primeiro acesso | Login com a senha padrão marca `must_change_password`; `Snep_AuthPlugin` redireciona (HTTP) para `users/edit/id/<id>` até a troca; flag limpa após alteração | `c68e9c91`, `42b22b92` |
| Recuperação de senha | Código gerado com RNG seguro (`random_int`, fallback OpenSSL), comparação com `hash_equals` e exclusão do código após uso | `c68e9c91` |
| Script legado de atualização | `install/database/update/3.01/updateCallerid.php` migrado de `mysql_*` para PDO parametrizado | `c68e9c91` |
| Bibliotecas JS antigas | Não atualizadas: atualizar jQuery/Bootstrap/DataTables exigiria retrabalho da interface; registrado como dívida | - |

Configuração: `force_password_change = "true"` em `setup.conf` (pode ser desligada). O teste de fumaça aceita a senha via `SNEP_ADMIN_PASSWORD` (padrão `CHANGEME_ADMIN_PASSWORD`).

Validação do lote 7:

- Login com `CHANGEME_ADMIN_PASSWORD` redireciona para `users/edit/id/1`.
- Alteração da senha pela UI → 302; depois `/` e demais telas acessíveis; hash bcrypt.
- Recuperação: código incorreto rejeitado; código correto atualiza a senha, apaga o código e redireciona para o login.
- Smoke test: **21/21 PASS**.

## 8. Lote 8 (XSS - continuação)

| Item | Implementação | Commit |
|---|---|---|
| Scanner refinado | `scripts/xss_scan.py` agora conta apenas saídas reais (`echo`/`<?=`), eliminando falsos positivos de blocos de código | `696ab9fe` |
| Layout principal | Valores de sessão em contexto `<script>` passam por `json_encode`; versão do sistema escapada | `696ab9fe` |
| Relatórios | `exportName` (derivado do período informado pelo usuário) em título JS via `json_encode` | `696ab9fe` |

Baseline refinado: 2.124 expressões reais de saída; 1.449 já seguras; **675 restantes** majoritariamente HTML intencional (fragmentos de `<option>`, flags `checked`, helpers `url/baseUrl/head*`) ou código JS interno gerado pela aplicação. Saídas em contexto `<script>` (76) foram revisadas: as de dados do usuário foram corrigidas; as demais são internas.

> A XSS (S-05) permanece **parcialmente em aberto**: o fechamento completo exige revisão manual view a view e testes com payloads reais na homologação (Fase 8).

### 8.1 Revisão manual (rodadas seguintes)

| Rodada | Views inspecionadas | Corrigidas | Commit |
|---|---|---|---|
| 1 | extensions/index | 0 | - |
| 2 | trunks, extensions/addedit, queues, users, systemstatus, sound-files, conference-rooms, errors-khomp, inspector, module-settings | 8 | `763ff2b0` |
| 3 | calls-report (index/synthetic), contacts/add, profiles/permission, export-data | 5 | `683234d3` |
| 4 | cost-center, register, music-on-hold | 3 | `589ff6ae` |
| 5 | parameters, module-settings, calls-report/analytic | 3 | `d504c282` |
| 6 | loguser, simulator | 2 | `2e0e959c` |

Critérios usados na triagem: flags `checked/selected`, listas de `<option>` geradas, helpers de URL/HTML, documentos (`head*`, `doctype`) e código JS gerado pela aplicação são considerados intencionais; valores de banco/configuração/API exibidos ou embutidos em atributos/JS são escapados.

Robustez encontrada no caminho: `profiles/permission` sem id retornava 500 → agora 404 (`23bc0eab`); `force_password_change=false` era interpretado como verdadeiro (`d5568ca0`).

## 9. Lote 9 (fechamento da Fase 7)

| Item | Implementação | Commit |
|---|---|---|
| S-15 | `displayExceptions = 0` em produção (mantido 1 em desenvolvimento) | `application.ini` |
| S-12 | Código de recuperação armazenado como SHA-256; máximo de 5 tentativas por código; código apagado ao exceder; comparação com `hash_equals` | `AuthController`, `Snep_Auth_Manager`, migração `002_password_recovery_hardening.sql` |

Validação:

- 5 tentativas com código errado → registro removido do banco (código invalidado).
- Código correto → senha atualizada, código apagado e redirecionamento ao login (testado anteriormente).
- `php -l` dos arquivos alterados: OK.

### Situação final da Fase 7

| Item | Situação |
|---|---|
| S-01, S-06, S-09, S-10, S-12, S-15 | Corrigidos |
| S-03, S-04, S-14 | Corrigidos |
| S-02 | Mitigado: troca de senha forçada no primeiro acesso |
| S-07, S-08, S-11, S-13 | Mitigados no ambiente (loopback, fora do webroot, sem listagem) |
| S-05 | Reduzido e triado; residual documentado (revisão view a view contínua) |
| S-16 | Ambiente usa 775; `777` existe apenas no `postinst` histórico do `.deb` |
| S-17 | Adiado: atualizar jQuery/Bootstrap exige retrabalho da interface; risco rastreado |

## 10. Ainda em aberto (próximos lotes)

| ID | Item | Severidade |
|---|---|---|
| S-05 | XSS residual (revisão manual contínua das views) | Baixa/Média |
| S-02 | Credencial inicial `CHANGEME_ADMIN_PASSWORD` até a troca forçada no primeiro acesso | Média |
| S-17 | Bibliotecas JS antigas (jQuery 1.x etc.) | Baixa |

> S-16 resolvido no ambiente (775); S-12 e S-15 no lote 9; S-03/S-14 no lote 5; S-06/S-10 no lote 2; S-07/S-08/S-11/S-13 mitigados no lote 6.

## 11. Plano sugerido dos próximos lotes

1. **Continuar XSS:** revisar as 746 expressões restantes apontadas por `scripts/xss_scan.py`.
2. **Permissões de arquivo:** alinhar o pacote/instalação sem `777`.
3. **`displayExceptions`:** desligar em produção preservando o modo debug.
4. **Atualização de bibliotecas JS** com teste visual da interface.
