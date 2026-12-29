# MODERNIZATION_PLAN.md — Fase 6 (PHP 8)

> Branch de trabalho: `modernization/php8` em `source/snep-3`.
> Estratégia incremental: primeiro o parse, depois runtime da UI, depois AGI, banco e Asterisk.

## 1. Estado atual

| Etapa | Status |
|---|---|
| Inventário de bloqueios | Concluído |
| Compatibilidade de parse no PHP 8.2 (todo o código) | **Concluído** — 0 falhas |
| Runtime da UI em PHP 8.2 | **Concluído** — 25+ telas em 200 |
| Runtime da UI em PHP 8.6 | **Validado** (16/16 telas administrativas em 200, sem fatais) |
| AGI em PHP 8.2 | **Concluído**: PHP 8.2.36 compilado em `/opt/php82`; `/usr/bin/php-cgi` (shebang dos AGIs) aponta para ele; validado com AGI real disparado pelo Asterisk. A UI web continua em PHP 5.6 até o teste final. |
| MySQL 8 / MariaDB 13 | **Parcial**: dump completo importado no MariaDB 13.1.2 (base descartável) — 53 tabelas, dados e consultas típicas OK. Runtime do app nesse banco pendente. |
| Asterisk 18/20 (chan_sip) ou PJSIP | **Homologado com telefonia real**: Asterisk 20.22.0 em rede host, telefones 5501/5502 registrados, chamadas funcionando normalmente. Dialplan, AGI, ODBC, fila e caixa postal carregados. PJSIP (21+) fica como projeto separado. |
| Asterisk 24.0.0 | **Compila e inicia** com as configurações do SNEP, ODBC conectado e AGI em PHP 8.2. Porém a série 21+ removeu `chan_sip` e o `app_macro`: não há pilha SIP do SNEP nem as macros do dialplan (`Macro()` = 0 linhas carregadas). Exige migração para PJSIP e substituição das macros por `Gosub`. |

## 2. Compatibilidade de parse (PHP 8.2)

Verificação: `php -l` do PHP 8.2.4 via Docker em todos os arquivos `.php` do projeto.

### Aplicação (264 arquivos)
- `lib/Asterisk/AGI.php`: offsets de string com chaves `$x{...}` → `$x[...]` (22 no total).
- `modules/ivr/actions/UserInteraction.php`: `break` fora de loop → `return`.
- `each()` em 10 laços `while (list(...) = each(...))` → `foreach` (`ErrorsKhomp`, `ErrorsTdm`, `KhompLinks`, `TdmLinks`).

### Bibliotecas embutidas
- **Zend Framework 1.12.3**:
  - 13 `each()` → `foreach`/iteração equivalente (incluindo `XmlRpc/Value`);
  - `create_function` em `Zend_Feed_Element` → closure;
  - 35 offsets `$var{...}` → `$var[...]` (1 caso de interpolação preservado em `Zend_Db_Statement`);
  - `get_magic_quotes_gpc` com `function_exists`;
  - `$HTTP_RAW_POST_DATA` → `php://input`;
  - `unset($this)` removido em `Zend/Service/WindowsAzure`;
  - offsets restantes em `Amf/BinaryStream` e `Tool/Project/Context`.
- **linfo**:
  - `__autoload` → `spl_autoload_register` (init) e função legada renomeada;
  - passagem por referência no ato da chamada removida (`ncurses_getmaxyx`).

Commits:
- `cf6af126`, `772ab696`: aplicação.
- `f96acd29`: bibliotecas embutidas.

## 3. Runtime em PHP 8.2 (UI)

Testado no serviço `snep-php8` (http://localhost:8082/snep/).

Erros fatais encontrados e corrigidos:

| # | Erro | Correção | Arquivo |
|---|---|---|---|
| R-01 | `array_key_exists()` recebendo `ArrayObject` | `parent::offsetExists()` | `lib/Zend/Registry.php` |
| R-02 | `Snep_Acl::getCaseSensitive()` chamado estaticamente | método `static` + SQL parametrizado | `lib/Snep/Acl.php` |
| R-03 | `Snep_Auth_Manager::getUser()` e outros 6 métodos chamados estaticamente | métodos `static` | `lib/Snep/Auth/Manager.php` |
| R-04 | `Snep_Usuario::encrypt/decrypt` chamados estaticamente | métodos `static` | `lib/Snep/Usuario.php` |
| R-05 | Chamadas estáticas de métodos de instância em geral | 180 métodos convertidos para `static` (scan automatizado; 10 de `Snep_SoundFiles_Manager` também tiveram `$this->lang/base_dir` trocados por locais) | vários |
| R-06 | Warning `compact(): Undefined variable $extras` | `$extras = null` | `lib/Zend/View/Helper/HeadLink.php` |

Ferramenta: `scripts/php8_static_scan.php` (tokenizer do PHP) — chamadas estáticas de métodos de instância: **181 → 0**.

Deprecações de tipo de retorno do ZF (Iterator/Countable) permanecem; suprimidas na exibição do ambiente de teste e registradas como pendência.

## 5. Protótipo PJSIP (Ubuntu 24.04 + Asterisk 24)

Serviço `snep-modern` (perfil `modern`, painel em `:8083`): **Ubuntu 24.04 LTS, PHP 8.6.0, Asterisk 24.0.0 e MariaDB 13.1.2** (serviço dedicado `db13`), com 51 módulos PJSIP e ODBC conectado.

### Integração no SNEP (commit `533f906b`)

- `Snep_SipDriver`: driver configurável (`sip` ou `pjsip`) em `setup.conf [canais] sip_driver`.
- `Snep_InterfaceConf::loadPjsipConfFromDb()`: gera `snep-pjsip.conf` (endpoint/auth/aor por ramal) a partir da tabela `peers` e recarrega via AMI.
- `PBX_Asterisk_Interface_SIP::getCanal()`: prefixo `PJSIP/` quando configurado.

### Resultados

- Banco de produção restaurado no MariaDB 13 (1 usuário, 2 ramais, 13 regras, 25 CDRs).
- `snep-pjsip.conf` gerado; endpoints 5501/5502 carregados.
- Ramal 5502 registrado via PJSIP: `200 OK (Asterisk PBX 24.0.0)`.
- Chamada `PJSIP/5502` atendida e canal em `Up`.

### Pendências da migração PJSIP

1. Troncos PJSIP (endpoint/aor/identify/registration).
2. Dialplan: ~~`SIPAddHeader` → `PJSIP_HEADER`~~ (feito, commit `392825b1`); `Macro()` → `Gosub()` ainda pendente.
3. Telas de status (`sip show peers` → `pjsip show endpoints/contacts`).
4. Homologar filas, voicemail, gravação e captura com os telefones reais.
5. Promover o stack moderno a operacional (hoje a operação segue no Asterisk 20).

## 6. Riscos e pendências conhecidos

- Depreciações do PHP 8.1/8.2 (propriedades dinâmicas, `strlen(null)`, parâmetros nulos) geram warnings; precisam ser tratadas após os fatais.
- `Zend_Db` antigo tem comportamento sensível a `null` em placeholders (origem de vários bugs HY093 já encontrados).
- Extensão `ext/mysql` não existe no PHP 8: qualquer caminho remanescente precisa usar PDO (já não há uso na aplicação).
- AGI roda no container do Asterisk; só pode ser testado em PHP 8 quando o Asterisk também estiver no ambiente moderno (ou com um PHP 8 CLI compartilhado).
- Asterisk 13 → 18/20 mantém `chan_sip`; 21+ exige PJSIP (projeto separado).
- Interface original preservada: sem redesign.
