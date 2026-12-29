<p align="center">
  <img src="source/snep-3/images/matu-main-logo.png" alt="MatuPBX" width="240">
</p>

<h1 align="center">MatuPBX</h1>

<p align="center">
  PBX IP livre brasileiro — modernização completa do <strong>SNEP</strong> para uma stack atual,<br>
  rodando em Docker, com webphone no navegador, softphone Android e acesso remoto seguro via Tailscale.
</p>

<p align="center">
  <strong>Asterisk 24 · PJSIP · PHP 8.6 · MariaDB 13 · Docker · WebRTC · Android</strong>
</p>

O MatuPBX preserva a interface e os módulos clássicos do SNEP (ramais, troncos,
rotas, filas, URA, conferências, gravações, CDR, tarifação) e moderniza tudo ao
redor: telefonia em PJSIP, painel web seguro e responsivo ao tema, webphone
instalável, aplicativo Android próprio, correio de voz visual com transcrição
offline em português e rede privada para os ramais fora da LAN.

> Este repositório é a **geração atual** do MatuPBX. Ele substitui as versões
> antigas baseadas em Asterisk 20/`chan_sip`.

## Funcionalidades

### Telefonia

- **Asterisk 24 com PJSIP** — endpoints, AORs, autenticação e transporte modernos,
  substituindo o `chan_sip` legado.
- **Dialplan em `Gosub`** (sem `app_macro`), com `PJSIP_HEADER` no lugar de
  `SIPAddHeader`.
- **BLF automático** — os hints de presença são gerados a partir do cadastro de
  ramais (`peers.blf`), sem edição manual do `extensions.conf`.
- **Parking de chamadas** — posições 701–720 com hints BLF, tela **Parked Calls**
  em tempo real via AMI (posição, chamador, quem estacionou, tempo) e botão
  **Buscar** para resgatar a chamada estacionada.
- **Filas, URA, conferências, grupos de captura e rotas** de entrada/saída
  herdados do SNEP, funcionando sobre a stack nova.
- **Áudios do sistema em pt_BR** completos (323 arquivos), além de `en`/`es`.
- **Status IP** com endereço e latência reais dos ramais via PJSIP
  (`Qualify` periódico nos AORs).

### Webphone PWA

- **Telefone no navegador** via WebRTC/SIP.js, com sinalização segura **WSS**.
- **PWA instalável** — manifesto, ícones maskable, service worker e botão
  *Install app*; funciona como aplicativo no desktop e no celular.
- **WakeLock** durante registro e chamada, para a tela não apagar no meio da
  conversa.
- **Badge de correio de voz (MWI)** com contagem de mensagens novas.
- **Endpoint gêmeo `-web`** para cada ramal: o telefone físico e o webphone
  coexistem no mesmo número, e a discagem simultânea (**webdual**) toca os dois —
  atende quem pegar primeiro.
- Validado de ponta a ponta sobre HTTPS: registro, chamada recebida e originada
  com mídia nos dois sentidos.

### MSoftPhone — aplicativo Android

- **App nativo** (`apps/android-matupbx/`) em Java com **Linphone SDK**: registrar
  ramal, ligar, atender e desligar, com o núcleo SIP do Linphone (áudio, jitter
  buffer e roteamento de áudio do Android).
- **Push FCM opcional** para tocar com o app fechado — ativado apenas se você
  adicionar o seu próprio `google-services.json` (não incluído no repositório).
- **Modo “Registrar via Tailscale”** — trava o servidor no nome MagicDNS da sua
  tailnet; requer o aplicativo Tailscale conectado no aparelho (o MSoftPhone não
  embute daemon de VPN).
- Ícone adaptativo com a identidade MatuPBX; correio de voz pelo código `*500`.

### Correio de voz visual e transcrição

- **Caixa postal visual** no painel: lista INBOX/Old/Work/Urgent com data,
  chamador e duração, player inline, marcar como lida, apagar e transcrever.
  Cada usuário vê a própria caixa; administradores escolhem a caixa.
- **Transcrição offline em português** com **whisper.cpp** (modelo ggml-small,
  CPU, sem nuvem): automática a cada recado novo, por botão na caixa postal ou
  em lote via CLI/cron — inclusive para gravações de chamadas.
- **MWI** nos telefones físicos (`mailboxes=` do PJSIP) e badge no webphone.

### Módulo Tailscale — ramais fora da LAN, sem expor o PBX

Acesso remoto pensado para telefonia: em vez de abrir SIP/RTP para a internet,
o PBX e os aparelhos entram na mesma **rede privada (tailnet)** e os softphones
apontam para o endereço `100.x` ou para o nome MagicDNS do servidor.

