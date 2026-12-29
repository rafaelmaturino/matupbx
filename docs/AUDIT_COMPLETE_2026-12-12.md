# Auditoria Completa — SNEP Restore / MatuPBX (2026-12-12)

> Escopo: estado **atual** do projeto em `/home/maturino/Projetos/SNEP`, após a
> migração MatuPBX (10/12) e as entregas de 12/12 (BLF gerado, parking, voicemail
> visual, transcrição, validação do webphone). Método: inventário, inspeção de
> código, scans estáticos, consultas ao banco, estado do Asterisk em runtime,
> configurações Docker/exposição de rede e revisão de docs/testes/backup.
> Esta auditoria **substitui** o retrato das Fases 1–7 para fins de decisão;
> os relatórios antigos permanecem como histórico.

## Veredito executivo

**OPERACIONAL COM RESSALVAS.** A pilha moderna está no ar e funcionando
(Asterisk 24/PJSIP, PHP 8.6, MariaDB 13, webphone liga/recebe, tronco
registrado, 190 CDRs). **Não está pronta para produção pública** nem pode
ser declarada “finalizada”: o trabalho de 10–12/12 está **não commitado**,
o painel está em **HTTP puro**, os **segredos SIP dos ramais são fracos**,
o **backup está defasado desde 09/12** e a **Fase 8 (homologação com
telefones reais) continua aberta** nos itens que exigem gente.

---

## 1. Inventário e stack real

| Item | Estado observado |
|---|---|
| RAIZ do projeto | **Não é repositório git** — `docker/`, `docs/`, `configs/`, `scripts/`, `tests/` sem versionamento |
| Repo de código | `source/snep-3`, branch `modernization/php8`, último commit 09/12 (`00f872be`) |
| Working tree | **96 itens não commitados** (73 arquivos, +2.283/−1.027) + submódulos `billing`/`ivr` sujos |
| Código-fonte | 5.027 arquivos em `source/` (270 MB); `original/` 3.06.2 intocado (353 MB, SHA conferido) |
| Runtime | Ubuntu 24.04, Apache 2.4.58, **PHP 8.6.0**, **Asterisk 24.0.0**, **MariaDB 13.1.2** |
| Containers | `docker-MatuPBX` (host-network, ~14 h up), `docker-MatuPBX-db` (healthy, 3306 só em loopback) |
| Supervisor | apache2 + asterisk + tailscaled (sem cron/sem monitoramento ativo) |
| Disco do host | 224 GB, 182 GB usados (**86%**, 31 GB livres) — imagens Docker legadas somam ~7,7 GB (snep legacy/php8/ast20/ast24) + VM ISO de 870 MB em `backups/` |
| Áudio/i18n | pt_BR completo, fuso America/Sao_Paulo (PHP/Apache/Asterisk/DB) |

## 2. Versionamento e reprodutibilidade — 🔴 principal risco

- **F-01 (Alto):** tudo que foi feito em 10–12/12 (rebrand MatuPBX, dark mode, webphone, call monitor, tailscale, parking, voicemail visual, transcrição) vive só na working tree local e em arquivos copiados para dentro do container via `docker cp`. Perder o disco = perder 3 dias de trabalho.
- **F-02 (Alto):** a imagem Docker está **defasada** em relação ao container vivo: ffmpeg/cmake/git, `whisper-cli` + libs e modelo (466 MB) foram instalados à mão em 12/12. O `Dockerfile` já foi corrigido, mas **sem rebuild** um `docker compose up --force-recreate` perde a transcrição (e os arquivos copiados via `docker cp`).
- Raiz sem git; `configs/asterisk-modern` (bind-mount vivo) também fora de qualquer repo — é a configuração que está em produção e não tem histórico.

## 3. Qualidade de código

