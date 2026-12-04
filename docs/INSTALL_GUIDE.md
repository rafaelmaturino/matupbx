# MatuPBX — instalação

## Estado do projeto

A instalação recomendada é pela ISO publicada na página de releases do repositório `iso-profiles`. Não use o procedimento legado do SNEP para instalar manualmente: ele descreve Debian 8, PHP 5 e Asterisk 13, que não correspondem ao MatuPBX.

A imagem deve ser considerada pré-lançamento até que uma release passe pelo build e pelo gate de testes openQA. O provisionamento de credenciais únicas por instalação está implementado no primeiro boot (veja `docs/SECURITY.md`), mas ainda precisa ser validado em uma ISO instalada e reiniciada antes de qualquer uso em produção. Enquanto não houver release validada, não exponha o servidor a redes não confiáveis.

## Requisitos previstos

- Computador x86_64 com UEFI ou BIOS compatível.
- 4 GB de RAM recomendados.
- Pelo menos 20 GB de disco.
- Rede local para acesso à interface web e configuração dos ramais/troncos.
- Pendrive de 8 GB ou maior para testar/instalar a ISO.

## Instalar pela ISO

1. Baixe a ISO e o arquivo SHA-256 da mesma release. Se a ISO estiver dividida em partes `.7z.*`, baixe todas as partes e extraia com 7-Zip ou Ark.
2. Confira o SHA-256 da ISO extraída usando o arquivo `.sha256` da release:

   ```sh
   sha256sum -c arquivo.iso.sha256
   ```

3. Grave a ISO em um pendrive usando uma ferramenta de gravação de imagens.
4. Inicialize pelo pendrive e teste o sistema Live antes de instalar.
5. Instale com o instalador do BigLinux e reinicie pelo disco instalado.
6. Em uma rede isolada de teste, acesse `http://IP_DO_SERVIDOR/matupbx`.

## Checklist antes de produção

A release não está pronta para produção até todos estes pontos serem verificados:

- Credenciais administrativas únicas por instalação geradas e verificadas no primeiro boot; senha inicial em `/var/lib/matupbx/first-login.txt` e troca no primeiro acesso.
- Senhas padrão do usuário Live e do banco removidas ou rotacionadas por instalação (validar em imagem instalada, não só na ISO).
- Acesso administrativo protegido por TLS e restrito à LAN/VPN; não publicar o painel HTTP diretamente na Internet.
- Inicialização após instalação e após reinicialização sem intervenção manual.
- Apache/PHP, MariaDB e Asterisk ativos; conexão ODBC de voicemail funcional.
- Registro de ramal SIP, chamada interna, rota externa de teste, fila, gravação e reprodução de gravação.
- Integridade dos dados após reinício e backup/restauração testados.
- Teste da ISO pelo fluxo openQA aprovado e checksums publicados junto com a release.

## Instalação manual

A instalação manual a partir do código-fonte ainda não é um método suportado. O antigo guia do SNEP foi substituído por este documento porque seus comandos e versões estão obsoletos para o MatuPBX. Não siga guias antigos de Debian/PHP/Asterisk para montar um servidor de produção.

## Relatar problemas

Informe a versão/tag da ISO, arquitetura, etapa em que ocorreu a falha e os logs relevantes. Remova senhas, tokens, endereços públicos sensíveis e dados de chamadas antes de anexar logs.
