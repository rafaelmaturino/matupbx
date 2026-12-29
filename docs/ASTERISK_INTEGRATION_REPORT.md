# ASTERISK_INTEGRATION_REPORT.md — Fase 5

> Integração SNEP 3.07 ↔ Asterisk 13.38.3 validada com dois clientes SIP reais headless (baresip 0.5, contas 1001 e 1002) no ambiente Docker.
> Legenda: **O** operacional · **P** parcial · **I** indisponível no ambiente · **N** não testado.

## 1. Como a integração funciona (auditado)

| Mecanismo | Implementação |
|---|---|
| Dialplan | `extensions.conf` inclui `snep/snep-features.conf`; contexto `default` delega `_X.` ao AGI `snep/snep.php` |
| AGI | `agi/*.php` (PHP CLI/CGI), `Bootstrap.php`, `PBX_Dialplan`, ações `PBX_Rule_Action_*` |
| Regras | tabelas `regras_negocio`, `regras_negocio_actions`, `regras_negocio_actions_config` |
| Ramais/troncos | `snep-sip.conf`, `snep-sip-trunks.conf`, `snep-iax2*.conf` gerados por `Snep_InterfaceConf::loadConfFromDb()` |
| Filas/voicemail/CDR | realtime ODBC + `cdr_odbc` (`extconfig.conf`, `res_odbc.conf`) |
| AMI | `manager.conf` (usuário `snep`), `PBX_Asterisk_AMI`; usado para reloads e status |
| Gravações | `MixMonitor` → `/var/spool/asterisk/monitor` → `arquivos/` |

## 2. Matriz de testes

| # | Teste | Status | Evidência |
|---|---|---|---|
| 1 | Registro SIP | **O** | `sip show peers`: 1001 (5070) e 1002 (5071) `OK` |
| 2 | Chamada entre ramais | **O** | AGI casou regra 1 “Internas - Ramal para Ramal”; `Dial(SIP/1002,60,twk)`; atendida; PCMA |
| 3 | Chamada de saída (tronco) | **I** | Sem operadora/tronco SIP real |
| 4 | Chamada de entrada (tronco) | **I** | Sem operadora/tronco SIP real |
| 5 | Transferência | **N** | Requer DTMF durante a chamada |
| 6 | Captura de chamada | **N** | Requer grupo de captura + duas chamadas |
| 7 | URA (IVR) | **N** | Módulo presente, sem fluxo configurado |
| 8 | Fila | **P** | `fila_teste` criada e reconhecida via realtime; membros/distribuição não testados |
| 9 | Gravação | **O** | `2026-12-08/1796777360_20261208_2249_1001_1002.wav` gerado e referenciado no CDR (`userfield`); download via `arquivos/load.php` (302) |
| 10 | CDR | **O** | Registros `ANSWERED` para 1001→1002, 901 (conferência) e *503 |
| 11 | Sala de conferência | **O** | `confbridge list`: sala 901 com 1 usuário; CDR `lastapp=ConfBridge` |
| 12 | Código de recurso (*503) | **O** | Chamada atendida; SayDigits + AGI `serviceslog`; CDR `*503 ANSWERED` |

## 3. Correções necessárias durante a integração

| Problema | Causa | Correção |
|---|---|---|
| Symlink `agi-bin/snep` ausente após recriar o container | links de runtime não persistem | `ensure_runtime_links()` no entrypoint |
| Symlink de gravações criado dentro de `monitor/` existente | diretório criado pelo `make install` do Asterisk | remover antes de criar o link |
| `load.php`/`index.php` de `arquivos/` sumiam | volume de gravações cobria o diretório | cópia preservada em `/opt/snep-arquivos` e restaurada no start |
| ODS config e porta do Apache | itens de ambiente já corrigidos na Fase 4 | ver FUNCTIONALITY_REPORT.md |

## 4. Limitações dos testes

- Os clientes headless usam `auloop` (silêncio): a mídia foi negociada (PCMA) e o pipeline montado, mas não houve áudio audível; a validação de qualidade de voz depende de softphones reais.
- Sem tronco SIP de homologação não é possível validar chamadas externas, callerid em tronco e tarifação.
- Transferência, captura e URA exigem interação DTMF e configuração de fluxo; ficam para a homologação (Fase 8) com roteiro manual.
- Filas: falta associar membros (`queue_members`) e uma regra de negócio com ação `Queue`.

## 5. Comandos de reprodução

```bash
# dentro do container snep
/opt/softphones/start.sh          # sobe 1001 (5070) e 1002 (5071)
echo "d 1002" > /tmp/br1001.in    # disca
echo "a"      > /tmp/br1002.in    # atende
echo "b"      > /tmp/br1001.in    # desliga
tail -f /tmp/br1001.log
```
