# ARCHITECTURE.md — Arquitetura do SNEP 3.06.2

> Fase 1 — Auditoria. Descrição da arquitetura original, sem alterações.

## 1. Visão geral

O SNEP 3 é uma aplicação **PHP/Zend Framework 1** que administra um **Asterisk** por três mecanismos simultâneos:

1. **Geração de arquivos de configuração** do Asterisk a partir do banco MySQL.
2. **AMI** (Asterisk Manager Interface) para comandos, reloads e consultas.
3. **AGI** (Asterisk Gateway Interface) para controlar chamadas em tempo real com a lógica de negócio do SNEP.

```
                         +--------------------------------------+
                         |          Navegador (UI)              |
                         +------------------+-------------------+
                                            | HTTP
                                            v
+-----------------------------------+   +---------------------------------------+
| Apache 2 + PHP 5                  |   |          Asterisk 13                  |
| +-------------------------------+ |   |  chan_sip / iax2 / khomp / dahdi      |
| | Zend Framework 1.12.3 (MVC)    | |   |  app_queue, app_confbridge,          |
| |  modules/default (+ módulos)   | |   |  app_voicemail, cdr_odbc, func_odbc   |
| +---------------+---------------+ |   +----+--------------------------+-------+
|                 |                 |        ^                          |
|                 v                 |        | AMI (5038)               | AGI (PHP)
| +-------------------------------+ |        |                          v
| | lib/Snep + lib/PBX            |<+--------+                  +-----------------+
| | Snep_Db (PDO MySQL)           | |                           | agi/*.php       |
| +---------------+---------------+ |                           | (Bootstrap PHP) |
|                 |                 |                           +--------+--------+
+-----------------|-----------------+                                    |
                  v                                                      v
         +-----------------+                                    +-----------------+
         |   MySQL 5.x     |<-----------------------------------| regras_negocio  |
         |   (snep)        |          PDO / ODBC                | peers, trunks   |
         +-----------------+                                    +-----------------+
                  ^
                  | ODBC (cdr_odbc, res_odbc, func_odbc)
                  |
         +-----------------+
         |   Asterisk      |
         |  cdr / cel /    |
         |  queues / vm    |
         +-----------------+
```

## 2. Fluxo da interface web

1. `index.php` (front controller):
   - Define `APPLICATION_PATH`;
   - adiciona `lib/` ao include path;
   - carrega `Snep_Config` apontando para `includes/setup.conf`;
   - define `SNEP_VENDOR` (nome da empresa) e `SNEP_VERSION` (`configs/snep_version`);
   - define `APPLICATION_ENV` (`development` se `system.debug`, senão `production`);
   - registra `modules/` no `Snep_Modules`;
   - instancia `Zend_Application` com `application.ini`;
   - registra os namespaces de autoload `Asterisk_`, `PBX_`, `Snep_`;
   - coloca `config` e `db` no `Zend_Registry`;
   - executa `$application->bootstrap()->run()`.
2. `Bootstrap.php`:
   - inicia `Zend_Session`;
   - `_initLogin` registra `Snep_AuthPlugin` (redireciona para login se não autenticado);
   - `_initPermission` registra `Snep_PermissionPlugin` (ACL por perfil/permissão) quando há identidade;
   - `_initRouter` define rotas (`route/edit/:id`, `route/duplicate/:id`, `permission/:exten`...);
   - `_initLocale` carrega `Snep_Locale` (Zend_Translate + gettext);
   - `_initViewHelpers` monta layout/título/CSS/JS e lista os módulos;
   - `_initCCustos`, `_initQueues`, `_initLogger` carregam centros de custo, filas e log (`/var/log/snep/ui.log`).
3. `application.ini`: `[production]` e `[development]`; front controller com `controllerDirectory` em `modules/default/controllers`, `moduleDirectory` em `modules/`, layout em `modules/default/views/layouts`.
4. Controladores em `modules/default/controllers/*Controller.php`; views `*.phtml` em `modules/default/views/scripts/`; helpers de formulário e menu em `lib/Snep`.

### 2.1 Autenticação

- `AuthController` usa `Zend_Auth_Adapter_DbTable` contra a tabela `users` (colunas `name`, `password`).
- Senhas em **MD5 sem salt** (`md5($password)`), inclusive na recuperação de senha.
- Sessão guarda `id_user`, `name_user`, `active_user`, `http_authorization` (usuário:senha cifrado com AES-256-CBC cuja chave é `md5($password)`), `uuid`, flags de registro.
- `Snep_AuthPlugin::preDispatch` redireciona para `auth/login` quando não autenticado (exceto `redefine`/`recuperation`).

### 2.2 Autorização (ACL)

