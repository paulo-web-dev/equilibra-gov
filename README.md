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

## API

Todas as rotas ficam sob `/api` e respondem JSON. Exceto a emissão de token, exigem `Authorization: Bearer <token>` e enxergam apenas os dados do tenant do usuário (registro de outro tenant → `404`).

| Método | Rota | Descrição |
|---|---|---|
| `POST` | `/auth/tokens` | Emite token (`email`, `password`, `device_name`). Limite de 5 tentativas/min por e-mail + IP. |
| `DELETE` | `/auth/tokens/current` | Revoga o token usado na requisição. |
| `GET` | `/me` | Usuário autenticado e seu tenant. |
| `GET/POST` | `/suppliers` | Lista (`search`, `per_page`) e cadastra fornecedores. |
| `GET/PATCH/DELETE` | `/suppliers/{id}` | Consulta, altera e exclui (exclusão bloqueada com `409` se houver contratos). |
| `GET/POST` | `/contracts` | Lista (`supplier_id`, `category`, `active_on`, `search`, `per_page`) e cadastra contratos. |
| `GET/PATCH/DELETE` | `/contracts/{id}` | Consulta, altera e exclui. |

Formatos: valores monetários como string decimal com ponto (`"1500000.00"`); datas `AAAA-MM-DD`; CNPJ com ou sem máscara (inclusive alfanumérico) na entrada, sempre mascarado na saída. Enums trafegam pelo valor em português (`lucro_presumido`, `servico_dedicacao_exclusiva`) com um campo `*_label` ao lado.

Exemplo rápido com o tenant de demonstração:

```bash
curl -s -X POST http://localhost:8000/api/auth/tokens \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"demo@equilibra.gov.test","password":"password","device_name":"curl"}'

curl -s http://localhost:8000/api/contracts?active_on=2026-12-11 \
  -H 'Accept: application/json' -H 'Authorization: Bearer <token>'
```