| Verificação | Resultado |
|---|---|
| `php -l` PHP 8.6 (app, s/ Zend) | **340 arquivos, 0 erros** (só warnings antigos do `linfo`) |
| `scripts/php8_static_scan.php` | **0 incompatibilidades** restantes (era 181 na Fase 6) |
| `eval()` / `unserialize()` de entrada do usuário | **0 ocorrências** na aplicação |
| `exec()` de shell | Poucos e pontuais (ex.: `unzip` do CNL com `escapeshellarg`; demais são `$asterisk->exec()` = aplicações do dialplan, não shell) |
| XSS (scan estático) | **584 expressões restantes** de 2.272 (1.676 já seguras) — residual S-05 continua aberto; maior concentração: `queues/report.phtml` (12) |
| Resíduos legados | `md5()` em 3 lugares: chave de sessão derivada da senha (`AuthController`), digest de autenticação (`Auth/Manager`) e hash de senha de sala de conferência (sem salt) — risco baixo/médio, senhas de usuário em si usam `password_hash` (bcrypt $2y$12$, 60 chars) ✔ |

## 4. Segurança

### Achados
| ID | Sev. | Achado | Evidência |
|---|---|---|---|
| SEC-01 | 🔴 Alta | **Segredos SIP fracos/previsíveis** nos ramais 5501/5502 (padrão nome+nome, 8 chars). UDP 5060 escuta em todas as interfaces. | consulta a `peers.secret` |
| SEC-02 | 🔴 Alta | **Painel em HTTP puro** (`*:80`, sem redirect/TLS; `:443` local fechado) e webphone em `ws://` — credenciais e mídia em claro fora do localhost/tailscale. | `ss` + curl |
| SEC-03 | 🟠 Média | `manager.conf` (bind-mount) **644** com o segredo AMI em claro (o `.ami-secret` está 640 ✔). | `ls -l` configs |
| SEC-04 | 🟠 Média | **XSS residual** (S-05): 584 expressões não escapadas confirmadas por scanner. | `xss_scan.py` |
| SEC-05 | 🟠 Média | **jQuery 2.1.3 (2014)** + pilha JS/ZF1 antiga — superfície conhecida de CVEs; atualizar exige teste visual. | header do arquivo |
| SEC-06 | 🟡 Baixa | Senha de **caixa de voicemail = número do ramal** (padrão do cadastro). | `voicemail show users` |
| SEC-07 | 🟡 Baixa | AMI com `webenabled=yes` e HTTP do Asterisk `enabled=yes` — mitigado pelo bind em loopback (`127.0.0.1:5038/8088`). | `manager.conf`/`http.conf` |
| SEC-08 | 🟡 Baixa | Sem headers de segurança (HSTS/CSP/X-Frame) no layout. | grep no layout |

### Controles confirmados ✔
- `displayExceptions=0` em produção; `setup.conf` **fora do webroot** (`/etc/snep`, 640) ✔
- AMI só em loopback; MariaDB só em loopback; senhas do painel com `password_hash` ✔
- CSRF em POST (token injetado), SQL majoritariamente parametrizado nos lotes da Fase 7 ✔
- Recuperação de senha endurecida (hash + 5 tentativas) ✔

## 5. Banco de dados

- 55 tabelas; 1 usuário (admin), 1 perfil (90 permissões concedidas), 2 ramais, 1 tronco, 7 regras de negócio, 1 fila, 2 caixas de voicemail, 190 CDRs (155 ANSWERED / 29 NO ANSWER / 6 BUSY).
- **Consistência íntegra** nos cruzamentos checados: `usa_vc` × `voicemail_users` sem divergências; PJSIP gerado a partir do DB confere com o runtime.
- Tabela `transcriptions` criada e funcional (0 linhas após limpeza dos testes).

## 6. Asterisk / telefonia em runtime

