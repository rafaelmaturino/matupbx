# INVENTORY.md — Inventário do SNEP 3.06.2

> Fase 1 — Auditoria do código original. Nenhuma modificação foi feita no código nesta fase.

## 1. Artefato de origem

| Item | Valor |
|---|---|
| Projeto | SNEP 3 (SNEP Livre / SNEP PBX) |
| Versão de referência | **3.06.2** (`configs/snep_version` = `3.06.2`) |
| Origem | https://sourceforge.net/projects/snep/files/snep/snep-3/ |
| Arquivo | `snep_3.06.2.tar.gz` (109.220.020 bytes) |
| SHA256 | `bfcbf26ca680cfcbe801d52f050284b50723d5ea9642f9d4e8498f770861b95b` |
| Verificação | **OK** — confere com o `SHA256SUMS.txt` publicado no SourceForge |
| Pacote Debian adicional | `snep_3.06.2_all.deb` (104.745.744 bytes) |
| Data dos arquivos | Aug/Set 2017 (última geração do pacote) |
| Licença | GPLv3 / LGPL (ver `LICENSE.txt`, `LICENCA_BR.txt`; bibliotecas e módulos com GPL/LGPL) |
| Localização preservada | `original/snep-3/` |
| Empacotamento | tarball com raiz `snep-3/` |

Observação: o tarball e o `.deb` contêm o mesmo aplicativo; o `.deb` traz ainda scripts de instalação Debian (`preinst`, `postinst`, `postrm`, `conffiles`) e as dependências declaradas, usadas como evidência na auditoria.

## 2. Estrutura extraída

4.864 entradas no tar; 4.096 arquivos regulares; ~148 MB extraídos.

```
snep-3/
├── agi/                    # Scripts AGI executados pelo Asterisk durante as chamadas
├── application.ini         # Configuração do Zend_Application (MVC)
├── arquivos/               # Gravações de chamadas (web service de download)
├── bin/                    # Catálogos gettext (.po/.mo) e utilitários de tradução
├── Bootstrap.php           # Bootstrap da aplicação web (ZF1)
├── CHANGELOG.txt           # Histórico de versões
├── configs/                # dashboard.xml, titleOptions.xml, snep_version
├── css/                    # Estilos, fontes, temas (Bootstrap 3, jQuery UI, Footable)
├── images/                 # Imagens da interface
├── includes/               # setup.conf, AMI.php legado, helpers JS, funções PHP
├── index.php               # Front controller da interface web
├── inspectors/             # Verificações de ambiente (AGI, logs, permissões, extensions, sons)
├── install/
│   ├── database/           # schema.sql, system_data.sql, core-cnl.sql (base CNL), updates
│   ├── etc/asterisk/       # Templates de configuração do Asterisk + subdir snep/
│   ├── sounds/             # Pacotes de áudio do Asterisk (en, es, pt_BR)
│   ├── snep.apache2        # Snippet do VirtualHost/Alias Apache
│   └── socket.modelo.txt   # Modelo do usuário AMI
├── lang/                   # Traduções do Zend_Validate
├── lib/
│   ├── Asterisk/           # Classes legadas de AGI/AMI
│   ├── linfo/              # Biblioteca de informações do sistema (server status)
│   ├── PBX/                # Camada de abstração PBX/Asterisk
│   ├── py/                 # snep/snepd (Python) — diretório vazio no tarball
│   ├── Snep/               # Biblioteca principal do SNEP
│   └── Zend/               # Zend Framework 1.12.3 (vendored)
├── modules/                # Módulos: default, billing, callback, ivr, loguser, portability
├── scripts/                # backup-snep, copia_audio.sh, migra_peers.sh, disable_realtime.sh
└── README.md / README-pt_BR.md / CHANGELOG.txt / LICENSE*.txt
```

### 2.1 Contagem por tipo de arquivo

| Extensão | Qtd | Extensão | Qtd |
|---|---:|---|---:|
| `.php` | 2.816 | `.phtml` | 157 |
| `.xml` | 490 | `.png` | 127 |
| `.html` | 172 | `.js` | 62 |
| `.css` | 54 | `.conf` | 48 |
| `.sql` | 20 | `.sh` | 14 |
| `.txt` | 9 | `.wsdl` | 8 |
| `.gif` | 7 | `.py` | 6 |
| `.mo` | 6 | `.md` | 6 |
| `.jpg` | 6 | `.xsd` | 5 |
| `.woff/.ttf/.otf` | 8 | demais | - |

### 2.2 Linhas de código PHP

