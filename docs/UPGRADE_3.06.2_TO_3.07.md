# UPGRADE 3.06.2 → 3.07

> Procedimento executado e validado no ambiente de recuperação. Segue a regra do projeto: backup antes, mudança incremental, teste depois.

## 1. Origem do código

- Repositório upstream: https://bitbucket.org/snepdev/snep-3
- Versão: `configs/snep_version` = **3.07**
- Cópia de trabalho: `source/snep-3` (branch `snep-restore`)
- O 3.06.2 original permanece intacto em `original/snep-3/`.

```bash
git clone https://bitbucket.org/snepdev/snep-3.git source/snep-3
cd source/snep-3
git checkout -b snep-restore
```

Submódulos (URLs originais usam SSH; convertidas para HTTPS):

```bash
git config submodule.modules/ivr.url https://bitbucket.org/snepdev/ivr.git
git config submodule.modules/billing.url https://bitbucket.org/snepdev/billing.git
git submodule update --init --recursive
```

## 2. Módulo loguser restaurado

O upstream removeu `modules/loguser` no commit `cce2cb01` ("removal of files that were not used"), mas o banco (`logs_users`) e chamadas `class_exists("Loguser_Manager")` continuam no 3.07. Restaurado a partir do histórico:

```bash
git checkout cce2cb01^ -- modules/loguser
git commit -m "Restaura módulo loguser removido upstream"
```

## 3. Banco de dados

Backup antes da alteração:

```bash
docker compose -f docker/docker-compose.yml exec -T db \
  mysqldump -uroot -pCHANGEME_ROOT_PASSWORD --databases snep > backups/snep-db-3.06.2-<data>.sql
```

Atualizações contidas no repositório 3.07 (`install/database/update/`):

```sql
-- 3.06.2/update.sql
ALTER TABLE `peers` ADD COLUMN `blf` VARCHAR(3) DEFAULT NULL;

-- 3.07/update.sql
CREATE TABLE IF NOT EXISTS `logs_users` (...);   -- já existia (módulo loguser)
ALTER TABLE `peers` ADD COLUMN `disabled` BOOLEAN DEFAULT false;
ALTER TABLE `trunks` ADD COLUMN `disabled` BOOLEAN DEFAULT false;
```

Aplicado apenas o que faltava:

```sql
ALTER TABLE peers ADD COLUMN blf VARCHAR(3) DEFAULT NULL;
ALTER TABLE peers ADD COLUMN disabled BOOLEAN DEFAULT false;
ALTER TABLE trunks ADD COLUMN disabled BOOLEAN DEFAULT false;
```

Para instalações novas, o `schema.sql` do 3.07 já contém as colunas e a tabela.

## 4. Configurações do Asterisk

As configurações são regeradas a partir de `install/etc/asterisk/` do 3.07. Backup e redeploy:

```bash
cp -a configs/asterisk backups/asterisk-3.06.2-<data>
# dentro do container (root):
find /etc/asterisk -mindepth 1 -delete
docker compose -f docker/docker-compose.yml up -d --build
```

O `entrypoint.sh` redetecta a ausência do marcador `.snep-deployed`, copia os templates 3.07, ajusta AMI/HTTP para loopback, faixa RTP e escreve `/etc/odbc.ini` e `/etc/odbcinst.ini`.

## 5. Regenerar ramais/troncos

```bash
docker compose -f docker/docker-compose.yml cp tests/regenerate_conf.php snep:/tmp/
docker compose -f docker/docker-compose.yml exec -T snep php /tmp/regenerate_conf.php
```

## 6. Validação

`tests/smoke_test.sh` → **19/19 PASS** (16 originais + versão 3.07 + módulos + DSN ODBC conectado), além de:

- `isql -v MySQL-snep` conecta ao MariaDB.
- `asterisk -rx "odbc show"` → 1 conexão ativa.
- Telas `loguser/loguser`, `billing/billing`, `billing/telcos` → HTTP 200.
- `sip show peers` reconhece o ramal 1001 regenerado do banco.

## 7. Observações / pendências

- `ivr`, `callback` e `portability` não possuem controladores web (módulos de backend/ações) — comportamento normal.
- O `INSTALL_GUIDE.md` oficial do 3.07 recomenda Asterisk 13.10 compilado com `ODBC_STORAGE` para correio de voz; o ambiente usa 13.38.3 com o mesmo módulo ODBC.
- A modernização de dependências (PHP 8 etc.) continua sendo uma fase separada; esta atualização é apenas a versão upstream 3.07.
