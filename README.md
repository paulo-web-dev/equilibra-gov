# Equilibra.gov

Plataforma API-first que analisa contratos entre o poder público e fornecedores e aponta o impacto da reforma tributária (LC 214/2025, arts. 373–377) e do fim da escala 6x1 (EC 141/2026).

Visão do produto, convenções e roadmap: [CLAUDE.md](CLAUDE.md).

## Rodando localmente

Requisitos: PHP 8.3+ com `pdo_sqlite`, `bcmath` e `intl`; Composer 2.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan test        # ou: vendor/bin/pest
```

Em ambiente local, o seed cria um tenant de demonstração (`demo@equilibra.gov.test` / `password`).
