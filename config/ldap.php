<?php

/*
|--------------------------------------------------------------------------
| Active Directory
|--------------------------------------------------------------------------
|
| Login no AD (R-60) no mesmo padrão do TD Academy: StartTLS, bind com o UPN da própria
| pessoa (usuario@dominio), busca pelo sAMAccountName e perfil pelos grupos. Não há conta
| de serviço nem senha local.
|
*/

$groups = fn (string $value): array => array_values(array_filter(array_map('trim', explode(',', $value))));

return [

    // Nome DNS do controlador de domínio, não o IP: o certificado é emitido para o nome.
    'url' => env('LDAP_URL'),

    'base_dn' => env('LDAP_BASE_DN'),

    // Sufixo do UPN: o login "joao" faz o bind como "joao@<domínio>".
    'domain' => env('LDAP_DOMAIN'),

    // Liga a criptografia antes de mandar a senha. A CA interna vem de LDAPTLS_CACERT.
    'start_tls' => (bool) env('LDAP_START_TLS', true),

    // Segundos para conectar e buscar: o PHP não trava se o controlador não responder.
    'timeout' => (int) env('LDAP_TIMEOUT', 5),

    // CN dos grupos de cada perfil, separados por vírgula (R-61). Quem não está em nenhum
    // não entra; quem está em Faturamento e Recepção ao mesmo tempo é barrado (R-61a).
    'groups' => [
        'admin' => $groups((string) env('LDAP_ADMIN_GROUPS', 'SCC_ADMIN')),
        'faturamento' => $groups((string) env('LDAP_FATURAMENTO_GROUPS', 'SCC_FATURAMENTO')),
        'recepcao' => $groups((string) env('LDAP_RECEPCAO_GROUPS', 'SCC_RECEPCAO')),
        'user' => $groups((string) env('LDAP_USER_GROUPS', 'SCC_USERS')),
    ],

];
