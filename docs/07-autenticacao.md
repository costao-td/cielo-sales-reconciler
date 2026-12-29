# Autenticação

## Situação atual (provisória)

O login usa o Laravel Fortify com e-mail e senha guardados no banco. É provisório: o login definitivo vai ser pelo Active Directory (LDAPS), quando a TI passar os nomes dos grupos.

- **Cadastro público desligado.** Os usuários de desenvolvimento vêm do `php artisan db:seed`, que só roda com `APP_ENV=local`.
- **Perfil:** coluna `users.role` (`faturamento`, `recepcao`, `admin`, `user`). Sem perfil definido, o usuário é `user` (somente leitura). O perfil não pode ser alterado por formulário (fica fora do `#[Fillable]`).
- **Recursos do Fortify ligados:** recuperação de senha, verificação de e-mail, autenticação em dois fatores (TOTP) e passkeys (`config/fortify.php`).

## Sessão

- Cookie de sessão HttpOnly e SameSite=Lax, sessão guardada no banco (`SESSION_DRIVER=database`), validade de 120 minutos.
- Proteção CSRF do Laravel em todos os formulários.
- Em produção, com HTTPS, ligar `SESSION_SECURE_COOKIE=true`.

## Limite de tentativas

| Ação                   | Limite        | Chave                     |
| ---------------------- | ------------- | ------------------------- |
| Login                  | 5 por minuto  | e-mail + IP               |
| Código de dois fatores | 5 por minuto  | sessão de login           |
| Passkey                | 10 por minuto | credencial ou sessão + IP |
| Trocar senha           | 6 por minuto  | usuário                   |

Mensagens de login em português: `lang/pt_BR/auth.php`.

## Permissões

Regras em `app/Policies/SalePolicy.php`. A tela só recebe pronto se cada venda pode ser clicada (`can_toggle`); quem decide é sempre o servidor.

| Ação                                                       | Faturamento             | Recepção             | Admin             | User |
| ---------------------------------------------------------- | ----------------------- | -------------------- | ----------------- | ---- |
| Ver Última data, Todas as datas, busca, imprimir, exportar | sim                     | sim                  | sim               | sim  |
| Importar planilha                                          | sim                     | sim                  | sim               | não  |
| Marcar venda                                               | sim (turno Faturamento) | sim (turno Recepção) | sim (turno Admin) | não  |
| Desmarcar venda                                            | só as do Faturamento    | só as da Recepção    | qualquer uma      | não  |

Uma recusa dentro da tela volta para a página com um aviso; fora do Inertia, responde 403.

## Login pelo AD (planejado)

- Pacote previsto: `directorytree/ldaprecord-laravel`, com uma conta de serviço somente leitura.
- Grupos: Faturamento, Recepção, Admin e User. O turno de cada pessoa vem do grupo.
- Quem estiver ao mesmo tempo em Faturamento e Recepção é barrado no login (R-61a).
- Nome e e-mail passam a vir do AD e deixam de ser editáveis em Configurações › Perfil (R-62a). Hoje, no login provisório, essa edição ainda existe: a pessoa pode mudar o nome que aparece em "Lançado por".
