# 0004 - Login pelo Active Directory no padrão do TD Academy

**Date:** 2026-12-29
**Status:** Accepted

## Context

O login usava o Laravel Fortify com e-mail e senha guardados na tabela `users`. As regras R-60 a R-62a ([06-catalogo-e-documentacao.md](../06-catalogo-e-documentacao.md)) pedem login individual no Active Directory, com o perfil de cada pessoa vindo dos grupos Faturamento, Recepção, Admin e User. Quem está em Faturamento e Recepção ao mesmo tempo, ou em nenhum desses grupos, não entra (R-61, R-61a). Nome e e-mail passam a vir do AD (R-62a).

O app grava chaves para `users` em `imports.user_id`, `sales.reconciled_by_id` e `reconciliation_events.user_id`, então cada pessoa que entra precisa de uma linha na tabela `users`. O PHP só fala LDAP com a extensão `ldap`, que não estava na imagem Docker (`docker/app/Dockerfile`) nem no CI (`.github/workflows/tests.yml`).

O TD Academy, outro app interno, já faz login no mesmo AD (`zeus.costao.com.br`) com a extensão `ldap` direto, sem pacote: StartTLS, bind com o UPN da própria pessoa (`usuario@costao.com.br`), busca pelo `sAMAccountName` e papéis pelos grupos. Esse fluxo não precisa de conta de serviço. A versão anterior deste ADR previa o pacote `directorytree/ldaprecord-laravel`, cuja busca de usuários pede uma conta de serviço; o `.env` do projeto não tem uma.

## Decision

Seguir o padrão do TD Academy, sem pacote novo:

- `app/Services/ActiveDirectory/` com `ActiveDirectoryAuthenticator` (conexão, StartTLS, bind com o UPN, busca e perfil), `ActiveDirectoryUserProvisioner` (cria ou atualiza a pessoa em `users`), `ActiveDirectoryUser` e `ActiveDirectoryAuthException`. Configuração em `config/ldap.php`, com as mesmas variáveis do TD Academy (`LDAP_URL`, `LDAP_BASE_DN`, `LDAP_DOMAIN`, `LDAP_START_TLS`, `LDAP_TIMEOUT`, `LDAP_ADMIN_GROUPS`) e uma variável de grupos para cada perfil.
- O Fortify continua com o formulário, a sessão e o limite de tentativas. `Fortify::authenticateUsing()` chama o serviço do AD; a senha nunca é conferida no banco.
- O perfil é recalculado a cada login pelos grupos diretos de `memberOf`: Admin vale mais que os turnos, os turnos valem mais que o somente leitura, e Faturamento com Recepção é barrado. O acesso é sempre fechado: sem um dos quatro grupos, ninguém entra.
- A coluna `users.username` guarda o login do AD, com unicidade em `lower(username)`. A senha local é aleatória.
- Saem o cadastro, a recuperação e a troca de senha, a verificação de e-mail, os dois fatores, as passkeys e a edição do perfil. A migration `drop_local_login_tables` apaga as tabelas `passkeys` e `password_reset_tokens` e as colunas de dois fatores de `users`.
- O certificado público da autoridade certificadora interna (`docker/certs/costao-hercules-ca.crt`, o mesmo do TD Academy) é versionado e apontado por `LDAPTLS_CACERT` no Docker.
- A extensão `ldap` entra na imagem Docker, no CI e no `composer.json` (`ext-ldap`).
- Os testes trocam o serviço do AD por um falso (mock do Mockery ou subclasse com bind e busca falsos); nenhum teste fala com o AD de verdade (`LDAP_URL` vazio no `phpunit.xml`).

## Consequences

**Positive:**

- Mesmo fluxo e mesmas variáveis do TD Academy: quem mantém um entende o outro.
- Sem conta de serviço: não há senha de serviço para guardar nem trocar.
- O app não guarda a senha das pessoas.
- As chaves para `users` continuam valendo, porque cada pessoa do AD tem uma linha local.

**Negative:**

- O servidor precisa alcançar o AD na porta 389 e confiar no certificado interno; sem isso, ninguém entra.
- A extensão `ldap` precisa estar no PHP de desenvolvimento, do CI e de produção. Sem Docker, o `composer install` falha até a extensão ser instalada.
- O código LDAP é do projeto, não de um pacote: correções no TD Academy precisam ser trazidas à mão.
- Grupos dentro de grupos não contam. Uma mudança de grupo no AD só vale no próximo login.
- O certificado da CA interna vence em 13/11/2034 e precisa ser trocado no repositório antes disso.
