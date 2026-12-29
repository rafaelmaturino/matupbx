# Changelog MatuPBX

Histórico do **MatuPBX** (PABX IP baseado no SNEP, GPLv2). A migração modernizou toda a pilha:

| Componente | SNEP original | MatuPBX |
|---|---|---|
| Sistema operacional | Debian 9 (stretch) / PHP 5.6 oficial | **Ubuntu Server 24.04 LTS** |
| PHP (web + AGI) | 5.6 (web) + 8.2 só no AGI | **PHP 8.6.0** em tudo (web, CLI e AGI) |
| Banco de dados | MySQL 5.x / MariaDB 10.5 | **MariaDB 13.1.2** |
| Asterisk / SIP | Asterisk 13.38.3 + `chan_sip`, `app_macro`, `SIPAddHeader` | **Asterisk 24.0.0 + PJSIP**, dialplan em `Gosub`, `PJSIP_HEADER` |
| Áudios do sistema | `en` (inglês) | **pt_BR** completo (323 arquivos) + `en`/`es` |
| Fuso horário | UTC nos containers | **America/Sao_Paulo** (sistema, PHP, banco) |
| Integração externa | API Opens (ITC, notificações, updates, telemetria) | **Removida** — roda 100% offline |
| Identidade | SNEP / Opens Tecnologia | **MatuPBX** (créditos SNEP/GPLv2 mantidos) |

## 2026-12-12 (P1) — TLS, XSS, jQuery 3.7 e dialplan Gosub

- **HTTPS/WSS:** painel em `https://<host>:8443` (config auto-assinada persistente no bind `certs/`, SANs localhost/LAN/tailnet; 443 é do tailscaled), redirect 80→8443, headers HSTS/X-Frame/nosniff. Webphone por **WSS 8093** (certs do `http.conf` do Asterisk; listener HTTP-TLS), WS puro 8089 p/ dev. Revalidação E2E do webphone sobre HTTPS: 7/7.
- **XSS:** `--apply` do scanner (12) + escapes manuais nos pontos com dados de usuário (callerid de ramais — provado com payload armazenado —, hidden inputs, notificações, datas via `json_encode`). Restam 571 ocorrências, em sua maioria literais de helper.
- **jQuery 3.7.1 + Migrate 3.4.1** (único conserto: `jQuery(window).load/unload` → `.on()` no `geral.js`); testado A/B vs 2.1.3 sem regressões novas.
- **Dialplan:** `Macro()`→`Gosub()` deployado e testado (`ramais-agentes` discando de verdade), `[webdual]` incorporado à fonte, contexto morto `[pjsip-call]` removido. Legado (configs/imagens pré-Ast24) arquivado e removido.

## 2026-12-12 (apps) — PWA do webphone + app Android nativo (Linphone)

- **PWA instalável:** `manifest.webmanifest` + ícones (192/512 maskable) + SW em `/snep/sw.js` (cache só de ícones; nada de HTML autenticado), botão **Install app** via `beforeinstallprompt` e WakeLock durante registro/chamada. Validado em Chromium (SW ativo, prompt disparado, SIP ok). Corrige também `$` usado antes da definição no módulo (quebrava o webphone).
- **App Android** (`apps/android-matupbx/`): Java + **Linphone SDK 5.5.48**, registro/ligar/atender/desligar, transporte UDP/TCP/TLS, ícone adaptativo. APK debug compilado com sucesso (76 MB). Limitações v1: primeiro plano apenas (sem FCM), sem WSS no SDK, badge de voicemail só no PWA/webphone.

## 2026-12-12 (limpeza) — Expurgo de dados de teste para rebuild limpo

