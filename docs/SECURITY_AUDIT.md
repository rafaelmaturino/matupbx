# SECURITY_AUDIT.md — Auditoria de segurança estática do SNEP 3.06.2

> Fase 1/2 — Auditoria estática do código original. **Nenhuma correção aplicada ainda.**
> Escala: **Crítica**, **Alta**, **Média**, **Baixa**, **Informativa**.
> As correções serão tratadas na Fase 7, uma a uma, com teste de regressão.

## 1. Resumo executivo

| # | Severidade | Achado | Local |
|---|---|---|---|
| S-01 | Crítica | Download sem autenticação e path traversal em `arquivos/load.php` | `arquivos/load.php:21-69` |
| S-02 | Alta | Credenciais padrão fracas e conhecidas (admin, AMI, ARI, MySQL) | `system_data.sql`, `manager.conf`, `ari.conf`, `setup.conf` |
| S-03 | Alta | Senhas com MD5 sem salt; chave de sessão derivada da senha; IV indefinido | `users`/`AuthController`, `Snep_Usuario::encrypt` |
| S-04 | Alta | Ausência total de proteção CSRF | toda a UI |
| S-05 | Alta | XSS sistemático: nenhuma view usa escape | 157 arquivos `.phtml` |
| S-06 | Alta | Superfície de injeção de comando via `exec()` com nomes de arquivo/caminho | `SoundFilesController`, `MusicOnHoldController`, `CnlController`, `Snep_Locale`, `Snep_Log` |
| S-07 | Alta | AMI exposto em todas as interfaces (`bindaddr=[::]`) com permissões totais | `manager.conf:39-57` |
| S-08 | Alta | ARI e HTTP do Asterisk habilitados em `0.0.0.0` com senha fraca | `ari.conf`, `http.conf` |
| S-09 | Alta | Credenciais tentadas devolvidas na resposta da API | `modules/default/api/index.php:96` |
| S-10 | Média | Injeção SQL em pontos com concatenação direta | `ParametersController:193`, `AuthController:109`, `TrunksController:280` |
| S-11 | Média | `setup.conf` com senhas de banco e AMI dentro do document root | `includes/setup.conf` |
| S-12 | Média | Recuperação de senha fraca (código de 6 chars com `rand()`, sem rate-limit, enumeração de usuário) | `AuthController::redefineAction/aleatorio` |
| S-13 | Média | Gravações expostas em diretório web com listagem habilitada | `arquivos/`, `install/snep.apache2` |
| S-14 | Média | Sessão sem hardening (sem HttpOnly/Secure/SameSite explícitos, sem regeneração) | `Bootstrap.php`, `AuthController` |
| S-15 | Média | `displayExceptions=1` em produção e mensagens de erro detalhadas | `application.ini:7,15` |
| S-16 | Média | Permissões frouxas: `arquivos/` 777, `setup.conf` 770 `www-data` | `postinst:356-358` |
| S-17 | Baixa | Bibliotecas JS antigas (jQuery 1.x, Bootstrap 3, DataTables) | `includes/javascript/` |
| S-18 | Baixa | `postinst` executa comandos com valores lidos de `setup.conf` sem quoting | `postinst` |
| S-19 | Informativa | Registro ITC envia dados a serviço externo (`api.opens.com.br`) | `Snep_Register_Manager` |

Este documento é o **ponto de partida**; a Fase 7 fará a análise de exploração e as correções, com testes.

## 2. Detalhamento

### S-01 (Crítica) — Download não autenticado e path traversal — `arquivos/load.php`

```php
$id = $_GET['id'];              // linha 21
$file = $_GET['file'];          // linha 22
...
if(file_exists("$file")){      // linha 59
    header("Location: $file"); // linha 60
}
```

- Não há autenticação, nem validação de caminho.
- `file_exists("../includes/setup.conf")` é verdadeiro a partir de `arquivos/` e o `Location` resultante permite ao navegador buscar o arquivo (expondo credenciais de banco e AMI).
- Também permite baixar gravações de qualquer ramal sabendo o nome.
- **Recomendação:** restringir a `basename`, validar regex `^[0-9A-Za-z_.-]+$`, exigir autenticação, servir via PHP com `readfile` e checar extensão/lista branca.

### S-02 (Alta) — Credenciais padrão

