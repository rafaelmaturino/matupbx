# MatuPBX — guia prático

Este guia cobre o primeiro acesso e as verificações mínimas depois de instalar
a ISO do MatuPBX. Para instalar a imagem, veja [INSTALL_GUIDE.md](INSTALL_GUIDE.md);
para o modelo de segurança, [SECURITY.md](SECURITY.md).

> A ISO é pré-lançamento até ser publicada após o build e o gate openQA.
> Use uma rede isolada de teste e não exponha o painel à Internet.

## Primeiro boot

1. Inicie o sistema instalado e aguarde a conclusão de
   `matupbx-provision.service` e `matupbx-init.service`.
2. Leia as credenciais iniciais (somente root):

   ```sh
   sudo cat /var/lib/matupbx/first-login.txt
   ```

   O arquivo traz a senha do usuário `admin` gerada nesta instalação. Os
   demais segredos ficam em `/etc/matupbx/secrets` (root, modo 600).
3. Acesse o painel em `http://IP_DO_SERVIDOR/matupbx` a partir da rede local.
4. Troque a senha do `admin` no primeiro acesso.

## Serviços

```sh
systemctl status httpd mariadb asterisk matupbx-provision matupbx-init
systemctl is-enabled httpd mariadb asterisk matupbx-provision matupbx-init
```

O `matupbx-provision` é oneshot: depois do primeiro boot ele aparece como
`inactive (dead)` com `RemainAfterExit=yes`; o marcador
`/etc/matupbx/.provisioned` evita uma segunda execução.

## Verificações rápidas

```sh
# AMI e ARI não devem escutar na rede
ss -ltnp | grep -E ':(5038|8088)\b' || echo ok

# O painel não deve listar diretórios nem servir arquivos de configuração
curl -sI http://127.0.0.1/matupbx/ | head

# A conta da aplicação não tem privilégios globais
sudo mariadb -e "SHOW GRANTS FOR 'snep'@'localhost'"

# O admin usa bcrypt, não o hash inválido do seed
sudo mariadb -N snep -e "SELECT LEFT(password,4) FROM users WHERE name='admin'"
```

## Teste funcional mínimo

Antes de considerar a instalação utilizável, valide em uma rede isolada:

- login no painel com o `admin` e troca de senha;
- criação de um ramal SIP e registro de um softphone;
- chamada entre dois ramais;
- criação de uma fila e entrada de um agente;
- gravação de chamada e download pela interface;
- voicemail via ODBC (deixar recado e ouvir);
- reinício do servidor sem perda de configuração;
- backup e restauração do banco e dos áudios.

## Arquivos úteis

| Caminho | Conteúdo |
|---|---|
| `/var/www/html/matupbx` | código da aplicação |
| `/var/www/html/matupbx/includes/setup.conf` | configuração da aplicação |
| `/etc/matupbx/secrets` | segredos gerados por instalação |
| `/var/lib/matupbx/first-login.txt` | senha inicial do `admin` |
| `/etc/asterisk` | configuração do Asterisk |
| `/var/log/matupbx` | logs da aplicação |
| `/var/lib/asterisk` | sons e gravações |

## Problemas comuns

- **Não consigo logar no painel:** confirme que o primeiro boot terminou e que
  `/etc/matupbx/.provisioned` existe. Sem ele, o `admin` ainda está com o hash
  inválido do seed.
- **Fila/ramal sem áudio:** confira o registro SIP em
  `asterisk -rx "sip show peers"` e as regras de firewall.
- **Voicemail falha:** valide o DSN `MySQL-snep` com
  `isql -v MySQL-snep` e o módulo `app_voicemail_odbc`.
