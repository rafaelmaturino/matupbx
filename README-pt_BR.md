# MatuPBX

O MatuPBX é um PBX de software, fork livre do [SNEP 3](https://github.com/xRWill/snep-3), baseado em BigLinux, Asterisk 20 e PHP 8. Preserva as funcionalidades principais do SNEP 3.06.2 e atualiza sua identidade visual e compatibilidade de execução.

Este projeto deriva do SNEP/Opens Tecnologia. Créditos e licenças originais estão preservados em [LICENSE.md](LICENSE.md) e [LICENCA_BR.txt](LICENCA_BR.txt).

## Funcionalidades previstas

- Ramais e troncos SIP/IAX2
- IVR, filas e painel de agentes
- Billing, relatórios e gravações
- Contatos, conferências, música de espera e voicemail via ODBC
- Portabilidade numérica e callback
- Português, inglês e espanhol

## Stack

- Distribuição: BigLinux (perfil em `iso-profiles`)
- Asterisk: 20.22.0 LTS
- PHP: 8.x com zf1-future
- Banco: MariaDB
- Web: Apache httpd + mod_php

## Instalação

A instalação suportada será pela ISO publicada em Releases após o build e o gate openQA passarem. Consulte [o guia de instalação](docs/INSTALL_GUIDE.md).

A ISO não embarca credenciais utilizáveis: o primeiro boot gera segredos únicos por instalação (MariaDB, AMI, ARI, DSN ODBC e senha do `admin`) e grava a senha inicial em `/var/lib/matupbx/first-login.txt` (root, modo 600). O modelo de segurança, as portas publicadas e a verificação estão em [docs/SECURITY.md](docs/SECURITY.md).

A imagem é pré-lançamento. Antes de expor o painel fora da rede local, leia `docs/SECURITY.md` e revise o firewall (apenas a porta 80 é liberada, e só para faixas privadas).

## Estrutura do código

- `agi/`: scripts de integração com Asterisk
- `modules/`: módulos da aplicação
- `lib/`: bibliotecas do MatuPBX/SNEP e Zend Framework
- `install/`: SQL, configuração do Asterisk, sons e configuração web
- `css/`, `images/`, `lang/`: interface e traduções
- `docs/`: documentação do projeto

## Desenvolvimento

- Traduções: `bin/*.po`; compile com `msgfmt -o lang/<idioma>.mo bin/<idioma>.po`.
- Versão do código: `configs/snep_version`.
- Configuração da aplicação: `includes/setup.conf`.
- Testes disponíveis: `python -m unittest discover -s tests -v`.

## Licença

GPL-2.0 (licença original do SNEP; consulte `LICENSE.md`).
