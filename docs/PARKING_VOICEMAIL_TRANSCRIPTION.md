# Parking · Voicemail visual · Transcrição (2026-12-12)

## Parking (chamadas estacionadas)
- Backend: `res_parking` lot default, parkext 700, posições 701–720, `parkinghints=yes` (hints BLF `park:701@parkedcalls`…), `#72` one-step park.
- Tela **Status → Parked Calls** (`ParkingController`): lista via AMI `ParkedCalls` (polling 5 s: posição, chamador, quem estacionou, tempo) e **Buscar** — Originate do ramal escolhido para a posição no contexto `parkedcalls`. Para webphone, a originação mira a URI do contato WebSocket (`PJSIP/<ramal>-web/<uri>`, via `PJSIPShowEndpoint`), porque pelo endpoint o Asterisk pode escolher o contato do telefone físico no AOR compartilhado. Campo AMI correto no Asterisk 24: `Exten:` (não `Extension:`).
- Permissão: `default_parking_read/write` (profile 1 liberado; demais via tela de perfis).

## Voicemail visual
- Endpoint PJSIP recebe `mailboxes=<ramal>@<contexto>` quando existe linha em `voicemail_users` (MWI/lâmpada; gerado em `loadPjsipConfFromDb`).
- Tela **Voicemail** (`VoicemailController`): lista INBOX/Old/Work/Urgent do spool com data/chamador/duração, `<audio>` inline (play), marcar como lida (INBOX→Old), apagar, transcrever.
  - Usuário cujo login é o ramal só vê a própria caixa; admin/perfil com `voicemail_read` escolhe a caixa.
- Webphone: badge **Voicemail: N** via **polling** do endpoint `voicemail/count` a cada 30s. (O SUBSCRIBE `message-summary` do SIP.js não é respondido pelo Asterisk sobre WS — expira em 32s com warning 408 no cliente, investigado em 12/12; o MWI dos telefones físicos segue pelo `mailboxes=` do PJSIP.)
- Spool: `dirmode=2775`/`filemode=0664` no `voicemail.conf` + `fix_permissions` do entrypoint (grupo www-data/setgid) para o painel poder ler/apagar.

## Transcrição offline (whisper.cpp)
- Engine local: `/usr/local/bin/whisper-cli` + modelo `/usr/share/whisper/ggml-small.bin` (pt-BR, CPU). Instalação reproduzível no `docker/modern/Dockerfile` (ffmpeg/cmake/git + build).
- `Snep_Transcription_Manager` (tabela `transcriptions`, migração `database/migrations/004_transcriptions.sql`): converte para 16 kHz mono, transcreve `-l pt`, grava/atualiza por `entity_type`+`entity_key`.
  - Voicemail: chave `contexto/mailbox/msgXXXX-<mtime>` (sobrevive à pasta INBOX→Old).
  - Gravações: caminho relativo em `arquivos/`.
- Disparos: botão Transcrever na inbox; `externnotify` (`agi/voicemail-notify.php`) lança em background a cada recado novo; CLI para lotes/cron:
  - `php scripts/transcribe.php --scan-voicemail [--mailbox=5501]`
  - `php scripts/transcribe.php --scan-recordings [--limit=N]` (ex.: cron `*/10 * * * * … --scan-voicemail; … --scan-recordings --limit=5`)

## Validado em 2026-12-12
- AMI `ParkedCalls` (vazio) e tela com polling; hints 701–720 registrados.
- Inbox com mensagem sintética: play (200/wav), transcrever pela UI, marcar lida preservando a transcrição, apagar arquivo+transcrição.
- CLI com áudio de fala real: texto reconhecido corretamente.
- Não homologado: Originate **Buscar** (toca ramal real), tecla BLF física, lâmpada MWI com recado real.
- Webphone E2E validado em Chrome headless (SIP.js real) em 2026-12-12: registro 5501-web, recebimento de chamada originada atendida com mídia RTP nos dois sentidos (track remota live) e ligação para a sala 901 com mídia estabelecida — 7/7 checks, CDR `ANSWERED` nos dois sentidos. A originação de teste mirou a URI do contato WS pelo mesmo motivo do Buscar.
