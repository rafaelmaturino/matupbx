# MatuPBX

PBX IP livre brasileiro, modernização do **SNEP** (PABX IP open source) para uma
stack atual, rodando em Docker:

- **Asterisk 24** com **PJSIP**
- **PHP 8.6** (interface web SNEP 3.07 modernizada, em `source/snep-3/`)
- **MariaDB 13**
- **Webphone PWA** no navegador (WebRTC)
- **MSoftPhone** — softphone Android (`apps/android-matupbx/`), com push FCM opcional
- CSRF, transcrição de voicemail, parking, filas, URA e os módulos clássicos do SNEP

> Este repositório é a geração atual do MatuPBX. Ele substitui os repositórios
> antigos baseados em Asterisk 20/chan_sip.

## Estrutura

```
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
  por ramal/tronco. Telefonia exposta é alvo constante de fraude.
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