| Credencial | Valor padrão | Evidência |
|---|---|---|
| Usuário web `admin` | `CHANGEME_ADMIN_PASSWORD` (hash MD5 `0192023a7bbd73250516f069df18b500`) | `install/database/system_data.sql` |
| AMI `snep` | `CHANGEME_DB_PASSWORD` | `manager.conf`, `setup.conf`, `socket.modelo.txt` |
| ARI `snepari` | `CHANGEME_DB_PASSWORD` | `ari.conf` |
| MySQL `snep` | `CHANGEME_DB_PASSWORD` | `setup.conf`, `database.sql`, `res_odbc.conf` |
| Conferências | `9901`/senhas em `snep-authconferences.conf` | dialplan |

- Instalações originais mantêm esses valores se não forem alterados.
- **Recomendação:** forçar troca na instalação; documentar; validar no primeiro acesso.

### S-03 (Alta) — Hashing e gestão de segredos

- `AuthController:94`: `setCredential(md5($password))`; `UsersController:160` e `Snep_Users_Manager:46` também usam MD5.
- `$_SESSION["ENCRYPTION_KEY"] = md5($password)` e `http_authorization` cifrado com AES-256-CBC derivado dessa chave; `$secret_iv` **não é definido** em `lib/Snep/Usuario.php:140,153` → IV determinístico derivado de string vazia.
- Segredos SIP são gravados em texto plano em `peers.secret` e em `snep-sip.conf`.
- **Recomendação:** migrar para `password_hash`/`password_verify` (com transição suportando MD5 antigo), regenerar sessão no login, corrigir IV.

### S-04 (Alta) — CSRF

Busca por token CSRF no código: **zero ocorrências**. Ações de escrita (`add`, `edit`, `remove`, `delete`, `duplicate`) aceitam POST/GET sem token. Qualquer site aberto em outro separador pode disparar ações autenticadas.
**Recomendação:** helper de token por sessão + validação em todos os formulários (auditar formulários gerados por `Snep_Form`).

### S-05 (Alta) — XSS

- Não existe nenhuma chamada a `$this->escape()` em views (`grep` = 0 de 157 `.phtml`).
- Exemplos: `contacts/addedit.phtml:19,25,32`, `trunks/addedit.phtml:12,78,126,133`, etc.
- Dados controláveis por usuários com permissão de escrita (nome de contato, tronco, ramal, fila), além de campos vindos do Asterisk (callerid).
- **Recomendação:** escapar na saída (`htmlspecialchars`, helper global), auditar views, manter o layout original.

### S-06 (Alta) — Injeção de comando

Chamadas `exec()` com interpolação:

| Arquivo:linha | Comando |
|---|---|
| `modules/default/controllers/SoundFilesController.php:140,144,232,237,240,301,329` | `sox`, `cp`, `rm`, `mv` com caminhos |
| `modules/default/controllers/MusicOnHoldController.php:296-303,380-382` | `mv`, `sox`, `rm` |
| `modules/default/controllers/CnlController.php:88` | `unzip {$_fileName} -d /tmp` |
| `lib/Snep/Locale.php:226-230` | `sed`/`chown`/`chmod`/`mv` com caminho de configuração |
| `lib/Snep/Log.php:83` | `exec($cmd)` |

Os nomes vêm de uploads (`$_FILES['inputFile']['name']`) e de configurações. Se um nome contiver `;`, `$()`, backticks etc., há execução arbitrária como o usuário do Apache. Também há `System()` no dialplan (`snep-features.conf`, `_*33XXXX` usa `${CALLERID(num)}` e `${EXTEN:3}` em `touch/echo/cp`) — a validar se o CallerID pode conter metacaracteres no canal usado.
**Recomendação:** `escapeshellarg`, validação de nome de arquivo, preferir APIs PHP (`copy`, `rename`, `unlink`) em vez de shell.

### S-07 (Alta) — AMI exposto

`install/etc/asterisk/manager.conf`:
```
bindaddr = [::]        ; todas as interfaces
[snep]
secret = CHANGEME_DB_PASSWORD
permit=127.0.0.1 ... 192.168.0.0 ... 172.17.0.0
read = system,call,log,verbose,command,agent,user,config,originate
write = ...
```
- Qualquer host nas redes listadas, sabendo a senha padrão, controla o PBX (originar chamadas, comandos, config).
- **Recomendação:** `bindaddr=127.0.0.1`, senha forte, permissões mínimas, firewall.

### S-08 (Alta) — HTTP/ARI do Asterisk

`http.conf`: `enabled=yes`, `bindaddr=0.0.0.0`, `bindport=8088`, `enablestatic=yes`; `ari.conf`: `enabled=yes`, usuário `snepari`, senha `CHANGEME_DB_PASSWORD`, `read_only=no`.
**Recomendação:** desabilitar ARI HTTP se não usado, ou bind local + senha forte + TLS.

