# BACKUP_RESTORE.md — Backup e restauração do SNEP

> Aplica-se ao ambiente Docker do projeto (`docker/docker-compose.yml`). Os scripts originais do SNEP continuam preservados em `scripts/backup-snep/` como referência do produto.

## 1. O que é salvo

| Item | Origem | Observação |
|---|---|---|
| Banco de dados | `mysqldump` do serviço `db` | 53 tabelas (núcleo + módulos) |
| Configuração do Asterisk | `/etc/asterisk` do container | inclui `manager.conf`, `sip.conf`, arquivos gerados pelo SNEP e o segredo AMI |
| `setup.conf` | `/etc/snep/setup.conf` | credenciais do banco e AMI |
| Configuração do projeto | `docker-compose.yml` + template `setup.conf` | reprodução do ambiente |
| Gravações (opcional) | `arquivos/` | ativado com `--with-recordings` |
| Manifesto | gerado no backup | data, versão do SNEP/Asterisk e SHA256 do dump |

## 2. Fazer backup

```bash
scripts/backup_snep.sh
# incluindo gravações de chamadas:
scripts/backup_snep.sh --with-recordings
```

Saída: `backups/snep-backup-<AAAAMMDD-HHMMSS>.tar.gz` com permissão `600`.

### Agendamento recomendado (cron)

```cron
# backup diário às 02:30, mantendo 30 dias
30 2 * * * cd /home/maturino/Projetos/SNEP && scripts/backup_snep.sh >> backups/backup.log 2>&1
0 3 * * * find /home/maturino/Projetos/SNEP/backups -name 'snep-backup-*.tar.gz' -mtime +30 -delete
```

## 3. Restaurar

> **Atenção:** substitui o banco e as configurações atuais.

```bash
scripts/restore_snep.sh backups/snep-backup-20261209-083254.tar.gz
# sem confirmação interativa:
scripts/restore_snep.sh backups/snep-backup-20261209-083254.tar.gz --yes
```

O script: para a aplicação, recria a base `snep` e importa o dump, restaura `/etc/asterisk`, `setup.conf` e (se presente) as gravações, e reinicia os serviços.

### Restauração manual (partes)

```bash
# somente banco
tar -xzf backups/snep-backup-<ts>.tar.gz -C /tmp ./snep-database.sql
docker compose -f docker/docker-compose.yml exec -T db \
  mysql -uroot -pCHANGEME_ROOT_PASSWORD -e "DROP DATABASE IF EXISTS snep; CREATE DATABASE snep;"
docker compose -f docker/docker-compose.yml exec -T db \
  mysql -uroot -pCHANGEME_ROOT_PASSWORD snep < /tmp/snep-database.sql

# somente configurações do Asterisk
docker compose -f docker/docker-compose.yml cp /tmp/asterisk-config.tar.gz snep:/tmp/
docker compose -f docker/docker-compose.yml exec -T snep \
  sh -c 'find /etc/asterisk -mindepth 1 -delete && tar -xzf /tmp/asterisk-config.tar.gz -C /etc'
```

## 4. Validação realizada

- `scripts/backup_snep.sh` gerou `backups/snep-backup-20261209-083254.tar.gz` com dump, configs, `setup.conf` e manifesto.
- O dump foi restaurado em uma base descartável (`snep_restore_test`): **53 tabelas**, 1 usuário e 4 peers importados; base removida em seguida.
- A restauração completa não foi executada sobre o ambiente ativo nesta validação (destrutiva); o procedimento está documentado e o script trata as etapas.

## 5. Recomendações de segurança

- O arquivo de backup contém **credenciais** (banco, AMI): mantenha permissão `600` e armazenamento protegido; para cópias externas, cifre (ex.: `gpg`/`age`) antes de enviar.
- Teste a restauração periodicamente em ambiente separado.
- O `snep-db` também é um volume Docker; o backup em arquivo é a forma portável de preservá-lo.
