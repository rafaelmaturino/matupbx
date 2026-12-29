# COMPATIBILITY.md — Compatibilidade do SNEP 3.06.2 com infraestrutura moderna

> Fases 1–2. Classificação: **[C]** Compatível · **[A]** Compatível com ajustes · **[S]** Necessita substituição · **[L]** Necessita ambiente legado isolado · **[X]** Sem solução identificada

## 1. Resumo das versões originais

| Componente | Original | Alvo moderno possível |
|---|---|---|
| SNEP | 3.06.2 (2017) | 3.06.2 recuperado |
| PHP | 5.4–5.6 (`php5`) | 8.2/8.3 com patches (longo prazo) |
| Zend Framework | 1.12.3 | 1.12.3 (PHP 5) / `zf1-future` (PHP 8) |
| MySQL | 5.x | MariaDB 10.11/11.x ou MySQL 8 |
| Asterisk | 13 | 18/20 LTS (chan_sip) ou 21+ (PJSIP) |
| Apache | 2.x + mod_php | 2.4 + mod_php ou php-fpm |
| ODBC | libmyodbc | mariadb-connector-odbc |
| SO | Debian 7/8 | Ubuntu 24.04 LTS (ou container Debian 8) |

## 2. PHP

### 2.1 Faixa suportada pelo código original

- **Mínimo 5.4**: `preg_split(...)[0]`, `explode(...)[1]` (array dereferencing) em `modules/billing/lib/Billing/Manager.php:214`, `SimulatorController:71-73`, `SystemstatusController:422`.
- **Máximo 5.6**: uso de `mysql_*` e `each()`; ambos removidos no PHP 7.0.

### 2.2 Bloqueadores por versão

| Recurso | Ocorrências | PHP que remove | Onde |
|---|---|---:|---|
| `mysql_*` | 17 (app) + 4 (ZF) | 7.0 | `includes/cidades.php`, `includes/estados.php`, `install/database/update/3.01/updateCallerid.php`, `TrunksController.php:280` (`mysql_escape_string`) |
| `each()` | 10 (app) + 13 (ZF) | 8.0 (deprecated 7.2) | módulos e biblioteca Zend |
| `create_function()` | 1 (ZF) | 8.0 | `lib/Zend` |
| Offsets de string `$s{0}` | 34 (ZF) | 8.0 | `lib/Zend` |
| `get_magic_quotes_gpc` | 1 (ZF) | 8.0 | `lib/Zend` |
| `$HTTP_RAW_POST_DATA` | 1 (ZF) | 7.0 | `lib/Zend` |
| Construtor estilo PHP 4 | a revisar | 8.0 | `lib/Zend`/app |
| `password`/`mcrypt` | não usado | mcrypt removido 7.2 | - |
| `ereg`, `split` | 0 | 7.0 | - |

### 2.3 Observações do PHP 8 (mesmo com ZF patcheado)

- `lib/Snep/Usuario.php:140,153`: `$secret_iv` indefinido → no PHP 8 gera warning e IV derivado de vazio.
- Parâmetros opcionais antes de obrigatórios, `{}` em strings, propriedades dinâmicas (8.2), conversões de tipos mais rígidas, `implode` com ordem invertida, `strlen(null)` etc. exigem varredura com `php -l` e testes.
- `declare(ticks=1)` nos AGIs: `pcntl_signal` com ticks ainda funciona, mas deve ser validado no PHP alvo.
- Extensões necessárias existem em versões modernas: `pdo_mysql`, `gd`, `json` (nativo), `gettext`, `openssl`, `curl`, `xml`/`simplexml`, `pcntl`, `session`.

### 2.4 Estratégia

1. **Baseline fiel:** PHP 5.6 em container isolado → executar o código original com o mínimo de mudanças (objetivo da Fase 3).
2. **Modernização incremental:** corrigir bloqueadores (remover `mysql_*`, `each()`, etc.) mantendo o comportamento; atualizar ZF para `zf1-future` somente depois do baseline validado.
3. **Alvo final desejável:** PHP 8.2/8.3, testando todas as telas e AGIs.

Classificação PHP: **[L]** para execução fiel; **[A]** para médio/longo prazo.

## 3. Banco de dados

| Item | MySQL 5.x | MySQL 8 | MariaDB 10/11 |
|---|---|---|---|
| Schema `schema.sql` (InnoDB/utf8) | OK | [A] | [C] |
| `GRANT ... IDENTIFIED BY` em `database.sql` | OK | **[S]** (sintaxe removida no 8.0 → `CREATE USER` + `GRANT`) | [A] (deprecated, funciona em muitas versões) |
| `cdr.calldate default '0000-00-00 00:00:00'` | OK | [A] (modos estritos) | [C] |
| `PASSWORD()` (se usada em scripts antigos) | OK | **[S]** (removida) | [A] |
| Realtime ODBC (queues, voicemail) | OK | [A] (driver ODBC novo) | [A] |
| `mysql` CLI no `postinst`/status | OK | [A] | [C] |

- A aplicação usa PDO + `Zend_Db`; o Asterisk usa ODBC.
- **Recomendação:** MariaDB no baseline de recuperação (mais próxima ao MySQL 5.x), MySQL 8 testado na modernização.
- Charset `utf8` (utf8mb3) funciona, mas avalia-se `utf8mb4` na modernização (sem quebrar dados antigos).

Classificação banco: **[A]**.

## 4. Asterisk

### 4.1 O que o SNEP usa

