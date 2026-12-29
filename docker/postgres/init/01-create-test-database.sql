-- Roda só na primeira subida do volume do Postgres.
-- Banco separado para os testes (phpunit.xml usa DB_DATABASE=cielo_reconciler_test).
CREATE DATABASE cielo_reconciler_test;
