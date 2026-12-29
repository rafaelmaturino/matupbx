# FUNCTIONALITY_REPORT.md — Fase 4 (levantamento funcional)

> Ambiente: SNEP 3.07 (upstream) em Docker, PHP 5.6, Asterisk 13.38.3, MariaDB 10.5.
> Método: varredura autenticada de todas as telas + exercício dos cadastros principais pela interface (HTTP), verificação no banco e no Asterisk.
> Legenda: **O** operacional · **P** parcial (requer teste adicional) · **I** indisponível no ambiente · **N** não exercitado pela automação.

## 1. Administração

| Funcionalidade | Status | Evidência |
|---|---|---|
| Login/logout, sessão | **O** | Autenticação `admin/CHANGEME_ADMIN_PASSWORD` → 302; página autenticada |
| Usuários | **O** | Tela `users` 200; CRUD exercitado parcialmente (login admin) |
| Perfis e permissões | **O** | Telas `profiles`/`permission` 200; ACL aplicada nas requisições |
| Configurações gerais (Parâmetros) | **O** | Tela 200; valores lidos de `setup.conf` |
| Registro ITC | **I** (por ambiente) | Serviço externo `api.opens.com.br`; modo `noregister` documentado |
| Módulos (Configuração de Módulos) | **O** | Tela 200; 6 módulos registrados |
| Auditoria/Logs (loguser) | **O** | Telas `logs`/`loguser` 200; módulo restaurado do histórico upstream |

## 2. Telefonia

| Funcionalidade | Status | Evidência |
|---|---|---|
| Ramais (criar/listar/editar) | **O** | Ramal 1001 criado pela UI; edição com correio de voz; `peers` + `snep-sip.conf` |
| Grupos de ramais | **P** | Tela 200; associação não exercitada |
| Grupos de captura | **P** | Tela 200; criação não exercitada |
| Troncos SIP (tipo E) | **O** | Tronco criado (302), registro em `trunks` |
| Troncos SIP (tipo I) | **O** (após correção) | Bug corrigido em `InterfaceConf.php`; novo tronco 302 e peer gerado |
| Rotas de entrada/saída (Regras de Negócio) | **P** | 13 regras importadas; simulador casou a regra 7 `Saidas Celular DDD - TIM`; criação de regra pela UI não exercitada |
| Plano de discagem / regras | **P** | Dialplan carregado; AGI consultou regras; falta criar regra de ramal→ramal |
| Identificação de chamadas | **P** | Campos de callerid configurados no ramal/tronco; validar em chamada real |

## 3. Recursos avançados

| Funcionalidade | Status | Evidência |
|---|---|---|
| Filas de atendimento | **O** | `fila_teste` criada pela UI; realtime reconhecido (`queue show`: ringall) |
| Membros de filas | **N** | `queue_members` realtime disponível; associação não exercitada |
| URA (IVR) | **N** | Módulo `ivr` presente (sem controller web; implanta via ações/AGI) |
| Salas de conferência | **P** | Tela 200; sala 901 existente em `snep-conferences.conf`; criação via UI não exercitada |
| Transferências | **N** | Requer chamada real |
| Captura de chamadas | **N** | Requer chamada real |
| Correio de voz | **O** | Caixa criada pela UI em `voicemail_users`; Asterisk realtime lista o mailbox |
| Música de espera | **P** | Tela 200; `snep-musiconhold.conf` gerado pelo gerenciador; upload não exercitado |
| Arquivos de som | **P** | Tela 200; upload/download não exercitados |
| Gravações de chamadas | **N** | Depende de regra com gravação + chamada real |
| Relatórios de chamadas | **P** | Tela 200; CDR com registros reais |
| CDR | **O** | `cdr_odbc` gravou as chamadas originadas nos testes (2 registros ANSWERED) |
| Ranking / Serviços | **P** | Telas 200; sem volume de dados |
| Tarifação (billing) | **P** | Telas 200; depende de tronco + tabela de tarifas |
| Portabilidade | **P** | Rotas importadas; consulta externa não testada |

## 4. Interface / API

| Item | Status | Evidência |
|---|---|---|
| Varredura de 39 telas | **38 OK / 1 corrigida** | `systemstatus` 500 corrigido (config Apache); `register` redireciona; `route-form` é endpoint REST (405 em GET vazio é esperado) |
| API JSON (Basic auth) | **P** | Sem credenciais → 401; `CSV_GetParams` responde JSON; serviço `Contacts` sem parâmetros gera fatal |

## 5. Defeitos e correções

| # | Defeito | Status |
|---|---|---|
| D-01 | `InterfaceConf.php:94`: nome de tronco interpolado sem quotes no SQL → HTTP 500 ao salvar tronco tipo I com nome alfanumérico | **Corrigido** (parametrizado; commit no branch `snep-restore`) |
| D-02 | `extensions/add` com POST incompleto → 500 `HY093` (sem validação de campos) | Aberto (robustez) |
| D-03 | `extensions/edit/id/<inexistente>` → 500 em vez de 404 | Aberto (robustez) |
| D-04 | API `Contacts` sem parâmetros → fatal PDO "Query was empty" | Aberto |
| D-05 | `$_GET['name']` concatenado no SQL do serviço de contatos | Aberto (segurança) |
| D-06 | Apache com `UseCanonicalName Off` herdando a porta publicada → `systemstatus` 500 | **Corrigido no ambiente** (`ServerName`/`UseCanonicalName On`) |
| D-07 | Configuração ODBC perdida ao recriar o container | **Corrigido no entrypoint** |
| D-08 | Módulo `loguser` ausente na 3.07 upstream | **Restaurado** do histórico |

## 6. Pendências para a Fase 5 (integração com Asterisk) e 8

- Registrar dois softphones SIP reais e testar: chamada entre ramais, saída, entrada, transferência, captura, URA, fila, gravação e CDR.
- Criar regra de negócio ramal→ramal pela UI e validar o AGI de ponta a ponta.
- Adicionar membros a filas e testar distribuição.
- Exercitar upload de sons/MOH e criação de salas de conferência.
- Corrigir os defeitos D-02 a D-05 na Fase 6/7 com testes de regressão.
