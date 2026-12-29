# DEPENDENCIES.md — Dependências do SNEP 3.06.2

> Fase 2 — Identificação das dependências. Classificação:
> **[C]** Compatível · **[A]** Compatível com ajustes · **[S]** Necessita substituição · **[L]** Necessita ambiente legado isolado · **[X]** Sem solução identificada

## 1. Evidências utilizadas

- `snep_3.06.2_all.deb` → campo `Depends`/`Recommends` (ver abaixo).
- `lib/Zend/Version.php` → `1.12.3`.
- Sintaxe PHP no código: `preg_split(...)[0]` (dereference de array sobre retorno de função) → exige **PHP ≥ 5.4**.
- Funções removidas no PHP 7: `mysql_*`, `each()` → exige **PHP ≤ 5.6** para o código original.
- `includes/setup.conf` e `install/etc/asterisk/*` → caminhos, AMI, ODBC, dialplan.
- Templates de configuração do Asterisk (chan_sip, ConfBridge, app_queue, app_voicemail, cdr_odbc).

`Depends` declarado no `.deb`:
`debconf (>= 1.2.9), apache2, mysql-server, unixodbc, unixodbc-dev, libmyodbc, odbcinst1debian2, libcurl3, libncurses5-dev, php5, php5-cgi, php5-mysql, php5-gd, php5-curl, build-essential, lshw, libjansson-dev, libssl-dev, sox, sqlite3, libsqlite3-dev, libapache2-mod-php5, libxml2-dev, uuid-dev, ttf-bitstream-vera`
`Recommends: opens-asterisk-13`

## 2. Runtime web

| Dependência | Versão original | Papel | Situação em Linux moderno | Classificação |
|---|---|---|---|---|
| PHP | 5.4 – 5.6 (pacote `php5`) | Executa a UI e os AGIs | Removido das distros atuais; PHP 7 remove `mysql_*`/`each()`; ZF 1.12.3 não é compatível com PHP 8 sem patches | **[L]** para execução fiel; **[A]** se modernizado (ZF1-Future ou patches) |
| Apache HTTPD | 2.x + `mod_php` | Servidor web | Apache 2.4 existe; PHP via `mod_php` ou `php-fpm` | **[A]** (snippet usa sintaxe 2.2 → `mod_access_compat`) |
| Zend Framework | 1.12.3 (vendored) | MVC, DB, Auth, Translate, Mail | EOL; funciona em PHP 5.x; em PHP 7/8 requer patches ou fork `zf1-future` | **[A]** / **[L]** |
| MySQL Server | 5.x (`mysql-server`) | Banco `snep` | MySQL 8 existe; MariaDB 10.x/11.x alternativa | **[A]** |
| PDO MySQL (`pdo_mysql`) | php5-mysql | Acesso ao banco | Disponível no PHP moderno | **[C]** |
| Extensão `gd` | php5-gd | Requerida pelo inspector de ambiente | Disponível | **[C]** |
| Extensão `json` | nativa no PHP 5.2+ | API/JSON | Parte do PHP 8 | **[C]** |
| Extensão `gettext` | usada por `Zend_Translate('gettext')` | Traduções `.mo` | Disponível | **[C]** |
| Extensão `openssl` | `Snep_Usuario::encrypt/decrypt` | Cifra de credenciais de sessão | Disponível | **[C]** |
| Extensão `curl` | php5-curl | Integrações/registro | Disponível | **[C]** |
| Extensão `SimpleXML` | `libxml2-dev`/php-xml | Leitura de XML (dashboard, módulos) | Disponível | **[C]** |
| Extensão `pcntl` | necessária nos AGIs (`pcntl_signal`) | Sinais no AGI | Disponível em CLI; `postinst` remove `pcntl_signal` de `disable_functions` | **[C]** |
| Extensão `session` | Zend_Session | Sessão da UI | Disponível | **[C]** |
| `libcurl3` | pacote antigo | Dependência transitiva | Nome mudou para `libcurl4` | **[S]** |
| Suhosin | ajustado pelo `postinst` | Hardening PHP 5 | Inexistente no PHP moderno | **[S]** (remover) |
| `php5-cgi` | AGI via CGI | Executa os AGIs | `php-cgi` existe em versões modernas | **[C]** com PHP moderno |

## 3. Banco de dados e ODBC

| Dependência | Versão original | Papel | Situação | Classificação |
|---|---|---|---|---|
| MySQL Server | 5.x | DB `snep` (51 tabelas) | MySQL 8.0/8.4 ou MariaDB 10/11 | **[A]** |
| Cliente `mysql` | mysql-client | `postinst` e `SystemstatusController` chamam o binário `mysql` | MariaDB fornece o binário | **[A]** |
| unixODBC | unixodbc / odbcinst1debian2 | Asterisk → MySQL (CDR, filas, voicemail) | Pacotes atuais | **[C]** |
| Driver ODBC MySQL | `libmyodbc` | Conexão ODBC | Substituído por `mariadb-connector-odbc` ou `mysql-connector-odbc` | **[S]** |
| `odbc.ini` / `odbcinst.ini` | templates em `install/etc` | DSN `MySQL-snep` | Reconfigurar conforme driver novo | **[A]** |

## 4. Telefonia

