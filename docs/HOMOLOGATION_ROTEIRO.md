# Roteiro de Homologação — Fase 8 (P2) — executado em 2026-12-12

Legenda: ✅ comprovado · ◐ parcial (automatizado, falta o gesto humano) · ○ pendente manual

## Item 8 — Smoke test moderno ✅
`tests/smoke_test_modern.sh` — **19/19 PASS** (1 WARN: login admin só com `SNEP_ADMIN_PASSWORD`).
Cobre: containers, HTTPS :8443 + redirect, AMI ParkedCalls, ramais Avail, tronco Registered,
transports ws/wss, 22 hints, parking lot, voicemail users, ODBC, banco (55 tabelas/transcriptions),
whisper+modelo, certificado TLS, dialplan sem `Macro(`. Rodar: `./tests/smoke_test_modern.sh`

## Item 7 — Telefonia com aparelhos

### Parking ✅ (lot/lista/pickup) · ◐ (estacionar por DTMF)
- Estacionar via app `Park` (originate `Local/901@default` → conferência): **estacionou na 701** (`Parking 'Local/901@default-00000003;1' … at space 701`), listou via AMI `ParkedCalls` (campos `Parkee*` do Ast24 — parser corrigido).
- Pickup pelo webphone (originação mirando o contato WS → `parkedcalls/701`): canal `701@parkedcalls Up ParkedCall(default,701)`, mídia live, desligou limpo. CDR `dst=701 lastapp=ParkedCall ANSWERED`.
- **Manual pendente:** numa ligação real entre 5501↔5502, discar `#72` para estacionar e `701` para buscar pelo telefone; conferir a tela **Parked Calls** durante a espera.
- Observação: chamadas estacionadas via ponte com telefone físico caem se o lado remoto desligar (comportamento normal de bridge).

### BLF ◐
- Hints 5501/5502 (watchers) e 701–720 `@parkedcalls` registrados ✔.
- **Manual pendente:** tecla BLF num aparelho programada para 5501/5502 (e 701) — conferir LED aceso em chamada e captura tocando pela tecla.

### Voicemail visual ✅ (depósito/inbox/transcrição) · ◐ (lâmpada MWI)
- Depósito real: ligação 5502-web → 5501 sem atendimento (timeout 60s) → fallback `VoiceMail(5501,u)` → mensagem `msg0000.wav` na INBOX.
- `externnotify` disparou (`voicemail.log`), transcrição automática em background gravou na tabela `transcriptions`, inbox web listou com badge “nova” e bloco de transcrição, play 200/wav. Mensagem de teste removida após a prova.
- **Manual pendente:** conferir a **lâmpada MWI** no telefone 5501 após um depósito; ouvir a mensagem pela inbox com voz real e o texto da transcrição de fala humana (engine já provada com áudios reais em teste isolado).

### Fila ◐
- Chamador (webphone) entra em `Queue(Suporte)`; membro `Local/5501@webdual` toca os dois legs (telefone + web) — CDR `Dial NO ANSWER` nas tentativas sem atendimento no 5501.
- **Manual pendente:** atender no 5501 durante a distribuição; criar regra de negócio de acesso à fila (hoje não há número que caia na `Suporte` — a entrada foi direta pela aplicação `Queue`).

### Webphone ✅ sinalização/mídia · ◐ áudio humano
- **Bug corrigido:** registro WS de qualquer ramal exceto 5501 falhava com 401 (identificação pelo primeiro `-web-id`). Gerador agora diferencia pelo `From:` do ramal; 5502-web registra normalmente.
- Registrar/ligar/receber validados em Chromium (5501 e 5502): mídia RTP live, CDR ANSWERED nos dois sentidos.
- **Manual pendente:** conversa com microfone/áudio reais pelo navegador (navegador com mídia fake nos testes).

### Transferência · Captura · Siga-me/DND · URA · Externa falada ○
- Executar com os aparelhos (roteiro manual):
  1. 5501→5502 atendida; transferir pela tecla/flash do aparelho para 5501-web ou tronco; conferir CDR `BlindTransfer/AttendedTransfer`.
  2. Com 5502 tocando, discar `*8` do 5501 (grupo de captura) e atender.
  3. `*22` (DND on/off), `*20`/`*21` (siga-me), `*503` (serviço) — conferir prompts e CDR `serviceslog`.
  4. URA: publicar fluxo no módulo IVR, ligar para a entrada e navegar pelos ramais/opções.
  5. Externa: chamada de entrada pelo tronco (DDI) e saída para fixo/celular com conversa; conferir gravação, CDR tarifado e callerid apresentado.
- Evidências por item: `core show channels`, CDR (`lastapp/disposition`), log em `/var/log/asterisk/full`, tela correspondente no painel.

## Limpeza pós-homologação
Mensagem de teste da caixa 5501 removida, usuário temporário de testes removido, nenhum canal ativo ao final.
Itens manuais acima ficam para sessão com os aparelhos em mãos (5501/5502) — cada um leva ~2 minutos seguindo o roteiro.