- **Módulo no painel** do MatuPBX para configurar e acompanhar o acesso remoto:
  estado do daemon, IP/nome do servidor na tailnet e instruções de conexão.
- **Dois modos de controle:**
  - **Tailscale oficial** — sua tailnet em tailscale.com; o painel orienta a
    geração da chave de acesso.
  - **Headscale opcional** — servidor de controle próprio no stack Docker
    (profile `tailscale` do Compose), com geração de **chaves pré-autorizadas**
    pelo painel para provisionar aparelhos.
- **Daemon embutido ou do host** — o container pode usar o `tailscaled` do host
  (socket compartilhado) ou o daemon embutido, com estado persistido em volume.
- **Painel via `tailscale serve`** — acesso HTTPS ao painel pelo nome MagicDNS
  da tailnet, sem publicar portas na internet.
- **Auditoria** das ações do módulo (log próprio, sem registrar valores de
  chaves).
- No celular, o MSoftPhone registra pelo nome da tailnet com o app Tailscale
  conectado; no computador, o webphone e o painel funcionam pelo mesmo caminho.

### Visual e experiência

- **Identidade MatuPBX** — logo, título e tela de login próprios, mantendo os
  créditos do SNEP.
- **Modo escuro/claro** alternável, persistido no navegador e seguindo o tema
  do sistema; fundo navy, painéis de vidro e sombras de contorno no menu.
- **Dashboard** e telas clássicas do SNEP revisadas sobre **jQuery 3.7**.
- Páginas **Informações** e **Documentação** reescritas em português, com guia
  rápido do MatuPBX; **Ajuda (?)** funcional em qualquer tela.
- **Fuso America/Sao_Paulo** em sistema, PHP e banco — CDR e relatórios no
  horário local.

### Segurança

- **HTTPS/WSS** no painel e no webphone, com redirecionamento de HTTP e headers
  de segurança (HSTS, X-Frame-Options, nosniff).
- Correções de **CSRF, XSS e SQL injection** da auditoria de modernização;
  senhas com **`password_hash`** (bcrypt, com migração do MD5 legado no login).
- **AMI restrito** (loopback/segredo gerado na primeira subida) e configurações
  sensíveis fora do webroot.
- **Sem API externa** — a integração com a Opens (notificações, update-check,
  telemetria, registro ITC) foi removida: o sistema roda **100% offline** na
  sua rede.
- **Nenhuma credencial padrão funcional** neste repositório (veja a seção de
  segurança abaixo).

### Operação

- **Docker Compose** com a stack completa (Asterisk, Apache/PHP, MariaDB) em
  rede host, como um PBX real pede para SIP/RTP sem NAT do Docker.
- **Backup/restore** por scripts, com agendamento diário via cron e restore
  testado; transcrição agendada a cada poucos minutos.
- **Smoke tests** da stack moderna (HTTPS, AMI, PJSIP, hints, parking,
  voicemail, ODBC, banco, whisper, TLS e dialplan) — 19/19 na homologação.
- Migrações de banco versionadas em `database/migrations/`.

## Comparativo: SNEP antigo → MatuPBX

| Item | SNEP original (3.06.2) | MatuPBX (atual) |
|---|---|---|
| Sistema operacional | Debian 9 (stretch) | **Ubuntu Server 24.04 LTS** (Docker) |
| PHP (web + AGI) | 5.6 (web) | **PHP 8.6** em tudo: web, CLI e AGI |
| Asterisk / SIP | Asterisk 13 + `chan_sip` | **Asterisk 24 + PJSIP** |
| Dialplan | `Macro()` (`app_macro`), `SIPAddHeader` | **`Gosub()`**, `PJSIP_HEADER` |
| Banco de dados | MySQL 5.x / MariaDB 10.5 | **MariaDB 13** |
| Áudios do sistema | Inglês (`en`) | **pt_BR completo** + `en`/`es` |
| Fuso horário | UTC | **America/Sao_Paulo** |
| Webphone | Não existia | **PWA instalável** com WebRTC/WSS, WakeLock e badge MWI |
| Ramal no celular | Softphone de terceiros | **MSoftPhone Android** próprio (Linphone), push FCM opcional |
| Telefone + web no mesmo ramal | Não | **Endpoint gêmeo `-web`** com discagem simultânea |
| Acesso remoto dos ramais | Expor SIP na internet ou VPN manual | **Módulo Tailscale/Headscale** com painel e chaves pré-autorizadas |
| Correio de voz | Clássico (telefone/e-mail) | **Visual** no painel + badge no webphone |
| Transcrição de recados | Não existia | **Offline em pt-BR** (whisper.cpp), automática |
| Parking de chamadas | Básico, sem tela | **Tela Parked Calls** em tempo real + botão Buscar |
| BLF / presença | Hints manuais | **Gerados automaticamente** do cadastro de ramais |
| Visual | Tema original do SNEP | **Identidade MatuPBX**, modo escuro/claro, jQuery 3.7 |
| Documentação no painel | Original, parcial | **Informações/Documentação em PT** reescritas |
| Senhas de usuário | MD5 legado | **`password_hash` (bcrypt)** com migração no login |
| Painel web | HTTP | **HTTPS/WSS** + headers de segurança |
| Integração externa | API Opens (telemetria, updates, ITC) | **Removida — 100% offline** |
| Instalação | Manual, em servidor dedicado | **Docker Compose**, backup/restore e smoke tests |

