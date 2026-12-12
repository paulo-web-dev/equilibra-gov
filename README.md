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

Em ambiente local, o seed cria o super administrador da plataforma (`superadmin@equilibra.gov.test` / `password`) e dois órgãos de demonstração (`demo@equilibra.gov.test` / `password`).

A extração por IA roda na fila (driver `database`): deixe `php artisan queue:work` rodando. Credenciais da API do Claude: `ant auth login` (perfil lido pelo SDK) ou `ANTHROPIC_API_KEY` no `.env`. Para testar no terminal, sem gravar nada: `php artisan equilibra:extrair contrato.pdf bdi.pdf` (ou uma pasta; a IA identifica o tipo de cada arquivo, ou use `--tipo=`). Os documentos são consolidados num único rascunho, com a origem de cada campo; `--salvar --tenant=<id>` grava esse rascunho.

Antes da extração, uma triagem barata (Claude Haiku, só a 1ª página) classifica cada arquivo e **pula** projetos de engenharia, memoriais, pareceres e avisos de sessão (a lista sai no fim; `--todos` extrai tudo). `--estimar` faz só a triagem e conta os tokens, sem extrair, e mostra o custo direto e em lote. Na fila, a extração vai pela Batch API (metade do preço, resposta em até 24 h; `EQUILIBRA_EXTRACTION_BATCH=false` desliga).

Relatório de um contrato no terminal: `php artisan equilibra:relatorio {id} [--pdf=relatorio.pdf] [--json] [--analisar]`. Exemplos gerados do seed local em `docs/exemplos/` (limpeza no lucro real da Prefeitura de demonstração e limpeza MEI da Câmara).

Depois da extração, o rascunho é enriquecido sem IA: regime tributário por prioridade (usuário > Receita Simples/MEI > BDI do contrato > ECF > IA; Receita pela BrasilAPI, cache de 30 dias) e código IBGE pelo município e UF (o seed carrega os 5.571 municípios). Para consultar um CNPJ no terminal: `php artisan equilibra:cnpj 00.000.000/0001-00`.

## Interface web

Em dois terminais:

```bash
php artisan serve          # http://127.0.0.1:8000
php artisan queue:work     # extração por IA dos documentos enviados
```

Entre com `demo@equilibra.gov.test` / `password` (gestor da Prefeitura de demonstração), `demo-camara@equilibra.gov.test` / `password` (gestor da Câmara) ou `superadmin@equilibra.gov.test` / `password` (super administrador da plataforma). Telas:

- **Painel** (`/`): KPIs (contratos cadastrados, analisados, aguardando conferência, impacto a reduzir e a aumentar, economia potencial), gráficos (vereditos, 10 maiores impactos, análises por mês, regimes), "Precisa da sua atenção" com os prazos em contagem regressiva, progresso do órgão e a carteira nos 4 grupos, com a carteira em PDF. No primeiro acesso abre um tour guiado (`?tour=1` reabre).
- **Contratos** (`/contratos`): busca e filtros por situação e veredito (selo colorido), sem recarregar a página.
- **Como usar** (`/como-usar`): passo a passo ilustrado e glossário.
- **Enviar documentos** (`/documentos/enviar`): um ou vários PDFs; os enviados juntos formam um único rascunho (ou se juntam a um rascunho escolhido).
- **Documentos** (`/documentos`): situação da triagem e da extração, custo, "extrair mesmo assim" para os pulados; a página se atualiza sozinha enquanto há extração em andamento.
- **Conferência** (`/contratos/{id}/conferencia`): o PDF à esquerda (PDF.js local, em `public/vendor/pdfjs`) e os campos à direita; clicar num campo leva o PDF à página da evidência e destaca o trecho (quando o PDF tem texto). Cor por confiança: verde alta, amarelo média, vermelho baixa. Cada campo com o trecho, a página, a origem e a confiança; corrigir (notação brasileira), confirmar, "não consta", confirmar de uma vez os de confiança alta, refazer as consultas à Receita/IBGE e marcar como conferido (roda a análise).
- **Módulo ADM** (`/admin`, só super administrador, sem órgão): painel da plataforma (clientes por situação, assinaturas vencendo em 30 dias, uso de IA por cliente), clientes (cadastro com CNPJ pela BrasilAPI, município pelo IBGE, plano, limites, assinatura e convite ao gestor; lista com busca, filtros e uso; "entrar como", só visualização, auditado) e parâmetros globais (`/admin/parametros-tributarios`, `/admin/parametros-municipais`), com histórico e o botão "Refazer análises afetadas". Criar o super administrador: `php artisan equilibra:admin email@exemplo --nome="Nome"` (imprime o link do convite).
- **Usuários** e **Meu órgão** (só gestor): convite por e-mail com perfil (gestor, analista, leitor), desativar/reativar, reenviar convite, bloqueio no limite do plano; dados, plano, limites, uso, assinatura e auditoria do órgão. Esqueci a senha na tela de login.
- **Contrato** (`/contratos/{id}`): card grande do veredito (percentual e R$), Senado × TCU lado a lado, jornada 6x1, recomendação, próximos passos com a natureza de cada data, documentos e o relatório completo; botões "Baixar relatório PDF" e "Refazer análise".