### S-09 (Alta) — Vazamento de credenciais na API

`modules/default/api/index.php:96`: `error("User or password invalid: {$user}:{$passwd}")` devolve usuário e senha tentados no JSON de erro (e podem cair em logs/proxies).
**Recomendação:** mensagem genérica.

### S-10 (Média) — SQL Injection

| Local | Trecho |
|---|---|
| `modules/default/controllers/ParametersController.php:193` | `... where locale='".$formData['language']."'` |
| `modules/default/controllers/AuthController.php:109` | `... WHERE name='$username'` |
| `modules/default/controllers/TrunksController.php:280` | `mysql_escape_string($this->getRequest()->getParam("trunk"))` (função removida no PHP 7) |
| `modules/billing/lib/Billing/Manager.php:222` | `... WHERE id='{$telco_id}'` |

A maior parte das consultas usa `Zend_Db_Select` com placeholders (positivo), mas esses pontos precisam de parametrização. Ainda existem dezenas de `where("... = '$var'")` a revisar na Fase 7.
**Recomendação:** parametrizar tudo; proibir concatenação.

### S-11 (Média) — `setup.conf` no document root

`includes/setup.conf` contém senhas de banco e AMI. A proteção é apenas `.htaccess` (`<Files ~ "\.conf$"> Deny`) que depende de `AllowOverride All`; o `postinst` deixa o arquivo 770 de `www-data`.
**Recomendação:** mover configuração para fora do webroot (ex.: `/etc/snep/`), com migração compatível.

### S-12 (Média) — Recuperação de senha

- Código de 6 caracteres de um alfabeto de 35, gerado com `rand()` (não criptográfico).
- Sem limite de tentativas; mensagem "User not registered" revela existência do usuário.
- Código armazenado em texto claro em `password_recovery`.
**Recomendação:** `random_int`/`random_bytes`, rate-limit, mensagem genérica, hash do código.

### S-13 (Média) — Gravações expostas

- `arquivos/` fica sob `/snep`; `install/snep.apache2` usa `Options Indexes FollowSymLinks`.
- Nomes previsíveis; `load.php` sem autorização (ver S-01).
**Recomendação:** negar listagem, exigir autenticação, nomes opacos.

### S-14 (Média) — Sessão

- `Zend_Session::start()` sem parâmetros de cookie `HttpOnly`/`Secure`/`SameSite` explícitos.
- Sem regeneração de ID no login.
- Credenciais (senha cifrada) mantidas na sessão.
**Recomendação:** hardening de cookies, `session_regenerate_id` equivalente, não guardar senha.

### S-15 (Média) — Exposição de erros

`application.ini`: `displayExceptions = 1` também em produção; mensagens de exceção podem expor caminhos e SQL.

### S-16 (Média) — Permissões

`postinst`: `chmod -R 777 $wwwdirectory/arquivos`; `chmod 770 includes/setup.conf`; `chown www-data` em `/etc/asterisk/snep` e `/var/log/snep`.
**Recomendação:** 750/640 com grupo dedicado, sem 777.

### S-17 (Baixa) — Bibliotecas front-end antigas

jQuery 1.x/DataTables/Footable antigos; vulnerabilidades XSS conhecidas em versões antigas de jQuery. Atualizar preservando a interface.

### S-18 (Baixa) — `postinst` com variáveis não citadas

`mysql -u$mysql_user -p$mysql_password ...` com valores lidos de `setup.conf`; se o arquivo for manipulado, há injeção de shell na instalação (executada como root).

### S-19 (Informativa) — Registro externo ITC

O fluxo de login/registro consulta `api.opens.com.br` com dados do servidor/empresa. Documentar e permitir desabilitar (`noregister`).

## 3. Pontos positivos observados

- Uso predominante de `Zend_Db_Select` com placeholders.
- `Zend_Auth`/ACL centralizados em plugins.
- `includes/.htaccess` bloqueia `.conf` (quando AllowOverride está ativo).
- Diretórios de biblioteca com `index.php` e `.htaccess` de proteção.

## 4. Limitações desta auditoria

- Análise estática; sem execução dinâmica (fases 7/8).
- Não foram testadas todas as views; a contagem de XSS é por padrão sistêmico.
- A exploração real de S-01 depende da configuração do Apache (AllowOverride); deve ser validada no ambiente da Fase 3.