O histórico detalhado da modernização, fase a fase, está no
[`CHANGELOG.md`](CHANGELOG.md) e nos relatórios em [`docs/`](docs/).

## Estrutura do repositório

```text
.
├── docker/                 # Compose + Dockerfiles (stack moderna e legados de referência)
├── configs/asterisk-modern # Configuração do Asterisk 24/PJSIP
├── source/snep-3/          # Aplicação web SNEP modernizada (PHP)
├── apps/android-matupbx/   # MSoftPhone (Android)
├── database/               # Migrações do banco
├── docs/                   # Arquitetura, auditoria e relatórios da modernização
├── scripts/                # Backup/restore e automação
└── tests/                  # Smoke tests
```

## Como subir (Docker)

Pré-requisitos: Docker com Compose, em um host Linux. PBX real pede rede host
(SIP/RTP sem NAT do Docker), como já configurado no Compose.

```bash
git clone https://github.com/rafaelmaturino/matupbx.git
cd matupbx
cp docker/.env.example docker/.env
# Edite docker/.env e defina senhas fortes (MARIADB_ROOT_PASSWORD e MARIADB_PASSWORD).
# O Compose recusa subir sem elas — não há senha padrão funcional neste repositório.
docker compose -f docker/docker-compose.yml up -d --build
```

O painel web sobe no host (Apache/PHP dentro do container `docker-MatuPBX`) e o
banco MariaDB fica em `127.0.0.1:3306` no host.

Para o servidor de controle próprio do acesso remoto (opcional):

```bash
docker compose -f docker/docker-compose.yml --profile tailscale up -d headscale
```

## Segurança — leia antes de expor

- **Não há credenciais padrão funcionais** neste repositório: senhas de banco,
  ARI, AMI, ramal de exemplo e o hash do usuário admin inicial foram
  substituídos por placeholders `CHANGEME_*`. Defina as suas em `docker/.env`
  e nos arquivos de configuração antes de colocar em produção.
- O usuário `admin` inicial vem **sem senha válida** (hash placeholder em
  `source/snep-3/install/database/system_data.sql`). Defina a senha do admin
  diretamente no banco no primeiro acesso (hash `password_hash()` do PHP ou
  MD5 legado, que é migrado para bcrypt no login) e troque-a em seguida.
- Troque a senha do ramal de exemplo `9999` em `configs/asterisk-modern/pjsip.conf`
  ou remova-o.
- O segredo AMI é gerado aleatoriamente pelo entrypoint na primeira subida.
- Não exponha SIP/AMI/ARI para a internet sem firewall, fail2ban e senhas fortes
  por ramal/tronco. Telefonia exposta é alvo constante de fraude. Para ramais
  externos, prefira o acesso via Tailscale/Headscale descrito acima.
- Push FCM é opcional: o app Android só ativa o Firebase se você adicionar o
  seu próprio `google-services.json` (não incluído).

## Origem e licença

O MatuPBX é um fork/modernização do **SNEP**, PABX IP livre brasileiro
(upstream: <https://sourceforge.net/projects/snep/> e
<https://bitbucket.org/snepdev/snep-3>), preservando interface, funcionalidades
e créditos originais. Distribuído sob a **GNU GPL v2** — veja
[`LICENSE`](LICENSE) e `source/snep-3/LICENSE.md`. Asterisk é marca da
Sangoma/Digium; este projeto não é afiliado ao SNEP original nem à Sangoma.

## Estado

Projeto em evolução ativa (uso real em laboratório/produção doméstica).
Profiles legados no Compose (`legacy`, `php8`, `ast20`) são apenas referência
histórica da modernização — para instalações novas, use a stack padrão.