| Componente | Estado |
|---|---|
| Endpoints 5501/5502 (+ `-web`) | Registrados (Avail); webphone validado ligando/recebendo com mídia WebRTC ✔ |
| Tronco (provider) | `Registered` (exp. ~748 s), contato Avail ~93 ms ✔ |
| Hints BLF | 22 (5501/5502 gerados de `peers.blf` + 701–720 parking) com watchers ✔ |
| Parking | lot default 701–720, timeout 120 s, tela via AMI ✔ (Buscar não homologado) |
| Filas | 1 fila (`Suporte`, membro `Local/5501@webdual` realtime) — **nenhuma chamada ainda**; distribuição não testada |
| ODBC/CDR | DSN ativo (1 conexão); realtime de peers/filas/voicemail operante ✔ |
| Log de erros | 128 linhas ERROR, quase todas `pjsip_wizard.conf` ausente nos reloads (ruído inofensivo, mas polui diagnóstico) |
| Dialplan vivo | **Drift**: `extensions.conf` em produção (±bind `configs/asterisk-modern`) ainda tem `Macro()` em 5 chamadas (`[khomp-fxs]`, `[macro-dialpeer]`) — app inexistente no Asterisk 24; caminhos principais funcionam (provado), mas esses ramos estão mortos e a fonte (`install/`, Gosub) não foi deployada. Contextos `[webdual]`/`[pjsip-test]` existem **só** no vivo (template fonte não os tem — deploy ingênuo da fonte quebraria filas) |

## 7. Funcionalidades — matriz atual

Legenda: ✔ comprovado agora · ◐ parcial · ○ não testado/não configurado

| Área | Situação |
|---|---|
| Ramal↔ramal (PJSIP) | ✔ (calls reais + webphone) |
| Webphone (registrar/ligar/receber) | ✔ validado E2E 12/12 (Chrome headless, mídia fake) |
| Tronco saída | ✔ há gravações/CDR de chamadas externas em 10/12 |
| Tronco entrada | ◐ registrado/testado pelo provedor; conversa real não homologada |
| Parking | ◐ backend+BLF+tela prontos; estacionar/buscar com telefone real pendente |
| BLF por tecla | ◐ hints/subscription OK; tecla física não testada |
| Voicemail clássico (`*500`) | ◐ caixas existem; depósito real não executado |
| Voicemail visual (inbox/MWI) | ◐ inbox testada com mensagem sintética; lâmpada MWI não testada |
| Transcrição | ◐ engine+CLI+UI testados com fala real; automática no depósito não testada; scan de gravações não executado |
| Gravação + CDR | ✔ gravações em `backups/recordings`, CDR íntegro |
| Filas | ◐ cadastrada/membro realtime; distribuição não testada |
| URA (IVR) / Billing / Callback / Portabilidade | ○ submódulos presentes (billing/ivr com alterações não commitadas), sem homologação registrada |
| Siga-me/DND/captura/transferência (features) | ○ dialplan/AGI presentes; não homologados (Fase 8) |
| Conferência | ✔ sala 901 (provado via webphone) |

## 8. Testes

- `tests/smoke_test.sh` **desatualizado**: mira stack legacy (`:8081`, `chan_sip`, service `snep`) — não roda contra o MatuPBX. Não há CI.
- A cobertura real hoje é **manual e pontual** (bem executada em 12/12: webphone E2E, AMI, inbox, transcrição), mas não há suíte repetível para o stack moderno.
- Softphones headless de teste (`tests/softphones`) são do ambiente Asterisk 13.

## 9. Operação e continuidade

- **Backup desatualizado (F-03, Alto):** último tarball completo em **09/12**, anterior à migração MatuPBX e a tudo de 12/12. Gravações/log do spool seguem sendo escritos, mas DB+configs atuais não têm cópia datada.
- **Restore completo nunca executado** no ambiente ativo (só dump em base descartável, Fase 5).
- **Sem cron** no host nem no container para backup/transcrição (só o watchdog de outro projeto); transcrição de gravações depende de comando manual.
- Sem monitoramento — **por decisão do operador (12/12): Prometheus/Grafana removidos do host e não serão implantados no projeto**; supervisor só tem apache/asterisk/tailscaled.
- Logs do Asterisk pequenos (584 KB) ✔; spool de voicemail vazio até o primeiro depósito real.
- Quatro cópias de configs de Asterisk em `configs/` (legado/ast20/ast24/modern) — só `asterisk-modern` é viva; as demais são fonte de drift/confusão.

## 10. Documentação

- `README.md` ainda marca **Fase 8 aberta** e descreve a pilha antiga; `MODERNIZATION_PLAN.md` lista como pendências itens já entregues (troncos PJSIP, telas de status); `SECURITY_FIXES.md §11` sugere lotes já feitos no lote 9.
- `CHANGELOG.md` e `docs/PARKING_VOICEMAIL_TRANSCRIPTION.md` estão atuais.
- Licença GPLv2 preservada com créditos SNEP ✔.