- Removido o número de exemplo hardcoded (`30422000`) do placeholder do filtro sngrep (Terminal) e do comentário do `scripts/sngrep.sh`.
- Apagados todos os dados de teste: **CDR (229), queue_log (292), transcriptions (27), rated_calls, tailscale_log, logs_users** truncados; **92 gravações** (wav) removidas; logs do Asterisk/Apache/SNEP e logs Docker truncados; backups antigos (09/12, 12/12 pré-expurgo, ISO da VM e dumps de protótipo) apagados; artefatos de teste em `/tmp` e a captura de tela com o número removidos.
- Novo backup **pós-expurgo** `snep-backup-20261212-114614.tar.gz` (dump sem CDR). Smoke 19/19 após a limpeza. Dados de configuração (tronco/ramais/regras) preservados — são o sistema, não teste.

## 2026-12-12 (fix) — Acesso por IP/nome sem porta

- Apache: HTTPS também na **443 específica da LAN/localhost** (Listen por IP no entrypoint, sem CGNAT/tailnet), redirect HTTP inteligente LAN→443 / demais→8443 e raiz via `HTTP_HOST` (corrige redirect p/ `localhost` ao acessar por IP). `tailscale serve` no daemon embedded: **https://matupbx.example.ts.net/** → painel (proxy p/ 8443).

## 2026-12-12 (fix) — Badge MWI do webphone por polling

- O `SUBSCRIBE message-summary` do SIP.js expirava em 32s sem resposta do Asterisk sobre WS (warning `sip.user-agent-client … 408` no debug do webphone, sem afetar chamadas). Badge agora usa polling de 30s no novo endpoint `voicemail/count` (validado: idle sem warning, contagem correta). MWI de telefone físico inalterado (`mailboxes=` do PJSIP).

## 2026-12-12 (P0) — Commits, backup/restore, rebuild e rotação de segredos

- **Versionado:** repo `source/snep-3` commitado (108 arquivos + submódulos billing/ivr) e **repo Git novo na raiz** (ambiente/configs/docs/scripts/tests; segredos e artefatos fora via `.gitignore`).
- **Backup/restore:** `backups/snep-backup-20261212-101438.tar.gz` (com gravações) e restore **testado** em banco descartável; scripts migrados p/ `mariadb-dump` (MariaDB 13); **cron instalado** (backup diário 02:30, transcrição a cada 10 min).
- **Imagem reconstruída** (`docker-snep:latest`) com whisper.cpp/ffmpeg/TLS/jQuery 3.7 embutidos; container recriado e smoke 19/19 na imagem nova (seed local do pjproject p/ contornar rede do build — ver `docker/modern/Dockerfile.seed`, não versionado).
- **Segredos rotacionados:** SIP 5501/5502 e PINs de voicemail (valores só em `backups/segredos-matupbx-20261212.txt`, 600, fora do git); `manager.conf` 600 (SEC-03); `pjsip_wizard.conf` vazio silencia o erro no log. Webphone revalidado 7/7 com a senha SIP nova.

## 2026-12-12 (P2) — Homologação Fase 8 (rodada executada)

- **Smoke moderno** `tests/smoke_test_modern.sh`: 19/19 PASS (HTTPS, AMI, PJSIP, hints, parking, voicemail, ODBC, banco, whisper, TLS, dialplan).
- **Parking homologado:** chamada estacionada na 701 (via app `Park`), listada por AMI e **resgatada pelo webphone** (`701@parkedcalls`/`ParkedCall`, mídia live, CDR ANSWERED). Parser do evento atualizado para os campos `Parkee*` do Asterisk 24.
- **Voicemail ponta a ponta:** depósito real por fallback sem-atendimento → `msg0000` na INBOX → `externnotify` → **transcrição automática** em background → inbox web com badge/transcript/play.
- **Fila:** chamador entra em `Queue(Suporte)`, membro `Local/5501@webdual` toca telefone+web (atendimento humano pendente; falta regra de negócio de acesso à fila).
- **Bug corrigido:** registro WS de ramais ≠5501 falhava 401 (identificação `-web-id` casava sempre o primeiro endpoint) — gerador agora diferencia pelo `From:` do ramal; **5502-web registra normalmente**.
- Roteiro completo e pendências manuais (DTMF/teclas/URA/externa falada/BLF físico/MWI) em `docs/HOMOLOGATION_ROTEIRO.md`.