- Tabelas `profiles`, `permissions`, `profiles_permissions`, `users_permissions`, `users_queues_permissions`.
- `Snep_PermissionPlugin::preDispatch` resolve o perfil em `Snep_Profiles_Manager::getIdProfile()` e verifica permissão `modulo_controlador_read|write`; o usuário `id_user == 1` (admin) é isento.
- Ações `index` → `read`; `add/edit/remove/duplicate/multiadd/multiremove` → `write`.

## 3. Camada de dados

- `Snep_Db` (singleton) estende `Zend_Db` e cria `Zend_Db::factory('Pdo_Mysql', ...)` a partir de `setup.conf [ambiente]` (`db.host`, `db.username`, `db.password`, `db.dbname`).
- Acesso via `Zend_Db_Select` (com placeholders na maioria dos casos) e SQL bruto em pontos específicos.
- Esquema: 46 tabelas do núcleo + 5 dos módulos (ver `INVENTORY.md §5`).
- Dados de ramais/peers ficam em `peers`; troncos em `trunks`; regras de negócio em `regras_negocio*`; CDR em `cdr`; filas em `queues`, `queue_members`, `queue_peers`; correio de voz em `voicemail_users`, `voicemail_messages`.

## 4. Camada PBX (lib/PBX)

Abstração própria sobre o Asterisk:

| Classe | Responsabilidade |
|---|---|
| `PBX_Interfaces` | Recupera interfaces do banco; dono de uma interface pode ser ramal ou tronco |
| `PBX_Asterisk_Interface` | Interface de canal genérica |
| `PBX_Asterisk_Interface_SIP` / `IAX2` / `KHOMP` / `VIRTUAL` | Tecnologias de canal |
| `PBX_Trunks` / `Snep_Trunk` | Troncos e seu relacionamento com interfaces |
| `PBX_Usuarios` | Ramais (`peers` com `peer_type='R'`) → `Snep_Exten` + interface |
| `PBX_Rules` / `PBX_Rule` | Regras de negócio (`regras_negocio`) e suas ações |
| `PBX_Rule_Action*` | Ações: `DiscarRamal`, `DiscarTronco`, `Queue`, `Playback`, `ExecuteApp`, `Cadeado`, `Restore`, `GoContext`, `Rewrite`, `Ccustos`, `EmailAction`, `ActionLoop` |
| `PBX_Dialplan` | Em tempo de chamada, escolhe a primeira regra ativa/válida por destino, origem, horário e alias de data |
| `PBX_Asterisk_AMI` / `Asterisk_AMI` | Comunicação com o AMI (`lib/Asterisk/AMI.php`; legado `includes/AMI.php`) |
| `PBX_Asterisk_AGI` / `AGI_Request` | Ambiente AGI do Asterisk |
| `PBX_Registry` | Configurações do registro (chaves `default/...` em `core_config`?) |
| `PBX_DatesAliases`, `PBX_ExpressionAliases` | Aliases de datas e expressões |
| `PBX_Relatorio_Chamadas` | Relatórios de chamadas sobre CDR |
| `PBX_Khomp_Info` | Informações das placas Khomp |

## 5. Integração com Asterisk

### 5.1 Arquivos estáticos (deployados pelo pacote)

`/etc/asterisk/extensions.conf` inclui `snep/snep-features.conf`, `custom/preagi.conf`, `custom/posagi.conf`, `snep/snep-conferences.conf`, `snep/snep-parkedcalls.conf`; o contexto `default` delega toda discagem `_X.` ao AGI `snep/snep.php`.

### 5.2 Arquivos gerados pelo SNEP

- `Snep_InterfaceConf::loadConfFromDb()` reescreve `/etc/asterisk/snep/snep-sip.conf`, `snep-sip-trunks.conf`, `snep-iax2.conf`, `snep-iax2-trunks.conf` a partir da tabela `peers`/`trunks` e executa `sip reload` / `iax2 reload` via AMI.
- `Snep_SoundFiles_Manager` reescreve `/etc/asterisk/snep/snep-musiconhold.conf`.
- Filas, membros e correio de voz são lidos pelo Asterisk em **realtime ODBC** (`extconfig.conf`): `queues => odbc,snep`, `queue_members => odbc,snep`, `voicemail => odbc,snep,voicemail_users`, `queue_log => odbc,snep`.
- Peers SIP/IAX são **file-based** (realtime desabilitado para SIP desde a 3.05, conforme `CHANGELOG.txt`).

### 5.3 AMI

- `/etc/asterisk/manager.conf`: usuário `snep`, porta 5038, `webenabled=yes`, permissões amplas (`system,call,log,verbose,command,agent,user,config,originate`), `permit` para 127.0.0.1, 192.168.0.0/16 e 172.17.0.0/16.
- Credenciais em `setup.conf [ambiente]` (`ip_sock`, `user_sock`, `pass_sock`), default `CHANGEME_DB_PASSWORD`.
- Usado para reloads (`sip reload`, `dialplan reload`, `module reload`), status de filas/ramais, comandos CLI.
- Duas implementações: `lib/Asterisk/AMI.php` (nova) e `includes/AMI.php` (legada, ~28 KB).