- `chan_sip` (ramais/troncos SIP, `SIPAddHeader`), `chan_iax2`, `chan_dahdi`/Khomp.
- `app_queue` + realtime ODBC, `app_confbridge` (salas), `app_voicemail` (realtime ODBC), `app_macro` (`Macro()` no dialplan), `app_authenticate`, `app_chanspy`, `app_pickup` (nativo), `app_record`, `cdr_odbc`, `res_odbc`, `func_odbc`, `cdr`/`cel`.
- AGI em PHP (`agi/snep.php`), dialplan com `#include` de arquivos gerados.

### 4.2 Compatibilidade por geração

| Asterisk | Status | Observações |
|---|---|---|
| 13 (original) | **[C]/[L]** | Baseline previsto; `opens-asterisk-13` era build customizado |
| 16 LTS | [A] | chan_sip ainda disponível; ajustes em módulos/ODBC |
| 18 LTS | [A] | chan_sip deprecated; `Macro` deprecated; testar AGI/AMI |
| 20 LTS | [A] | última linha com chan_sip; prioridade de retorno ao chan_sip pode ser configurada |
| 21+ | **[S]** | `chan_sip` **removido** → migração PJSIP ou manter Asterisk ≤ 20 |

- `meetme.conf` existe no pacote, mas as salas usam **ConfBridge**; `app_meetme` foi descontinuado/removido em versões recentes → usar apenas ConfBridge.
- `snep-parkedcalls.conf` é um contexto antigo de estacionamento; Asterisk moderno usa `res_parking` (`parkedcalls` ainda como contexto pode funcionar).
- AMI: eventos/ações usados pelo SNEP (`Command`, `Originate`, status de fila/peer) continuam existindo, mas formatos de eventos mudaram entre versões → testes de integração obrigatórios.

Classificação Asterisk: **[L]** (fidelidade em 13) / **[A]** (16–20) / **[S]** (21+).

## 5. Apache / servidor web

- Snippet `install/snep.apache2` usa `Order deny,allow` (Apache 2.2). No 2.4 exige `mod_access_compat` ou conversão para `Require`.
- `php_value` no `<Directory>` só funciona com `mod_php`; com php-fpm deve ir para `.htaccess`/pool.
- `AllowOverride All` é necessário para `includes/.htaccess`.
- PHP 8 + mod_php ou `php-fpm` + `SetHandler` são suportados.
- Necessário `register_argc_argv=On` para os AGIs (feito pelo `postinst` no php5; deve ser replicado).

Classificação: **[A]**.

## 6. ODBC

- `libmyodbc` (MySQL ODBC antigo) foi descontinuado → **mariadb-connector-odbc** ou **mysql-connector-odbc**.
- `odbc.ini`/`odbcinst.ini` precisam ser reescritos; DSN `MySQL-snep`.
- Asterisk `res_odbc`/`cdr_odbc`/`func_odbc` funcionam com o driver novo, mas tipos e charset devem ser testados (acentuação em CDR/voicemail).

Classificação: **[S]**.

## 7. Hardware e integrações externas

| Item | Classificação | Nota |
|---|---|---|
| Khomp (placas FXS/FXO/E1) | **[X]** até confirmação | Driver depende do fabricante/kernel; SNEP usa `lib/PBX/Khomp` e `khomp.conf` |
| DAHDI/E1 | [A] | DAHDI continua disponível |
| Registro ITC (`api.opens.com.br`) | **[X]** / desabilitável | Fluxo prevê `noregister`; documentar modo offline |
| Servidor de atualização | [A] | Endpoint reconfigurável |
| Serviço de portabilidade | [A] | Módulo local |

## 8. Interface web / navegador

- Bootstrap 3 + jQuery 1.x + jQuery UI + Footable + DataTables funcionam em Chrome/Firefox atuais [C], mas são antigos [A].
- Não há design responsivo completo; a identidade visual deve ser preservada (regra do projeto).
- `displayExceptions=1` e mensagens de erro em produção devem ser corrigidos (ver `SECURITY_AUDIT.md`).

## 9. Matriz de ambientes recomendada

| Ambiente | Composição | Uso |
|---|---|---|
| **Baseline fiel (Fase 3)** | Container Debian 8/Ubuntu 14.04 ou `php:5.6-apache`, MariaDB 10.1, Asterisk 13 (chan_sip), unixODBC + driver ODBC compatível | Recuperar e provar o funcionamento original |
| **Homologação moderna (Fase 6/8)** | Ubuntu 24.04 LTS, PHP 8.x (ZF1-Future), MariaDB 11/MySQL 8, Asterisk 20 LTS (chan_sip) | Modernização incremental |
| **Alvo futuro** | Asterisk 22 LTS (PJSIP) + PHP 8.3 | Somente após testes reais de telefonia |

## 10. Riscos e mitigação

| Risco | Impacto | Mitigação |
|---|---|---|
| PHP 5.6 EOL (sem patches de segurança) | Alto se exposto à internet | Isolar em rede privada, proxy autenticado, não expor |
| Asterisk 13 EOL | Alto | Isolar; plano de upgrade para 18/20 |
| ZF1 EOL | Médio | `zf1-future` ou patches auditados |
| Driver ODBC antigo | Médio | Substituir e testar charset |
| Khomp sem driver | Alto para quem usa placas | Confirmar com fabricante; manter Asterisk antigo dedicado |
| Serviço ITC off-line | Médio | Modo `noregister` documentado |

## 11. Plano de verificação de compatibilidade (executado nas próximas fases)

1. `php -l` em todos os arquivos PHP com o PHP alvo.
2. Subir o painel, autenticar, navegar por todas as telas principais.
3. Criar ramal/tronco/rota/fila/URA e conferir arquivos gerados.
4. Registrar dois softphones, chamar, transferir, fila, URA, gravação e CDR.
5. Repetir no ambiente modernizado e comparar resultados.
