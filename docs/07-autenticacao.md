# Autenticação

O login é só pelo Active Directory (AD) do Costão, no mesmo padrão do TD Academy. Não há cadastro, senha local, recuperação ou troca de senha, verificação de e-mail, dois fatores nem passkeys. Essas rotas não existem, e um teste confere isso (`tests/Feature/Auth/AuthenticationTest.php`).

## Fluxo do login

O Fortify recebe o formulário (`POST /login`), aplica o limite de tentativas e abre a sessão. Quem confere a senha é o AD, por meio de `app/Services/ActiveDirectory/`:

1. `ActiveDirectoryAuthenticator::normalizeUsername()` aceita `joao`, `joao@costao.com.br` ou `COSTAO\joao` e fica com `joao`.
2. O app conecta em `LDAP_URL` (LDAP v3, sem seguir referrals, tempo máximo de `LDAP_TIMEOUT` segundos) e liga o StartTLS antes de mandar a senha.
3. Faz o bind com `joao@LDAP_DOMAIN` e a senha digitada. Não há conta de serviço. Senha vazia é recusada antes de chegar ao AD, porque um bind sem senha é anônimo.
4. Busca a pessoa pelo `sAMAccountName` em `LDAP_BASE_DN` e lê `cn`, `mail` e `memberOf`. O login é escapado com `ldap_escape`, então `*`, `(` e `)` digitados não mudam a busca.
5. Calcula o perfil pelos grupos (tabela abaixo).
6. `ActiveDirectoryUserProvisioner` cria ou atualiza a pessoa em `users`. Login, nome, e-mail e perfil vêm do AD a cada login (R-62a). A senha local é aleatória e nunca serve para entrar.
7. A sessão abre sem "lembrar de mim", mesmo que o pedido traga `remember`. Nas estações compartilhadas, ela sempre expira.

## Grupos e perfis

| Grupo do AD (padrão) | Variável do `.env`        | Perfil                 |
| -------------------- | ------------------------- | ---------------------- |
| `SCC_ADMIN`          | `LDAP_ADMIN_GROUPS`       | Admin                  |
| `SCC_FATURAMENTO`    | `LDAP_FATURAMENTO_GROUPS` | Faturamento            |
| `SCC_RECEPCAO`       | `LDAP_RECEPCAO_GROUPS`    | Recepção               |
| `SCC_USERS`          | `LDAP_USER_GROUPS`        | User (somente leitura) |

- Admin vale mais que os turnos, e os turnos valem mais que o somente leitura.
- Quem não está em nenhum desses grupos não entra (R-61).
- Quem está em Faturamento e Recepção ao mesmo tempo é barrado, mesmo sendo Admin, com aviso para procurar a TI (R-61a).
- Só contam os grupos diretos do atributo `memberOf`. Grupos dentro de grupos não são expandidos.
- O perfil é recalculado a cada login. Quem mudou de grupo no AD precisa sair e entrar de novo.

## Mensagens

O motivo técnico vai para o log (`Falha de login no AD`). A tela mostra só a mensagem da tabela:

| Situação                                     | Mensagem na tela                                                                                                      |
| -------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| Usuário ou senha errados, ou conta sem login | Usuário ou senha do AD inválidos.                                                                                     |
| Fora dos grupos (R-61)                       | Seu usuário do AD não tem acesso à Conferência Cielo. Peça à TI para incluir você no grupo do seu setor.              |
| Faturamento e Recepção juntos (R-61a)        | Seu usuário está nos grupos de Faturamento e de Recepção ao mesmo tempo. Procure a TI para corrigir o cadastro no AD. |
| AD fora do alcance ou StartTLS recusado      | Não foi possível alcançar o Active Directory. Verifique a VPN/rede.                                                   |
| Configuração ou extensão `ldap` faltando     | Login corporativo indisponível. Contate a TI.                                                                         |

## Sessão

- Cookie de sessão HttpOnly e SameSite=Lax, sessão guardada no banco (`SESSION_DRIVER=database`), validade de 120 minutos.
- Proteção CSRF do Laravel em todos os formulários.
- **Saída automática (R-68):** 30 minutos sem mouse nem teclado em qualquer aba do app encerram a sessão, porque as estações são compartilhadas. A atualização automática da tela não conta como uso (`resources/js/hooks/use-idle-logout.ts`).
- Envio com a sessão já expirada (ex.: computador que hibernou) volta para a tela, que leva ao login, em vez da página 419 (`bootstrap/app.php`).
- Em produção, com HTTPS, ligar `SESSION_SECURE_COOKIE=true`.

## Limite de tentativas

| Limite        | Chave                                                                       |
| ------------- | --------------------------------------------------------------------------- |
| 5 por minuto  | login normalizado + IP: `joao`, `JOAO` e `joao@costao.com.br` contam juntos |
| 20 por minuto | IP: muitos usuários diferentes a partir do mesmo computador                 |

Passado o limite, o login responde 429 até o minuto acabar. Configurado em `app/Providers/FortifyServiceProvider.php`.

## Certificado da CA interna

O StartTLS confere o certificado do controlador de domínio com a autoridade certificadora interna do Costão. O certificado público fica em `docker/certs/costao-hercules-ca.crt`: é o mesmo do TD Academy (`costao-HERCULES-CA`, válido até 13/11/2034). O `docker-compose.yml` aponta para ele em `LDAPTLS_CACERT`.

- Use o nome DNS do controlador em `LDAP_URL`, não o IP: o certificado é emitido para o nome.
- Nunca desligue a verificação do certificado (`TLS_REQCERT never`).
- Em produção, ver [11-docker-e-deploy.md](11-docker-e-deploy.md).

## Permissões

Regras em `app/Policies/SalePolicy.php`. A tela só recebe pronto se cada venda pode ser clicada (`can_toggle`); quem decide é sempre o servidor.

| Ação                                                       | Faturamento             | Recepção             | Admin             | User |
| ---------------------------------------------------------- | ----------------------- | -------------------- | ----------------- | ---- |
| Ver Última data, Todas as datas, busca, imprimir, exportar | sim                     | sim                  | sim               | sim  |
| Importar planilha                                          | sim                     | sim                  | sim               | não  |
| Marcar venda                                               | sim (turno Faturamento) | sim (turno Recepção) | sim (turno Admin) | não  |
| Desmarcar venda                                            | só as do Faturamento    | só as da Recepção    | qualquer uma      | não  |

Uma recusa dentro da tela volta para a página com um aviso; fora do Inertia, responde 403.

Configurações › Perfil só mostra os dados que vieram do AD. Não há edição nem exclusão da própria conta: a auditoria perderia o vínculo com quem marcou cada venda.

## Problemas comuns

| Sintoma                                        | Causa provável                                                                   | O que fazer                                                                              |
| ---------------------------------------------- | -------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| "Não foi possível alcançar o Active Directory" | Fora da rede interna ou da VPN, porta 389 bloqueada ou certificado não conferido | Conferir a rede, o `LDAPTLS_CACERT`, o nome em `LDAP_URL` e o `storage/logs/laravel.log` |
| "Login corporativo indisponível"               | Extensão `ldap` ausente ou `LDAP_URL`, `LDAP_BASE_DN` ou `LDAP_DOMAIN` vazios    | Conferir a extensão do PHP e o `.env`                                                    |
| "não tem acesso à Conferência Cielo"           | Conta fora dos grupos `SCC_*`                                                    | Pedir à TI a inclusão no grupo do setor                                                  |
| Perfil antigo depois de mudar de grupo no AD   | O perfil só é recalculado no login                                               | Sair e entrar de novo                                                                    |