Demonstração do **Módulo Empresário** (criada pelo seed local, ou `php artisan db:seed --class=DemoCompanySeeder`): a empresa fictícia "Brilho Limpeza e Conservação Ltda. (demonstração)", lucro real, plano Pro, com 3 contratos com órgãos fictícios — DEMO-EMP-01/2024 (receita no regime cumulativo: direito a pedir aumento, pedido já protocolado), DEMO-EMP-02/2024 (caso de referência da limpeza: o órgão pode reduzir de ofício) e DEMO-EMP-03/2025 (executado por uma empresa fictícia do Simples Nacional, sem empregado: faltam dados — composição do DAS — e jornada que não se aplica). Entre com `gestor@brilho.demo.test` ou `analista@brilho.demo.test`, senha `password`.

Demonstração com Monções-SP: `php artisan db:seed --class=DemoMoncoesSeeder` cria a Prefeitura e a Câmara de Monções (nome, CNPJ e código IBGE públicos) com 3 contratos conferidos e analisados; entre com `gestor.camara@moncoes.demo.test`, `analista.camara@moncoes.demo.test`, `leitor.camara@moncoes.demo.test`, `gestor.prefeitura@moncoes.demo.test` ou `analista.prefeitura@moncoes.demo.test` (e `superadmin@equilibra.gov.test` para o módulo ADM), senha `password`. O contrato 03/2026 da Câmara (limpeza, MEI) traz os dados do contrato assinado (objeto, R$ 24.000,00 em 12 × R$ 2.000,00, assinatura em 16/01/2026, vigência até 15/01/2027); o % de mão de obra e a jornada de 44h são premissas de demonstração, e como o contrato não diz se o MEI tem empregado, o relatório mostra "jornada não se aplica sem empregado" e pede a comprovação (eSocial/CAGED). Os dois da Prefeitura são fictícios e marcados como demonstração.

Na fila, a extração vai pela Batch API (até 24 h). Para ver o resultado em minutos ao testar pela interface, use `EQUILIBRA_EXTRACTION_BATCH=false` no `.env`. Produção não precisa de Node: o CSS compilado, as fontes, os ícones e as bibliotecas (Chart.js, Driver.js, PDF.js) estão no repositório. Para mexer no visual: `npm install`, `npm run build` (copia os arquivos de `node_modules` e compila o CSS) ou `npm run watch:css` (o `composer dev` já roda). Guia de design em `docs/design.md`.

## Deploy com Docker (homologação/produção)

Primeira instalação: `./deploy/install.sh` (gera o `.env` com segredos no próprio servidor, migra, carrega a demonstração e sobe). Passo a passo equivalente:

```bash
cp .env.production.example .env        # preencha APP_KEY, senhas do banco, ANTHROPIC_API_KEY, EQUILIBRA_DEMO_PASSWORD
docker compose -f compose.prod.yml build app
docker compose -f compose.prod.yml run --rm --no-deps app php artisan key:generate --show   # cole em APP_KEY
docker compose -f compose.prod.yml up -d db
docker compose -f compose.prod.yml run --rm app php artisan migrate --force --seed
docker compose -f compose.prod.yml run --rm app php artisan db:seed --force --class=DemoMoncoesSeeder   # opcional
docker compose -f compose.prod.yml run --rm app php artisan db:seed --force --class=DemoCompanySeeder   # opcional
docker compose -f compose.prod.yml up -d
./deploy/deploy.sh                      # próximos deploys
```

A aplicação escuta só em `127.0.0.1:8090` (`APP_PORT`); o acesso público é pelo Apache do host (`deploy/apache/equilibragov.com.br.conf`) com HTTPS via certbot. Backup diário: `deploy/backup.sh` no crontab do usuário.

## API

