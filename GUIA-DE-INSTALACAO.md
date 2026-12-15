# Guia de instalação do Eolo CMS 2.6

[Español](LEEME-INSTALACION.md) · [English](INSTALLATION-GUIDE.md) · [Português](GUIA-DE-INSTALACAO.md)

Instale o Eolo CMS em uma hospedagem compartilhada com cPanel, Apache e Linux. Reserve cerca de 10 minutos.

## 1. Requisitos da hospedagem

- PHP **8.3 ou superior**
- Banco de dados **MySQL ou MariaDB**
- Extensões PHP obrigatórias `pdo_mysql`, `mbstring`, `openssl`, `json`, `fileinfo`, `sodium` e `zip`
- Extensão `gd` recomendada para processar imagens
- Módulo `mod_rewrite` do Apache ativo

O instalador verifica o PHP, as extensões e as permissões na etapa 2. As versões com código cifrado também precisam do ionCube Loader compatível com o PHP do site.

## 2. Criar o banco de dados no cPanel

1. Abra **cPanel → MySQL Databases** (Bancos de dados MySQL).
2. Crie um banco de dados novo e vazio, por exemplo, `meuusuario_eolocms`.
3. Crie um usuário MySQL e uma senha.
4. Adicione o usuário ao banco e conceda **ALL PRIVILEGES** (todos os privilégios) nesse banco.
5. Anote o servidor (geralmente `localhost`), o nome do banco, o usuário e a senha para usar no instalador.

## 3. Enviar os arquivos

1. Em **cPanel → File Manager** (Gerenciador de arquivos), abra `public_html` para o domínio principal ou a pasta atribuída ao subdomínio ou site.
2. Envie o ZIP do **Eolo CMS 2.6**. O pacote destina-se a uma instalação nova em um banco vazio.
3. Selecione o ZIP e clique em **Extract** (Extrair). Confira se `index.php` e `eolo-setup/` ficaram diretamente na pasta do site. O `.htaccess` incluído funciona na raiz ou em uma subpasta.
4. Remova o ZIP enviado da pasta pública depois de extrair os arquivos.

## 4. Ativar e executar o instalador

1. No **Gerenciador de arquivos**, verifique se as permissões de `config/` e `eolo-setup/` estão definidas como **755**.
2. Crie um arquivo vazio chamado `install.enable` na pasta `config/`.
3. Abra `https://seu-dominio.com/eolo-setup/`. Se o site estiver em uma subpasta, inclua-a no endereço.
4. Se aparecer um erro 404, confira se `config/install.enable` existe e se o endereço corresponde à pasta em que você extraiu o pacote.
5. Conclua as sete etapas.

   1. **Idioma** — escolha Español, English ou Português.
   2. **Requisitos** — corrija os requisitos obrigatórios que falharem. O instalador também pode testar as sessões do PHP na hospedagem.
   3. **Banco de dados** — informe os dados de conexão da seção 2.
   4. **Configurações** — informe a URL, o idioma, o nome do site e três cores da marca. A prévia é atualizada enquanto você faz alterações, e o CMS gera o restante da paleta.
   5. **Administrador** — informe o nome, o e-mail e a senha do superadministrador.
   6. **Confirmar** — revise os dados e aceite os termos de uso para instalar.
   7. **Concluir** — abra o site público ou o painel `/admin`.

O painel inclui sete páginas de exemplo com seções de conteúdo e itens de menu vinculados. A página inicial e a galeria mostram fotos do Nissan 350Z que você pode trocar no editor.

## 5. Após a instalação

Ao concluir, o instalador cria `eolo-setup/install.lock` e remove `config/install.enable`. Depois disso, `/eolo-setup/` retorna 404 e a pasta do instalador pode permanecer no local.

O Apache bloqueia o acesso direto aos arquivos auxiliares do instalador, incluindo `eolo-setup/installer.sql`, `eolo-setup/builder-schema.sql` e `eolo-setup/checks.php`.

Abra o painel administrativo em `https://seu-dominio.com/admin`, incluindo a subpasta do site, se houver.

## 6. Instalação com Docker (alternativa)

Se preferir Docker em vez de cPanel:

1. Copie `.env.example` para `.env` e ajuste as senhas e a porta.
2. Prepare as pastas persistentes:
   ```bash
   mkdir -p keys uploads/thumbs storage/{cache,logs,backups,templates}
   sudo chown -R 33:33 config uploads storage keys
   ```
3. Inicie os contêineres:
   ```bash
   docker compose up -d --build
   ```
4. Crie `config/install.enable` (`touch config/install.enable`) e abra `http://localhost:8080/eolo-setup/`; use o host `db` com os dados do `.env`. O arquivo é removido automaticamente ao final.
5. Confirme que `config/config.php` tem o `URLROOT` correto.

Guia completo (healthchecks, ffmpeg opcional para vídeo, HTTPS com proxy e backups): [`docs/DOCKER.pt.md`](docs/DOCKER.pt.md).

## Solução de problemas

| Problema | O que verificar |
|---|---|
| Erro de conexão na etapa 3 | Verifique os dados do MySQL e confirme se o usuário tem privilégios no banco selecionado. |
| O banco de dados já contém tabelas | Use um banco novo e vazio. Se uma tentativa anterior criou tabelas, consulte o registro de erros do PHP antes de tentar novamente com um banco vazio. |
| Muitas tentativas de conexão | O instalador permite até cinco tentativas por endereço IP em cinco minutos. Aguarde alguns minutos e tente novamente. |
| O teste de sessões falha | Peça ao provedor de hospedagem que verifique se o PHP pode gravar no caminho `session.save_path`. |
| Página em branco após a instalação | Defina temporariamente `APP_DEBUG` como `true` em `config/config.php` para diagnosticar o erro. Volte para `false` ao terminar. |
| Estilos ou URLs incorretos | Confira se a URL da etapa 4 coincide com o endereço público do site, incluindo a subpasta, se houver. |
| `/eolo-setup/` retorna 404 | Verifique `config/install.enable`. Se o site já foi configurado ou se `eolo-setup/install.lock` existe, o instalador está encerrado. |
| Falha na verificação da assinatura | Confira a soma SHA-256 publicada para o ZIP e extraia novamente o pacote original. |
| Faltam extensões do PHP | Use **Select PHP Version → Extensions** no cPanel ou fale com o provedor de hospedagem. |
| Erro HTTP 500 ao enviar um vídeo | Verifique se `PHP_CLI_PATH` em `config/config.php` aponta para o binário PHP da hospedagem. Execute `which php` por SSH ou solicite o caminho ao suporte. |

## Notas técnicas

- O pacote inclui em `vendor/` as dependências de produção. Você pode instalar o CMS diretamente na hospedagem sem executar o Composer.
- O instalador cria `config/config.php` com as credenciais do banco de dados.
- Mantenha as permissões de `config/` e `eolo-setup/` em **755**. A conta da hospedagem precisa gravar em `storage/` e `uploads/`, normalmente com permissões **755** ou **775**. Após a instalação, você pode definir `config/config.php` como **600** se a hospedagem permitir.
