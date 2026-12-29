# RECOVERY_ENVIRONMENT.md — Ambiente de recuperação (Fase 3)

## 1. Objetivo

Executar o SNEP 3.06.2 original em ambiente isolado e reproduzível, com painel web, banco, Asterisk e AGI funcionando, antes de qualquer modernização.

## 2. Composição

| Camada | Versão usada | Justificativa |
|---|---|---|
| SO base | Debian 9 (stretch) via `php:5.6-apache` | Última base oficial da imagem PHP 5.6 |
| PHP | **5.6.40** + extensões `gd`, `pdo_mysql`, `mysql`, `gettext`, `pcntl` | Faixa suportada pelo código (≥5.4 e ≤5.6) |
| Apache | 2.4.25 + mod_php | Compatível com o snippet original |
| Asterisk | **13.38.3** (compilado do fonte oficial, LTS final da série 13) | Versão recomendada pelo pacote original (`opens-asterisk-13`) |
| Banco | **MariaDB 10.5** | Compatível com o esquema MySQL 5.x |
| ODBC | unixODBC + `libmyodbc` 5.1.10 + `libmysqlclient18` (pacotes da época) | Driver original do SNEP |
| Front-end | Original (Bootstrap 3, jQuery 1.x, etc.) | Identidade visual preservada |
| Orquestração | Docker Compose | Ambiente isolado e reproduzível |

O código do SNEP é copiado do tarball original **sem modificações**. As únicas diferenças são arquivos de configuração de ambiente:
- `includes/setup.conf` (host do banco `db`, ITC desabilitada, Khomp desabilitada);
- configurações do Asterisk ajustadas no entrypoint (AMI/HTTP em loopback, faixa RTP reduzida, caminho de módulos do Debian);
- `itc_register.noregister=1` após a importação (serviço externo inacessível).

## 3. Como executar

```bash
cd docker
docker compose up -d --build
```

Painel: `http://localhost:8081/snep/` · usuário `admin` · senha `CHANGEME_ADMIN_PASSWORD`.

Portas publicadas: 8081 (web), 5060/udp (SIP), 10000-10200/udp (RTP).
AMI (5038) e ARI/HTTP do Asterisk ficam restritos ao loopback do container.

## 4. Resultados dos testes (Fase 3)

`tests/smoke_test.sh` → **16/16 PASS**:

- Containers `db` e `snep` em execução.
- Painel responde; formulário de login presente.
- Login `admin/CHANGEME_ADMIN_PASSWORD` autentica e cria sessão.
- Banco: `users` populado, 46+ tabelas, `admin` presente.
- Asterisk 13 no ar; `chan_sip`, `app_queue`, `cdr_odbc`, `res_odbc` carregados; dialplan carregado; sintaxe do AGI válida.

Testes manuais adicionais:

| Teste | Resultado |
|---|---|
| Telas autenticadas (ramais, troncos, filas, relatórios, usuários, parâmetros) | HTTP 200 |
| Integração AMI (SNEP → `core show version`) | Resposta `Asterisk 13.38.3` recebida |
| Criação de ramal 1001 pela interface | OK (302), gravado em `peers`, `snep-sip.conf` gerado |
| Propagação ao Asterisk | `sip show peers` mostra `1001` |
| Originate `Local/1001@default` executando AGI | AGI `snep/snep.php` executou, consultou regras, tocou áudio e encerrou o canal |

Observação: o dashboard redireciona para `index/add` na primeira execução porque não há widgets configurados (comportamento original).

## 5. Desvios documentados

| Desvio | Motivo | Impacto |
|---|---|---|
| Debian 9 em vez de Debian 8 | base oficial da última imagem PHP 5.6 | nenhum funcional observado |
| Asterisk 13.38.3 em vez do build `opens-asterisk-13` | build customizado da Opens não está disponível | muito baixo; mesma série 13 |
| MariaDB 10.5 em vez de MySQL 5.x | disponibilidade atual | baixo; esquema importado sem erro |
| `libmyodbc` original + `libmysqlclient18` | driver contemporâneo ao SNEP | ambiente fiel; substituição planejada na modernização |
| ITC desabilitada (`noregister`) | serviço externo pode estar fora do ar | painel utilizável offline |
| Khomp desabilitada | sem hardware no host | funcionalidades Khomp não testáveis aqui |
| Porta 8081 | 8080 ocupada no host | nenhum |
| Faixa RTP 10000-10200 | reduzir mapeamento de portas | suficiente para testes |

## 6. Evidências e logs

- `docker compose logs snep`
- `/var/log/snep/ui.log` (logs da interface)
- `/var/log/snep/agi.log` (filtrado a NOTICE; INFO vai para o console do Asterisk)
- `/var/log/asterisk/full` (log completo do Asterisk, montado em `/var/log/snep/full`)

## 7. Próximos passos

- Fase 4: percorrer funcionalidades (ramais, grupos, troncos, rotas, filas, URA, gravações, CDR, correio de voz) e registrar o que funciona.
- Fase 5: testes de chamada com dois softphones reais e tronco SIP de homologação.
- Fase 6+: modernização incremental em `source/`, mantendo `original/` intacto.