Todas as rotas ficam sob `/api` e respondem JSON. Exceto a emissão de token, exigem `Authorization: Bearer <token>` e enxergam apenas os dados do tenant do usuário (registro de outro tenant → `404`).

| Método | Rota | Descrição |
|---|---|---|
| `POST` | `/auth/tokens` | Emite token (`email`, `password`, `device_name`). Limite de 5 tentativas/min por e-mail + IP. |
| `DELETE` | `/auth/tokens/current` | Revoga o token usado na requisição. |
| `GET` | `/me` | Usuário autenticado e seu tenant. |
| `GET/POST` | `/suppliers` | Lista (`search`, `per_page`) e cadastra fornecedores. |
| `GET/PATCH/DELETE` | `/suppliers/{id}` | Consulta, altera e exclui (exclusão bloqueada com `409` se houver contratos). |
| `GET/POST` | `/contracts` | Lista (`supplier_id`, `category`, `status`, `active_on`, `search`, `per_page`) e cadastra contratos. |
| `GET/PATCH/DELETE` | `/contracts/{id}` | Consulta, altera e exclui (rascunho não se altera por aqui: `409`; exclusão bloqueada se houver documentos). |
| `GET/POST` | `/contract-documents` | Lista (`contract_id`, `extraction_status`) e envia PDF (`multipart`: `file`; `type` e `contract_id` opcionais — sem `type`, a IA identifica o tipo). Envio → `202` e extração na fila; arquivo repetido no tenant → `409`. |
| `GET` | `/contract-documents/{id}` e `/{id}/file` | Situação da extração e da triagem, tokens e custo estimado; download do PDF. |
| `POST` | `/contract-documents/{id}/extract` | Extrai um documento pulado na triagem ou com falha (`202`). No envio, `force=1` já dispensa a decisão da triagem. |
| `GET` | `/contracts/{id}/fields` | Campos extraídos: valor atual, resposta da IA (valor, confiança, trecho, página, motivo) e histórico. |
| `PATCH` | `/contracts/{id}/fields/{campo}` | `{"value": ...}` corrige (`null` = não consta); `{"confirm": true}` confirma o valor atual. |
| `POST` | `/contracts/{id}/enrich` | Refaz o enriquecimento do rascunho (Receita via BrasilAPI e IBGE); `?fresh=1` ignora o cache do CNPJ. |
| `POST` | `/contracts/{id}/review` | Marca o rascunho como conferido e roda a análise (devolve as análises). |
| `GET/POST` | `/contracts/{id}/analyses` | Última análise (`?all=1`: todas) / roda de novo. |
| `GET` | `/contracts/{id}/report` | Relatório ponto a ponto da última análise (`?format=json` ou `pdf`): resumo com a base (saldo a partir de 01/01/2027, informado ou estimado), recomendação e rito, próximos passos com datas, impacto (Senado, com o TCU em comparação), 6x1, dados conferidos, anexos (memórias e fontes) e bloco de assinatura. |
| `GET` | `/reports/portfolio` | Carteira do órgão (`json` ou `pdf`): todos os contratos em "reduzir de ofício", "aguardar pedido", "sem efeito" e "faltam dados", por impacto em R$. |
| `GET/PATCH` | `/contracts/{id}/claims/{tipo}` | **Só empresa** (`404` para órgão). `tipo` = `pedido_reequilibrio` (aumento, art. 376) ou `manifestacao_reducao` (redução de ofício, art. 375). `GET` devolve o pleito (ou o rascunho em memória, `id` nulo) com os prazos; `PATCH` grava `fields`, `notified_on`, `response_due_on`, `notes` e/ou a situação (`status`, `filed_on`, `protocol_number`, `decided_on`, `note`). |
| `GET` | `/contracts/{id}/claims/{tipo}/document` | Documento do pleito por modelo determinístico (`?format=json`, `docx` ou `pdf`). |

Formatos: valores monetários como string decimal com ponto (`"1500000.00"`); datas `AAAA-MM-DD`; CNPJ com ou sem máscara (inclusive alfanumérico) na entrada, sempre mascarado na saída. Enums trafegam pelo valor em português (`lucro_presumido`, `servico_dedicacao_exclusiva`) com um campo `*_label` ao lado.

Exemplo rápido com o tenant de demonstração:

```bash
curl -s -X POST http://localhost:8000/api/auth/tokens \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"demo@equilibra.gov.test","password":"password","device_name":"curl"}'

curl -s http://localhost:8000/api/contracts?active_on=2026-12-11 \
  -H 'Accept: application/json' -H 'Authorization: Bearer <token>'
```
