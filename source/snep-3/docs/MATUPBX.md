# MatuPBX — Guia rápido

**MatuPBX** é um PABX IP para empresas, baseado no SNEP (Opens Tecnologia, GPLv2) e modernizado para a pilha atual: **Ubuntu Server 24.04 · PHP 8.6.0 · MariaDB 13.1.2 · Asterisk 24.0.0 (PJSIP)**.

## Primeiro uso

1. Acesse o painel e entre com o usuário administrador.
2. Na troca de senha forçada, defina uma senha forte.
3. Crie os **ramais** (Cadastros → Ramais), os **troncos SIP** e as **Regras de Negócio** (rotas de entrada/saída).
4. No **Status IP** você acompanha registro, IP e latência de cada ramal/tronco em tempo real.

## Ramais e telefonia

- **Ramal → ramal:** crie a regra *Internas — Ramal para Ramal* (já ativa) com a ação **Discar Ramal**.
- **Sair pela operadora:** regra de saída com o destino (ex.: `0.` ou regex) e ação **Discar Tronco**, usando o tronco SIP cadastrado.
- **Entrar:** regra de entrada casando DID/número com a ação desejada (ramal, fila, IVR ou correio de voz).
- **Filas:** Cadastros → Filas; adicione membros e aponte uma regra para a ação **Queue**.
- **URA (IVR):** ação **IVR** na regra, com o arquivo de áudio do menu (os prompts do sistema estão em português pt_BR).
- **Conferência:** salas em Cadastros → Salas de Conferência (código 9xx).
- **Correio de voz:** ative no ramal (campos de caixa postal/workspace); mensagens ficam em *Relatórios* e na gravação.

## Relatórios e gravação

- **Chamadas do Período:** filtre por período/origem/destino e clique em *Mostrar Relatório* (analítico ou sintético).
- **Gravação:** ative `record` na regra; os áudios ficam em `arquivos/` e podem ser baixados pelo relatório.
- **Log de Controle de Usuário:** todas as alterações do painel são registradas (usuário, IP, ação) em *Status → Auditoria/Logs*.

## Perfis e permissões

Usuários sem permissão no perfil veem o menu, mas as telas são bloqueadas. Em **Usuários e Perfis → Perfis → Permissões**, marque os recursos (leitura/escrita) do perfil — o perfil `default` já vem com acesso total.

## Modo escuro

Ícone de **lua** no topo do painel: alterna claro/escuro, salva a preferência no navegador e segue o tema do sistema enquanto você não escolher manualmente.

## Manutenção

- Dois containers: `docker-MatuPBX` (painel + Asterisk) e `docker-MatuPBX-db` (MariaDB).
- Subir/baixar tudo: na pasta `docker/`, `docker compose up -d --build` / `docker compose down`.
- Backup: dump do banco + `/etc/asterisk` + `/etc/snep/setup.conf` (scripts em `scripts/`).

## Licença

Software livre sob a **GNU GPL v2**, sem garantia. Baseado no SNEP (Opens Tecnologia); a modernização é do MatuPBX.


## Esqueci a senha — como resetar

O envio por e-mail **não está ativo** nesta instalação (não há servidor SMTP/sendmail configurado), portanto o link "Esqueci a senha" foi removido da tela de login. Para redefinir a senha de um usuário do painel, o **administrador** faz assim:

### Pelo painel (recomendado)

1. Entre com um usuário **administrador**.
2. Vá em **Usuários e Perfis → Usuários → editar** o usuário que esqueceu a senha.
3. No campo **Senha**, digite a nova senha (mínimo de 5 caracteres) e clique em **Salvar**.

> Se a senha for a padrão (`CHANGEME_ADMIN_PASSWORD`), o sistema força a troca no próximo login.

### Pelo terminal (emergência — ninguém consegue entrar)

```bash
# entra no banco (pede a senha do MariaDB)
docker exec -it docker-MatuPBX-db mariadb -usnep -p snep

# gera o hash da nova senha (rode no host e copie o valor)
php -r "echo password_hash('SUA_NOVA_SENHA', PASSWORD_BCRYPT), PHP_EOL;"

UPDATE users SET password = '<hash-copiado>' WHERE name = 'USUARIO';
```

Depois, acesse o painel normalmente com a nova senha.

### E-mail (opcional, futuro)