| Componente | LOC PHP | Arquivos PHP |
|---|---:|---:|
| `lib/Zend` (ZF 1.12.3 vendored) | 494.070 | 2.498 |
| `lib/linfo` (biblioteca de sistema) | 16.786 | 65 |
| `modules` (default + módulos) | 17.478 | 74 |
| `lib/Snep` | 12.115 | 79 |
| `lib/PBX` | 6.246 | 41 |
| `lib/Asterisk` (legado) | 2.636 | 5 |
| `includes` | 1.476 | 10 |
| `agi` | 1.276 | 17 |
| `inspectors` | 541 | 5 |
| `install` | 150 | 2 |
| `scripts` | 18 | 1 |
| **Total declarado** | **556.342** | 2.816 |
| **Total sem `lib/Zend` e `lib/linfo`** | **45.486** | 253 |

## 3. Stack identificada

| Camada | Tecnologia | Evidência |
|---|---|---|
| Aplicação web | PHP (estilo PHP 5) | `index.php`, `application.ini`, pacote `.deb` depende de `php5` |
| Framework | **Zend Framework 1.12.3** | `lib/Zend/Version.php` → `const VERSION = '1.12.3'` |
| Padrão | MVC (ZF1) + biblioteca de domínio própria | `Bootstrap.php`, `modules/*/controllers`, `views/scripts`, `lib/Snep` |
| Banco de dados | **MySQL** (InnoDB/utf8) via PDO (`pdo_mysql`) | `lib/Snep/Db.php` → `Zend_Db::factory('Pdo_Mysql')`; `.deb`: `mysql-server`, `php5-mysql` |
| Servidor web | **Apache 2** (+ mod_php) | `.deb`: `apache2`, `libapache2-mod-php5`; `install/snep.apache2` |
| PBX | **Asterisk 13** (recomendado no pacote) | `.deb`: `Recommends: opens-asterisk-13`; templates em `install/etc/asterisk` |
| Integração PBX | Geração de arquivos `.conf` + AMI + AGI | ver `ARCHITECTURE.md` |
| CDR/CEL | ODBC (Asterisk → MySQL) | `cdr_odbc.conf`, `cel_odbc.conf`, `res_odbc.conf`, `func_odbc.conf`, `.deb`: `unixodbc`, `libmyodbc` |
| ODBC | unixODBC + driver MySQL (`libmyodbc`) | `.deb`; `install/etc/odbc.ini`, `odbcinst.ini` |
| Áudio | sox | `.deb`: `sox`; `exec("sox ...")` em controladores |
| Tradução | gettext (`.po`/`.mo`) + Zend_Translate | `bin/*.po`, `lang/`, `Snep_Locale` |
| Hardware telefônico | Khomp (placas FXS/FXO/E1) | `khomp.conf`, `lib/PBX/Khomp`, `enable_khomp` |
| Interface | HTML5 + Bootstrap 3 + jQuery 1.x + jQuery UI + Footable + Morris.js + DataTables | `css/`, `includes/javascript/` |
| Autenticação | Zend_Auth (DbTable) + ACL de perfis/permissões | `AuthController.php`, `Snep_PermissionPlugin` |
| Registro externo | Serviço "ITC" da Opens (`https://api.opens.com.br/api/v1/`) | `setup.conf [system]`, tabela `itc_register`, `Snep_Register_Manager` |

## 4. Módulos do sistema (`modules/*/info.xml`)

| Módulo | Nome declarado | Versão | Função |
|---|---|---:|---|
| `default` | núcleo da interface | - | Administração completa (ramais, troncos, rotas, filas, URA, relatórios, usuários...) |
| `billing` | Billing Module for SNEP | 1.0 | Tarifação por tronco e tempo |
| `callback` | Callback Module | 2.1 | Callback |
| `ivr` | IVR | 1.0 | URA |
| `loguser` | LogUser Module | 1.0 | Auditoria das ações na interface |
| `portability` | Portability | 1.0 | Portabilidade numérica |

## 5. Banco de dados

### 5.1 Núcleo (`install/database/schema.sql`)

46 tabelas InnoDB/utf8, agrupadas por domínio:

- **Chamadas/CDR:** `cdr`, `time_history`, `services_log`, `queue_log`.
- **Ramais e grupos:** `peers`, `grupos`, `core_groups`, `core_peer_groups`, `core_binds`, `core_binds_exceptions`.
- **Filas:** `queues`, `queue_members`, `queue_peers`, `queues_agent`.
- **Troncos e custos:** `trunks`, `ccustos`.
- **Regras de negócio (rotas):** `regras_negocio`, `regras_negocio_actions`, `regras_negocio_actions_config`, `expr_alias`, `expr_alias_expression`, `date_alias`, `date_alias_list`.
- **Usuários/permissões:** `users`, `profiles`, `permissions`, `profiles_permissions`, `users_permissions`, `users_queues_permissions`, `password_recovery`.
- **Configuração/registro:** `registry`, `core_config`, `core_notifications`, `itc_register`, `itc_consumers`.
- **Mídia e correio de voz:** `sounds`, `voicemail_users`, `voicemail_messages`.
- **Portabilidade/contatos:** `contacts_group`, `contacts_names`, `contacts_phone`.
- **Base geográfica CNL:** `core_cnl_country`, `core_cnl_state`, `core_cnl_city`, `core_cnl_prefix`, `core_country`, `core_state`, `core_city`.