## 2026-12-12 — Parking, BLF gerado, voicemail visual e transcrição

- **BLF automático (PJSIP):** `loadPjsipConfFromDb` gera `snep-pjsip-hints.conf` a partir de `peers.blf` (sem hints manuais no `extensions.conf`); ramais 5501/5502 alinhados no banco (`blf=yes`).
- **Parking:** `parkinghints=yes` (hints 701–720) + tela **Parked Calls** via AMI (lista em tempo real e botão Buscar com Originate).
- **Voicemail visual:** `mailboxes=`/MWI na geração PJSIP, tela de inbox (play/marca lida/apaga/transcreve), badge MWI no webphone e spool com grupo www-data (`dirmode=2775`).
- **Transcrição offline:** whisper.cpp (ggml-small, pt-BR) local — CLI `scripts/transcribe.php` (`--scan-voicemail`/`--scan-recordings`), gatilho automático no `voicemail-notify` e texto exibido na inbox; tabela `transcriptions` (migração 004). Detalhes em `docs/PARKING_VOICEMAIL_TRANSCRIPTION.md`.

## 2026-12-10 — Migração finalizada e correções

### NOVO
- **MatuPBX** como nome de divulgação (logo, título, login); containers `docker-MatuPBX` / `docker-MatuPBX-db`.
- **Modo escuro/claro** alternável (ícone de lua), persistido no navegador e seguindo o tema do sistema; fundo navy com brilho, painéis de vidro e sombras de contorno no menu.
- Páginas **Informações** e **Documentação** reescritas em português com as informações do MatuPBX (guia rápido novo).

### MELHORIA
- **Status IP** com IP e latência reais via PJSIP (`Qualify` 60s nos AORs); **Ajuda (?)** funciona em qualquer tela.
- Fuso **America/Sao_Paulo** em sistema, PHP (web+CLI) e MariaDB.

### CORREÇÃO
- Ligação ramal→ramal no PJSIP (canal `PJSIP/` casando com peer `SIP/`), relatório de chamadas (POST), cadastro de usuários/perfis/grupos/filas (contadores PHP 8.6), auditoria estática, remoção de troncos (gate Khomp), codecs no cadastro de ramal (fallback + crases no INSERT), relatório de serviços (`new-report` → `services-report`), relatório analítico, calendário do simulador/relatório no escuro, permissões do perfil `default` (74 itens), login “esqueci a senha” funcional.
- **API da Opens removida**: notificações locais, sem update-check/telemetria/registro ITC/portabilidade externa; `itc_address` vazio.

## 2026-12-09 — Modernização da pilha (Fase 6)

- Parse completo sob PHP 8.2 (0 falhas); 181 chamadas estáticas incompatíveis eliminadas; UI em PHP 8.2/8.6 validada; AGI em PHP 8.2.
- Protótipo moderno Ubuntu 24.04 + PHP 8.6 + Asterisk 24 + MariaDB 13 com PJSIP básico (endpoints, registro e chamada).

## Fases anteriores (SNEP Restore)

- **Recuperação (Fases 1–3):** download/verificação SHA256 do SNEP 3.06.2, auditoria completa e ambiente Docker reproduzível (PHP 5.6, Asterisk 13.38.3, MariaDB 10.5).
- **Atualização 3.07:** upstream Bitbucket, submódulos `ivr`/`billing`, restauração do `loguser`, migração de banco e ODBC.
- **Segurança (Fase 7, 9 lotes):** SQL/comando/CSRF/XSS, senhas com `password_hash`, `setup.conf` fora do webroot, AMI em loopback, recuperação endurecida.
- **Operação:** backup/restore documentados (`scripts/backup_snep.sh`, `scripts/restore_snep.sh`).