Para o envio automático voltar a funcionar, é preciso configurar um **SMTP/sendmail** no servidor (remetente `noreply@matupbx.com.br`) e religar o link na tela de login.

## sngrep — captura SIP

O **sngrep** (GPLv3) está instalado no container `docker-MatuPBX` para depurar sinalização SIP (INVITE, REGISTER, OPTIONS, respostas do provedor).

```bash
# terminal interativo (loopback: ramais locais + qualify)
scripts/sngrep.sh

# interface da LAN/provedor
scripts/sngrep.sh -d enp3s0

# filtrar por número (match expression)
scripts/sngrep.sh -d any 30422000
```

No sngrep: **Enter** abre o detalhe da chamada, **F2** salva em pcap, **F3** busca no fluxo, **Esc** volta/sai. O compose concede `NET_RAW`/`NET_ADMIN` ao container para a captura funcionar (`network_mode: host`).

> Observação: chamadas da LAN (ex.: tronco do provedor) são vistas na interface da LAN (`enp3s0`); o tráfego local ramal↔Asterisk aparece em `lo`. Ajuste `-d` conforme o caso.

## Regras de negócio — expressões de origem/destino

Nas regras (Origem/Destino), os tipos mais usados são `RX` (regex), `AL` (alias
de expressão), `G` (grupo de ramais), `R` (ramal), `T` (tronco) e `X` (qualquer).

Para `RX` e `AL`, a expressão é convertida para regex PHP assim:

| Símbolo | Significado | Vira |
|---|---|---|
| `X` | um dígito (0-9) | `[0-9]` |
| `Z` | um dígito (1-9) | `[1-9]` |
| `N` | um dígito (2-9) | `[2-9]` |
| `[2-5]` / `[6-9]` | um dígito da faixa | `[2-5]` |
| `_` | início do padrão (ignorado) | _(nada)_ |
| `|` | separador de alternativas (ignorado) | _(nada)_ |
| `*` | asterisco literal | `\*` |
| `.` | um ou mais caracteres (**qualquer número**) | `.+` |
| `!` | zero ou mais caracteres (**qualquer coisa**) | `.*` |

Exemplos práticos (campo Destino):

| Expressão | Casa | Uso |
|---|---|---|
| `RX:!` | qualquer destino (inclusive vazio) | aceitar qualquer número |
| `RX:.` | qualquer número não-vazio | idem |
| `RX:.X` | qualquer número terminando em dígito | DID em qualquer formato |
| `RX:559230422009` | somente esse DID (com 55) | DID exato |
| `RX:92.` | números começando com 92 (DDD) | faixa regional |
| `AL:2` | alias "Celular Local" (`[6-9]XXXXXXX`, `9[6-9]XXXXXXX`) | celular local |
| `AL:4` | alias "Celular LDN" (DDD + celular, ex.: `92988524751`) | celular longa distância |

> O resultado é ancorado (`^...$`): `RX:.` casa a string inteira, não um trecho.

## Tronco SIP com usuário/senha (qualquer provedor)

Troncos SIP **com autenticação** (usuário/senha que registra no provedor) são
gerados automaticamente, sem ajuste por provedor:

- **Registro outbound**: `[<tronco>-reg]` com `server_uri`/`client_uri` do
  host informado, `outbound_auth`, `endpoint=<tronco>` + `line=yes`.
- **Identificação de entrada (identify)**: pelo IP/host do provedor **e por
  todos os registros A do hostname** resolvidos na geração — INVITEs de
  qualquer egress do provedor são aceitos. Sem `auth=` de entrada (o Asterisk
  não desafia o provedor com 401; só `outbound_auth` para o REGISTER).
- **Discagem**: `PJSIP/<tronco>/sip:<numero>@<host>` (URI completa).
- **Transporte**: UDP (porta do campo Porta); `qualify` por OPTIONS a cada 60s.

Limites atuais (precisam de ajuste manual se o provedor exigir):

- Transporte **TCP/TLS** (hoje só UDP);
- Provedor que entrega INVITEs de IPs fora dos registros A do hostname
  (adicionar `match=<IP>` extras na seção identify em `lib/Snep/InterfaceConf.php`);
- Formato do DID/número discado (com/sem `55`, com/sem DDD) — ajustar a
  expressão da regra de entrada/saída conforme o provedor;
- Atrás de NAT: port-forward UDP 5060 e RTP 10000-10200 no roteador
  (o `external_*`/`local_net` do transporte já são universais — ver código).
