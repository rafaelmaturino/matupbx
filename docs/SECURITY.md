# Segurança do MatuPBX

Este documento descreve o modelo de segurança do MatuPBX appliance
(imagem gerada por `iso-profiles/sources/editions/matupbx`) e o que mudou em
relação ao SNEP 3.06.2 original.

## Superfície de rede

| Porta | Serviço | Padrão |
|-------|---------|--------|
| 80/tcp | Painel web (Apache + Zend) | liberado apenas para 127.0.0.0/8, 10/8, 172.16/12, 192.168/16 |
| 5038/tcp | AMI (Asterisk Manager) | fechado; `bindaddr = 127.0.0.1` |
| 8088/tcp | HTTP/ARI do Asterisk | desabilitado (`http.conf enabled=no`, `ari.conf enabled=no`) |
| 5060/5061 | SIP | sem regra de firewall: configure troncos e libere explicitamente antes de publicar o servidor |
| 3306/tcp | MariaDB | escuta apenas no socket local |

O firewall é aplicado por `/opt/matupbx/matupbx-provision.sh` na primeira
inicialização (`ufw default deny incoming`). Para publicar o painel na
internet, use túnel SSH ou adicione a regra conscientemente — o projeto não
abre 5038/8088 em nenhuma circunstância.

## Credenciais

A ISO **não** embarca senhas utilizáveis. `install/database/database.sql`,
`install/etc/asterisk/{manager,ari,res_odbc}.conf`, `install/etc/odbc.ini` e
`includes/setup.conf` trazem apenas marcadores `CHANGEME_*`, e o usuário
`admin` é semeado com o hash inválido `'!'` (login impossível).

No primeiro boot, `/opt/matupbx/matupbx-provision.sh`:

1. gera cinco segredos aleatórios (32 caracteres) em `/etc/matupbx/secrets`
   (root, modo 600) e um marcador `.provisioned` que torna a execução
   idempotente;
2. cria/restringe a conta `snep` do MariaDB a privilégios no schema `snep`
   (sem `GRANT OPTION`, sem privilégio global);
3. grava os segredos em `manager.conf`, `ari.conf`, `res_odbc.conf`,
   `/etc/odbc.ini` e `includes/setup.conf` (este último `root:asterisk 0660`);
4. habilita o firewall e escreve a senha inicial do `admin` em
   `/var/lib/matupbx/first-login.txt` (root, modo 600).

O `matupbx-provision.service` roda com `ProtectSystem=yes` e `ProtectHome=true`.
`ProtectSystem=full` tornava todo o `/etc` somente leitura e impedia o próprio
provisionamento de gravar as configurações do Asterisk, do ODBC e do `ufw`;
`yes` mantém `/usr` e `/boot` protegidos sem bloquear `/etc`. O arquivo de
primeiro acesso fica em `/var/lib/matupbx` para não depender de `/root`.

`matupbx-init.service` (executado depois, quando o schema existe) grava o
`password_hash()` do `admin` e reaplica as credenciais/grants do `snep` caso
a imagem tenha sido reconstruída.

## Senhas de usuários

* `lib/Snep/Password.php` centraliza o tratamento: `password_hash()` (bcrypt)
  para gravar, `password_verify()` para conferir.
* Hashes md5 antigos continuam aceitos em `verify()` e são substituídos por
  bcrypt no primeiro login bem-sucedido (`needsRehash()`), o que permite
  atualizar instalações existentes sem reset de senha.
* O login (`AuthController`), o cadastro/edição de usuários (`UsersController`,
  `Snep_Users_Manager`) e a API REST (`modules/default/api/index.php`) usam a
  mesma rotina. Nenhum ponto do código grava md5 novo.
* `users.password` passou a `VARCHAR(255)` (um hash bcrypt tem 60 caracteres;
  o campo antigo tinha 45).
* Exceção consciente: `ConferenceRoomsController` grava md5 no
  `snep-authconferences.conf` porque a aplicação `Authenticate(file,m)` do
  Asterisk compara digest md5 — não é armazenamento de senha de usuário.

## Endpoints e arquivos publicados

* `/etc/httpd/conf/matupbx.conf`: `Options -Indexes`, `Require all denied` para
  `install/`, `configs/`, `docs/`, `lib/`, `bin/` e bloqueio de arquivos
  `*.sql`, `*.conf`, `*.ini`, `*.md`, `*.sh`, entre outros.
* `.htaccess` na raiz da aplicação repete a negação por extensão e desliga
  listagem de diretório — vale também quando a aplicação é copiada para outro
  layout de servidor.
* `includes/ip_status_{peers,trunks,queues}.php` exigem sessão autenticada
  (`includes/session-guard.php`) e não imprimem mais a mensagem do driver PDO.
* `includes/cidades.php` e `includes/estados.php` continuam públicos de
  propósito: alimentam o formulário de auto-registro. Eles só devolvem listas
  de cidades/estados e escapam o parâmetro recebido.

## Execução de comandos externos

Chamadas `exec()` que recebem nomes de arquivo vindos de upload
(`CnlController`, `MusicOnHoldController`, `SoundFilesController`,
`Snep_SoundFiles_Manager`) passaram a usar `escapeshellarg()`.

## Propriedade dos arquivos

* Código da aplicação: `root:asterisk`, `u+rwX,g+rX,g-w,o-rwx` — o servidor
  web não pode reescrever PHP.
* `arquivos/` (uploads de áudio): `http:asterisk 2775`.
* `includes/setup.conf`: `root:asterisk 0660`.
* `/etc/asterisk` e `/etc/odbc*.ini`: grupo `asterisk` (que inclui `http`),
  sem acesso para outros usuários.

## Cadeia de suprimentos

`chroot-setup.sh` fixa as versões e verifica o conteúdo do que baixa:

* aplicação: clone do repositório e `git checkout <commit>` com conferência de
  `rev-parse HEAD`;
* Asterisk: tarball conferido por SHA-256 configurável
  (`MATUPBX_ASTERISK_SHA256`);
* `mariadb-connector-odbc`: commit fixo (a tag `3.2.10` é mutável) com
  conferência de `HEAD` após o clone.

## Como reportar

Abra uma issue privada em <https://github.com/rafaelmaturino/matupbx> ou envie
e-mail para o mantenedor. Descreva a versão da ISO, o passo a passo e o
impacto esperado; não publique detalhes exploráveis antes da correção.

## Verificação rápida

```bash
# nenhuma senha compartilhada nos arquivos publicados
grep -RIn 'sneppass' /var/www/html/matupbx/includes/setup.conf \
    /etc/asterisk/{manager,ari,res_odbc,http}.conf /etc/odbc.ini || echo ok

# AMI e ARI não escutam na rede
ss -ltnp | grep -E ':(5038|8088)\b' || echo ok

# privilégios do usuário da aplicação
mariadb -e "SHOW GRANTS FOR 'snep'@'localhost'"

# hash do admin
mariadb -N snep -e "SELECT LEFT(password,4) FROM users WHERE name='admin'"   # $2y$
```
