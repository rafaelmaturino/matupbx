# Ambiente de recuperação (Docker)

Ambiente isolado para executar o SNEP 3.06.2 original: PHP 5.6 + Apache, Asterisk 13 compilado, MariaDB 10.5.

## Pré-requisitos

Docker e Docker Compose instalados no host. Neste host (BigLinux/Manjaro):

```bash
sudo pacman -S --needed docker docker-compose
sudo systemctl enable --now docker
sudo usermod -aG docker "$USER"   # depois faça logout/login
```

## Subir o ambiente

```bash
cd docker
docker compose up -d --build
```

- Painel: http://localhost:8081/snep/ (usuário inicial `admin`, senha `CHANGEME_ADMIN_PASSWORD` — **o primeiro acesso obriga a troca de senha**).
- Após a troca, rode o teste de fumaça com a nova senha: `SNEP_ADMIN_PASSWORD='...' bash tests/smoke_test.sh`.
- SIP: UDP 5060; RTP: UDP 10000-10200.
- AMI/ARI ficam restritos ao loopback do container (regra de segurança do projeto).

## Estrutura

| Caminho | Conteúdo |
|---|---|
| `snep/Dockerfile` | imagem all-in-one (Apache+PHP 5.6, Asterisk 13, AGI) — usa `source/snep-3` (3.07) |
| `snep/entrypoint.sh` | importa o banco no primeiro boot, instala configs do Asterisk, permissões |
| `snep/setup.conf` | configuração do SNEP ajustada ao container |
| `snep/apache-snep.conf` | Alias `/snep` |
| `snep/php-snep.ini` | `register_argc_argv`, limites etc. |
| `docker-compose.yml` | serviços `snep` + `db` |

Dados persistentes:

- Volume Docker `snep-db` (banco MySQL/MariaDB).
- `../configs/asterisk` (configurações do Asterisk).
- `../backups/recordings` (gravações em `arquivos/`).
- `../backups/logs` (logs do SNEP).

## Recriar do zero

```bash
cd docker
docker compose down -v      # apaga o banco e volumes
rm -rf ../configs/asterisk ../backups/recordings ../backups/logs
docker compose up -d --build
```

## Observações

- O código original não é modificado (`original/snep-3` é copiado para dentro da imagem).
- O ambiente é **isolado e não deve ser exposto à internet** (PHP 5.6/Asterisk 13 estão fora de suporte).
- `itc_required=false` e `itc_register.noregister=1` permitem operar sem o serviço externo ITC da Opens.

### Telefones na rede local (áudio)

O Asterisk roda em rede bridge do Docker. Para ramais em outras máquinas da LAN, configure em `/etc/asterisk/sip.conf` (`[general]`):

```ini
externaddr=<IP-do-servidor-na-LAN>
localnet=172.18.0.0/255.255.0.0
```

e use `nat=force_rport,comedia` nos ramais. Sem isso a chamada conecta, mas o áudio (RTP) não passa, pois o SDP anunciaria o IP interno do container.

## Perfis de homologação

```bash
docker compose --profile php8 up -d --build snep-php8   # interface em PHP 8.6 (http://localhost:8082/snep/)
docker compose --profile ast20 up -d --build snep-ast20 # Asterisk 20 paralelo, sem portas publicadas
```

- `snep-php8`: mesma base de código, PHP 8.6, sem Asterisk (páginas que dependem de AMI ficam limitadas).
- `snep-ast20`: mesma imagem SNEP compilada com Asterisk 20.22.0, configurações em `configs/asterisk-ast20` e logs próprios; serve para validar dialplan/AGI antes de migrar.
- Comportamento do serviço principal: rede host (SIP/RTP direto na LAN), painel em `:8081`.