### 5.4 AGI (execução durante a chamada)

- `agi-bin/snep` é symlink para `arquivos…/agi/` (criado pelo `postinst`).
- `agi/snep.php` é o ponto de entrada chamado pelo dialplan: carrega `Bootstrap.php`, lê a requisição AGI, instancia `PBX_Dialplan`, localiza a regra válida e executa suas ações via `PBX_Asterisk_AGI`.
- AGIs auxiliares: `resolv_interface.php`, `resolv_extension.php`, `resolv_group.php`, `resolv_pickup_group.php`, `get_raw_channel.php`, `peer_services.php` (DND/siga-me), `followme.php`, `dnd.php`, `padlock.php`, `agenda.php`, `monitor.php`, `serviceslog.php`, `voicemail-notify.php`.
- Requer PHP CLI/CGI com `register_argc_argv=On` e `pcntl` habilitado (o `postinst` remove `pcntl_signal` de `disable_functions`).

### 5.5 CDR, filas, gravação e correio de voz

- **CDR:** `cdr_odbc` grava em `cdr` (ODBC → MySQL). Relatórios: `CallsReportController`, `RankingReportController`, `ServicesReportController`, exportação CSV.
- **Filas:** `queues`/`queue_members` via realtime; `queue_log`; `QueuesController` e `Snep_Queues_Manager`.
- **Gravações:** `PBX_Rule` usa `MixMonitor` (aplicação padrão, configurável em `setup.conf [general] record.application/format`); destino `/var/spool/asterisk/monitor` → symlink para `arquivos/`; download por `arquivos/load.php` e relatório de gravações (`RecordReport`).
- **Correio de voz:** Asterisk `app_voicemail` com realtime `voicemail_users`; `externnotify` chama `agi/voicemail-notify.php`, que envia e-mail ao ramal.

## 6. Sistema de módulos

- `Snep_Modules` (singleton) descobre módulos em `modules/`, lendo `info.xml` (`name`, `description`, `author`, `version`, `website`) via `Snep_Module_Descriptor`.
- Módulos registrados no menu e no layout; cada um pode ter controllers, views, ações, bibliotecas e install SQL.
- Módulos presentes: `default`, `billing`, `callback`, `ivr`, `loguser`, `portability`.

## 7. API de serviços (JSON)

- `modules/default/api/index.php`: autenticação HTTP Basic contra `users` (senha MD5) e despacho de serviços em `api/actions/*Service.php` (`CallsReport`, `RankingReport`, `ServicesReport`, `CSV_ExportData`, `CSV_GetParams`, `Contacts`, `Snep`).
- Retorna JSON; usada por integrações externas e por telas de relatório.

## 8. Integrações externas

- **Registro ITC (Opens):** `Snep_Register_Manager`, tabela `itc_register`, endpoint `https://api.opens.com.br/api/v1/` (`setup.conf [system] itc_address`). Envia dados do servidor/empresa; `noregister` permite operar sem registro.
- **Servidor de atualização:** `Snep_Version::getChangelog()` consulta `core_config` (`update_server`) via `Snep_Request`.
- **Portabilidade:** módulo `portability` com rotas/tabelas próprias.

## 9. Layout de implantação original

| Caminho | Conteúdo |
|---|---|
| `/var/www/html/snep` | Aplicação web (document root do Alias `/snep`) |
| `/etc/asterisk` | Configurações do Asterisk (templates + arquivos gerados) |
| `/etc/asterisk/snep` | Configurações específicas do SNEP |
| `/var/lib/asterisk/agi-bin/snep` | Symlink para `agi/` |
| `/var/spool/asterisk/monitor` | Symlink para `arquivos/` (gravações) |
| `/var/lib/asterisk/sounds` | Sons (en, es, pt_BR) |
| `/var/log/snep` | `ui.log`, `agi.log`, `voicemail.log`, symlink para `full` do Asterisk |
| `/var/log/asterisk` | Logs do Asterisk (`logger.conf`) |

## 10. Pontos frágeis arquiteturais (para as próximas fases)

- Acoplamento direto entre UI e sistema de arquivos do Asterisk (necessita permissão de escrita em `/etc/asterisk/snep`).
- Lógica de negócio tanto em PHP web quanto em AGI, sem camada de serviço comum.
- Uso de `exec()`/`shell_exec()` com caminhos e nomes de arquivo variáveis.
- Configuração sensível (`setup.conf`) dentro do document root.
- Sem ORM/migrações: esquema evoluído por scripts SQL aplicados manualmente (`install/database/update/*`).
- Dependência de serviço externo de registro (ITC) no fluxo de autenticação/registro.