### 5.2 Módulos

- `modules/billing/install/schema.sql`: 4 tabelas.
- `modules/loguser/install/schema.sql`: 1 tabela.
- `modules/portability/install/routes.sql`: dados/rotas de portabilidade.

Total estimado: **51 tabelas** (46 núcleo + 5 módulos).

### 5.3 Dados iniciais

- `install/database/system_data.sql`: perfis, permissões, configurações e o usuário padrão `admin`.
- `install/database/core-cnl.sql` (3,6 MB): base de países/estados/cidades/prefixos (CNL).

## 6. Integração com Asterisk (arquivos fornecidos)

Templates em `install/etc/asterisk/` (44 arquivos) e `install/etc/asterisk/snep/` (9 arquivos):

- **Dialplan:** `extensions.conf`, `snep/snep-features.conf`, `snep/snep-conferences.conf`, `snep/snep-parkedcalls.conf`, `custom/preagi.conf`, `custom/posagi.conf`, `custom/eof.conf`.
- **Canais:** `sip.conf`, `iax.conf`, `chan_dahdi.conf`, `khomp.conf`, `h323.conf`.
- **Ramais/troncos gerados pelo SNEP:** `snep/snep-sip.conf`, `snep/snep-sip-trunks.conf`, `snep/snep-iax2.conf`, `snep/snep-iax2-trunks.conf`.
- **Filas/agentes:** `queues.conf`, `agents.conf`.
- **Conferência/estacionamento:** `confbridge.conf`, `meetme.conf`, `res_parking.conf`, `snep/snep-parkedcalls.conf`, `snep/snep-authconferences.conf`.
- **AMI:** `manager.conf` (usuário `snep`, porta 5038).
- **CDR/ODBC:** `cdr.conf`, `cdr_odbc.conf`, `cel.conf`, `cel_odbc.conf`, `res_odbc.conf`, `func_odbc.conf`, `extconfig.conf`.
- **Diversos:** `features.conf`, `modules.conf`, `logger.conf`, `rtp.conf`, `musiconhold.conf`, `voicemail.conf`, `http.conf`, `ari.conf`, `statsd.conf`, `say.conf`, `codecs.conf`, `acl.conf`, `cli_aliases.conf`.

## 7. Sons e idiomas

- `install/sounds/`: pacotes oficiais do Asterisk em WAV — `en` (core + extra), `es` (core), `pt_BR` (core), total ~94 MB.
- Traduções da interface: `bin/{en,es,pt_BR}.{po,mo}` e `lang/Zend_Validate/{en,es,pt_BR}`.
- Idioma padrão em `setup.conf`: `pt_BR` (locale e language).

## 8. Empacotamento e scripts operacionais

- `install/snep.apache2`: Alias `/snep` → `/var/www/html/snep`, `AllowOverride All`, `php_value` (memory_limit 128M, upload 5M, max_execution_time 90).
- `.deb` `postinst`: cria links (`/var/lib/asterisk/agi-bin/snep`, monitor → arquivos), ajusta php.ini (`register_argc_argv`, `max_input_vars=3000`, suhosin, remove `pcntl_signal` da lista `disable_functions`), instala banco, sons e configurações do Asterisk, ajusta permissões (setup.conf 770 www-data; arquivos 777).
- `scripts/backup-snep/`: conjunto de scripts de backup (banco + diretórios).
- `scripts/copia_audio.sh`, `migra_peers.sh`, `disable_realtime.sh`.

## 9. Resumo de versões originais

| Componente | Versão original |
|---|---|
| SNEP | 3.06.2 |
| Zend Framework | 1.12.3 |
| PHP | 5.x (pacote Debian `php5`; sintaxe exige ≥ 5.4, ver `DEPENDENCIES.md`) |
| Asterisk | 13 (recomendado pelo pacote; templates compatíveis com chan_sip/ConfBridge) |
| MySQL | 5.x (`mysql-server` da época) |
| Apache | 2.x (`apache2`, sintaxe 2.2 no snippet) |
| unixODBC + libmyodbc | pacotes Debian da época |
| Khomp | driver/placa opcional |