| Dependência | Versão original | Papel | Situação | Classificação |
|---|---|---|---|---|
| Asterisk | **13** (recomendado `opens-asterisk-13`) | PBX | Asterisk 18/20 LTS ainda suporta grande parte; 21+ remove chan_sip; 22 removeu mais legados | **[L]** para fidelidade; **[A]** em 16/18/20; **[S]** (migração PJSIP) para 21+ |
| `chan_sip` | incluído | Ramais/troncos SIP | Removido no Asterisk 21 | **[L]** / **[S]** |
| `chan_iax2` | incluído | Ramais/troncos IAX2 | Disponível | **[C]** |
| `chan_dahdi` / DAHDI | `chan_dahdi.conf` | Placas E1/FXS/FXO | Ainda existe; requer driver DAHDI | **[A]** |
| `app_queue` | incluído | Filas | Disponível | **[C]** |
| `app_confbridge` | incluído | Salas de conferência | Disponível | **[C]** |
| `app_meetme` | `meetme.conf` presente | Conferência legada | Removido em versões recentes | **[S]** (usar ConfBridge) |
| `app_voicemail` (ODBC) | incluído | Correio de voz | Disponível; realtime ODBC mantido | **[A]** |
| `app_macro` | usado por `Macro()` no dialplan | Macros do dialplan | Depreciado; ainda presente | **[A]** |
| `cdr_odbc` / `res_odbc` / `func_odbc` | incluídos | CDR e realtime | Disponíveis | **[C]** |
| Khomp (driver/placa) | `khomp.conf`, `lib/PBX/Khomp` | Placas telefônicas brasileiras | Disponibilidade do driver depende do fabricante para kernels atuais | **[X]** até confirmação do fabricante |
| DAHDI / libpri | necessário p/ placas digitais | Interface E1/T1 | Disponível | **[A]** |

## 5. Sistema operacional e utilitários

| Dependência | Versão original | Papel | Situação | Classificação |
|---|---|---|---|---|
| Debian/Ubuntu (base do `.deb`) | Debian 7/8 (PHP 5) | SO alvo original | Ubuntu Server LTS atual | **[A]** para portar; **[L]** container Debian 8 |
| `sox` | sox | Conversão de áudio (MOH, sons, gravações) | Disponível | **[C]** |
| `lshw` | lshw | Info de hardware (status) | Disponível | **[C]** |
| `sqlite3` / `libsqlite3-dev` | sqlite3 | Registro/sessões? (Zend_Cache/DB) | Disponível | **[C]** |
| `build-essential`, `libjansson-dev`, `libssl-dev`, `libncurses5-dev`, `libxml2-dev`, `uuid-dev` | compilação de Asterisk/Khomp | Build do Asterisk | Ajustar versões | **[A]** |
| `ttf-bitstream-vera` | fontes | Gráficos/relatórios (GD) | Disponível | **[C]** |
| gettext (`msgfmt`) | tradução | Gerar `.mo` | Disponível | **[C]** |
| Python 2 (`lib/py/snep`) | diretório vazio no tarball | Possível daemon auxiliar | Não distribuído | **[X]** (código ausente) |

## 6. Serviços externos

| Serviço | Endpoint | Papel | Situação | Classificação |
|---|---|---|---|---|
| Registro ITC (Opens) | `https://api.opens.com.br/api/v1/` | Registro/validação do servidor, UUID | Serviço pode estar descontinuado; fluxo preve `noregister` | **[X]** / desabilitável |
| Servidor de atualização | `core_config.update_server` | Changelog/atualizações | Endpoint não versionado no código | **[A]** (reconfigurável) |

## 7. Front-end (bibliotecas embutidas)

jQuery 1.x, jQuery UI, Bootstrap 3, Bootstrap Select/Toggle/Datetimepicker, Footable, DataTables, Morris.js, Moment.js, intro.js, Prototype/Scriptaculous (legado). Continuam funcionando em navegadores atuais, porém estão desatualizadas (risco de XSS conhecido em jQuery antigo). **[A]**

## 8. Matriz-resumo

| Componente | Classificação |
|---|---|
| PHP 5.6 (ambiente fiel) | **[L]** |
| PHP 8.x + ZF1-Future/patches | **[A]** |
| Apache 2.4 | **[A]** |
| MySQL 5.x original | **[A]** em MySQL 8/MariaDB |
| unixODBC | **[C]** |
| libmyodbc | **[S]** |
| Asterisk 13 | **[L]** |
| Asterisk 16/18/20 | **[A]** |
| Asterisk 21+ | **[S]** (PJSIP) |
| Khomp | **[X]** |
| Registro ITC | **[X]** (desabilitável) |
| Front-end embutido | **[A]** |

## 9. Conclusão da Fase 2

O SNEP 3.06.2 não roda diretamente em uma distribuição Linux atual por causa de três blocos: **PHP 5** (semântica + ZF 1.12.3), **Asterisk 13 com chan_sip** e o **driver ODBC MySQL legado**. O caminho recomendado para a Fase 3 é um ambiente isolado (container/VM) com PHP 5.6, MySQL 5.7/MariaDB compatível e Asterisk 13, preservando o código original; a modernização (Fase 6) deve ser incremental e testada contra esse baseline.