---

## Roadmap de finalização (priorizado)

**P0 — antes de qualquer exposição/homologação séria** ✅ **executado em 12/12**
1. ✅ Commitado: `source/snep-3` (branch `modernization/php8`, submódulos inclusos) + repo novo na raiz (docker/configs/docs/scripts/tests/database; segredos fora via `.gitignore`). Imagem `docker-snep:latest` reconstruída com whisper/ffmpeg/TLS/jQuery3 e container recriado a partir dela (bind-mounts preservados; painel em ~9s).
2. ✅ Backup novo `backups/snep-backup-20261212-101438.tar.gz` (com gravações) + **restore testado** em banco descartável (55 tabelas, contagens conferidas). Cron instalado no host: backup diário 02:30 e scans de transcrição a cada 10 min. Scripts corrigidos p/ MariaDB 13 (`mariadb-dump`/`mariadb`).
3. ✅ Segredos rotacionados: SIP dos ramais (32 hex) e PINs de voicemail (6 dígitos) — valores **somente** em `backups/segredos-matupbx-20261212.txt` (600, fora do git); telefones devem ser atualizados com a senha nova. `manager.conf` em 600; `pjsip_wizard.conf` vazio criado (silencia o erro recorrente no log).

**P1 — exposição segura** ✅ **executado em 12/12**
4. ✅ TLS: painel HTTPS em **8443** (443 é do tailscaled) com redirect 80→8443, headers (HSTS/X-Frame/nosniff/Referrer) e certificado auto-assinado persistente em `configs/asterisk-modern/certs` (SANs localhost/LAN/tailnet; gerado pelo entrypoint). Webphone via **WSS 8093** (listener HTTP-TLS do Asterisk; certs no `http.conf` — no Ast24 o WSS do PJSIP é servido pelos listeners HTTP, não por socket próprio), WS puro de dev na 8089. Validado E2E (CDP): login HTTPS + registro/ligar/receber 7/7.
5. ✅ XSS: scanner 584→571 (zerados os auto-corrigíveis via `--apply:` + revisão manual dos pontos com dados de usuário: hidden inputs, callerid de ramais — **provado com payload armazenado escapado** —, notificações, datas via `json_encode`). Restantes são majoritariamente literais de helper. ✅ **jQuery 2.1.3 → 3.7.1 + Migrate 3.4.1** testado A/B em runtime sem regressões novas (único conserto: `jQuery(window).load/unload` → `.on()`); plugins de 2013-15 seguem como restrição para aposentar o Migrate.
6. ✅ Dialplan Gosub sincronizado e **testado** (`ramais-agentes → sub-dialpeer → Dial(PJSIP/5502)` tocando de verdade); `[webdual]`/`[pjsip-test]` incorporados à fonte; `[pjsip-call]` morto removido. Legado aposentado: configs antigas arquivadas em `backups/legacy-configs-20261212.tar.gz` (sem segredos) e removidas; imagens ast20/ast24/php8/modern + mariadb:10.5 apagadas.

**P2 — homologação Fase 8** ◐ **executado em 12/12** (detalhes e roteiro em `docs/HOMOLOGATION_ROTEIRO.md`)
7. ◐ Parking lot/lista/pickup pelo webphone e depósito de voicemail com transcrição automática comprovados; fila roteia e toca o membro; webphone 5501 **e 5502** registrados/ligando/recebendo (bug do `-web-id` corrigido no gerador). Pendentes só os gestos com aparelho em mãos: DTMF `#72`, tecla BLF, transferência, captura, siga-me/DND, atendimento na fila, lâmpada MWI, URA e conversa externa falada.
8. ✅ Smoke test moderno criado (`tests/smoke_test_modern.sh`, 19/19 PASS) substituindo o legado no dia a dia.

**P3 — polimento**
9. Atualizar README/planos (fonte única de verdade), `chgrp`/permissões do `manager.conf`, silenciar o erro do `pjsip_wizard.conf` e agendar `--scan-recordings`.
