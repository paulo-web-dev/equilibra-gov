# Equilibra.gov

## Objetivo do produto

Plataforma web **API-first** que analisa contratos entre o poder público e seus fornecedores e aponta o impacto de duas mudanças estruturais:

1. **Reforma tributária do consumo** — IBS/CBS, LC 214/2025, com foco nas compras governamentais (arts. 373 a 377) e no redutor aplicável a elas.
2. **Fim da escala 6x1** — EC 141/2026, com efeito sobre o custo de mão de obra de contratos com dedicação exclusiva.

O usuário sobe o contrato, a IA extrai os dados relevantes, o motor de cálculo aplica os parâmetros vigentes e o sistema entrega um relatório com o impacto e o fundamento normativo.

## Módulos

- **Órgão Público** (agora): prefeituras, câmaras, autarquias, fundos, consórcios e institutos de previdência analisando os contratos que *pagam*.
- **Empresário** (depois): fornecedores analisando os contratos que *executam* — reequilíbrio econômico-financeiro, repactuação, precificação.

Os dois módulos compartilham o mesmo núcleo (tenants, contratos, motor de cálculo); o tipo do tenant (`orgao_publico` | `empresa`) define o que cada um enxerga.

## Regra de ouro: carga tributária efetiva, não troca de alíquota

Nunca calcular o impacto como "sai ISS/PIS/Cofins/ICMS, entra IBS/CBS" aplicando uma alíquota no lugar da outra. O que importa é a **carga tributária efetiva** embutida no preço do contrato antes e depois. Isso exige considerar, no mínimo:

- base de cálculo (tributos "por dentro" no regime atual × IBS/CBS "por fora");
- não cumulatividade e créditos do fornecedor ao longo da cadeia;
- regime do fornecedor (Simples Nacional, lucro presumido, lucro real);
- redutor de compras governamentais e regras de destinação ao ente contratante;
- cronograma de transição (2026–2033): cada competência usa os parâmetros vigentes na data.

Se um cálculo não consegue sustentar a carga efetiva por falta de dado, ele deve dizer o que falta, e não cair para a troca simples de alíquota.

## Stack

- **PHP 8.3** (plataforma travada em `composer.json` → `config.platform.php`), **Laravel 12**
- **Banco**: SQLite em desenvolvimento e testes; MySQL 8+ ou PostgreSQL 15+ em produção. Nada de SQL específico de um driver sem fallback.
- **API**: Laravel Sanctum (tokens), rotas em `routes/api.php`, respostas via API Resources (`app/Http/Resources`)
- **Testes**: Pest 3 (`tests/Feature` usa `RefreshDatabase`; `tests/Unit` é puro), incluindo testes de arquitetura (`tests/Unit/ArchTest.php`)
- **Estilo**: Laravel Pint (`vendor/bin/pint`)

### Ambiente local (Windows desta máquina)

O `php` do PATH é o do XAMPP (8.1), incompatível. Use o PHP de `C:\php84` (8.4, roda o código 8.3 sem problema):

```bash
/c/php84/php.exe artisan migrate:fresh --seed
/c/php84/php.exe vendor/bin/pest
/c/php84/php.exe vendor/bin/pint
```

O Composer global (2.2.3) é antigo; prefira um `composer.phar` atual rodando com `/c/php84/php.exe`. O `pest --init` e outros comandos com prompt travam em modo não interativo.

## Convenções

- **Código em inglês** (classes, métodos, variáveis, colunas, rotas, chaves JSON, mensagens de commit).
- **Interface em português** (labels, mensagens de erro e validação, textos de relatório, documentação de produto).
- **Valores persistidos de enums de domínio em português** (`orgao_publico`, `prefeitura`, `pendente_promulgacao`), porque são vocabulário jurídico e aparecem na API; os nomes dos cases são em inglês. Todo enum tem `label()` em português.
- **Nomes de tabela**: em inglês, exceto quando o nome é termo normativo já fixado no produto (`parametros_tributarios`). O model fica em inglês (`TaxParameter`) com `$table` explícito.
- **Dinheiro e percentuais**: colunas `decimal`, valores tratados como string e calculados com **bcmath**. Nunca `float`. Percentuais são armazenados como pontos percentuais com 4 casas (`10.4000` = 10,4%).
- **Datas sem hora** (vigências, competências): cast `App\Casts\DateOnly`, que grava `Y-m-d` em qualquer driver.
- **CNPJ**: armazenado normalizado (14 caracteres, sem máscara) e validado por `App\Support\Cnpj`, que já aceita o **CNPJ alfanumérico** (IN RFB 2.229/2024).
- **Testes obrigatórios no motor de cálculo**: nenhuma regra de cálculo entra sem teste cobrindo o caso típico, as bordas de vigência, cada cenário (principal e alternativo) e o arredondamento. Bug de cálculo corrigido = teste de regressão junto.
- **API**: dinheiro trafega como string decimal (`"1500000.00"`), datas como `Y-m-d`, enums pelo valor em português com `*_label` ao lado. Mensagens de erro e validação em português (`lang/pt_BR`); regra nova de validação usada na API ganha tradução lá. Create (`POST`) exige o payload completo; update (`PATCH`/`PUT`) é parcial, e regras que cruzam campos (vigência, regime × opção IBS/CBS) comparam com o valor gravado.
- **Fornecedores e contratos**: `suppliers.tax_regime` pode ser nulo (não informado); o motor deve apontar a falta, nunca presumir regime. Contrato só aponta para fornecedor do mesmo tenant (FK composta `(tenant_id, supplier_id)` + validação). Contratos `servico_dedicacao_exclusiva` são os alvos da análise 6x1.
- Todo PR roda `pest` e `pint` limpos.

## Multi-tenancy (por coluna)

- `tenants` é a raiz. Todo usuário pertence a um tenant (`users.tenant_id`, não preenchível em massa).
- **Todo dado de negócio** tem `tenant_id` (FK `constrained()->restrictOnDelete()`, com índices compostos começando por `tenant_id`) e o model usa o trait `App\Tenancy\BelongsToTenant`, que:
  - aplica o escopo global `TenantScope` (filtra pelo tenant atual);
  - **falha fechado**: sem tenant no contexto, a consulta lança `TenantNotResolvedException`, nunca devolve "tudo";
  - preenche `tenant_id` na criação e impede criar para outro tenant ou mover registro entre tenants (`CrossTenantViolationException`).
- O tenant atual vive em `App\Tenancy\TenantContext` (singleton *scoped*, reiniciado a cada request/job).
  - HTTP: rotas de tenant ficam no grupo `['auth:sanctum', 'tenant']`. O middleware `tenant` roda antes do route-model binding.
  - Jobs, comandos e seeders: `app(TenantContext::class)->runAs($tenant, fn () => ...)`.
- Bypass só explícito e para tarefa de plataforma: `Model::withoutGlobalScope(TenantScope::class)`. Nunca usar `DB::table()` em tabela de negócio.
- `User` **não** tem escopo global (a autenticação precisa achá-lo antes de saber o tenant). Em código de tenant, listar usuários via `$tenant->users()`.
- Guardrails automáticos: `TenancyGuardrailsTest` falha se surgir tabela sem `tenant_id` fora da lista de exceções; `ArchTest` falha se um model em `App\Models` não usar `BelongsToTenant` (exceções: `Tenant`, `User`, `TaxParameter`). Adicionar exceção é decisão de revisão, não de conveniência.

## Parâmetros tributários

- Tabela `parametros_tributarios` (model `TaxParameter`): vigência início/fim, alíquota CBS, alíquota IBS, redutor de compras governamentais, fator de transição do ISS/ICMS (`iss_icms_factor`: 100 até 2028; 90/80/70/60 de 2029 a 2032), status normativo e fonte normativa, por **cenário** (`principal` | `alternativo`).
- **Nenhuma alíquota ou redutor fixo no código.** O motor sempre busca `TaxParameter::findEffective($data, $cenario)`.
- Não há sobreposição de vigência dentro do mesmo cenário (validado no model).
- Dado global de referência, compartilhado por todos os tenants (sem `tenant_id`).
- Todo resultado de cálculo deve registrar o parâmetro usado (id, cenário, status normativo) e o relatório deve sinalizar valores não vigentes (`pendente_promulgacao`, `estimativa`).
- Carga inicial (`TaxParameterSeeder`, idempotente):
  - **principal, 2027**: CBS 10,4% + IBS 0,1%; redutor 39,7% — PRS 76/2026, aprovado pelo Senado em 09/12/2026, pendente de promulgação;
  - **alternativo, 2027**: valores do TCU (Acórdão 3.290/2026-TCU-Plenário) — CBS 11,3% + IBS 0,1%; redutor 44,2%.
- No CLI, `senado` = `principal` e `tcu` = `alternativo` (apelidos válidos para os dados de 2027).
- Parâmetros legais que não são IBS/CBS (PIS/Cofins atuais, margem de neutralidade, data de publicação da LC 214/2025, etapas da jornada) ficam em `config/equilibra.php`, com a fonte.

## Motor de cálculo

Domínio puro em `app/Domain` (sem HTTP, sem Eloquent, sem helpers do framework — garantido pelo `ArchTest`). Parâmetros entram como DTOs (`TaxParameter::toTaxRates()`); a fronteira com o banco é `App\Services\ImpactSimulator`. Simulação no terminal: `php artisan equilibra:simular --help`.

### Reequilíbrio tributário (`App\Domain\Rebalancing`)

Ideia: o preço é recomposto para que a **receita líquida de tributos** da contratada seja a mesma antes (2026) e depois (ano de referência, 2027–2033). Por unidade do valor-base `V`:

| Símbolo | Significado |
|---|---|
| `k` | PIS + Cofins do regime: cumulativo 3,65% (lucro presumido, ou lucro real com receita do art. 10 da Lei 10.833/2003); não cumulativo 9,25% (lucro real) |
| `m` | % do valor em materiais/insumos que geram crédito |
| `s`, `b` | alíquota do ISS e % do preço que forma a base do ISS |
| `f` | fator de transição do ISS no ano (`iss_icms_factor`) |
| `t` | CBS + IBS nominal do ano |
| `tₑ` | alíquota nas compras governamentais = `t × (1 − redutor)` |
| `ΔL` | acréscimo do custo de mão de obra pela jornada (0 sem mão de obra) |

```
Antes:  PIS/Cofins₀ = V·k − (não cumulativo ? V·m·k : 0)
        ISS₀        = V·b·s
        R₀          = V − PIS/Cofins₀ − ISS₀                 receita líquida de tributos
Depois: C   = V·m·t ÷ (1 + t)                               crédito de IBS/CBS nos materiais (preço mantido)
        B   = (R₀ + ΔL − C) ÷ (1 − s·f·b)                   valor sem IBS/CBS que preserva R₀
        V₁  = B·(1 + tₑ)                                    repasse integral (art. 374, §1º)
Carga antes  = (PIS/Cofins₀ + ISS₀) ÷ V
Carga depois = (B·tₑ − C + B·s·f·b) ÷ V₁                    (só a parte tributária, ΔL = 0)
Variação     = V₁ ÷ V − 1
Equilíbrio   m* = ( (1 − s·f·b) ÷ (1 + tₑ) − (1 − k − s·b) ) ÷ ( k·[não cumulativo] − t ÷ (1 + t) )
```

- **Sentido** (só da variação tributária, arredondada a 4 casas): `> +margem` → `pedido_da_contratada` (art. 376); `< −margem` → `reducao_de_oficio` (art. 375); senão `neutro`. Margem padrão 0,10 p.p. (`EQUILIBRA_NEUTRAL_MARGIN`), sobrescrevível por simulação. A parte da jornada não usa os arts. 375/376: segue repactuação (Lei 14.133/2021).
- **Premissas**: materiais mantêm o preço e passam a embutir IBS/CBS creditável à alíquota cheia; IBS/CBS não integra a base do ISS; 2026 sem efeito da CBS/IBS de teste; IRPJ/CSLL e ICMS fora; a parcela de IBS/CBS destinada ao próprio ente não é abatida.
- **Não calcula (alerta `impeditivo`)**: regime não informado; Simples Nacional/MEI, com ou sem opção pelo regime regular (híbrido) — falta a parcela de PIS/Cofins e ISS do DAS.
- **Calcula com alerta**: proposta posterior a 16/01/2025 (`applicable = false`, valores só de referência); data da proposta ausente; estoques anteriores à reforma (crédito superestimado); parâmetro não vigente; créditos maiores que o débito; matriz de risco com o risco tributário na contratada (informativo: aplica-se mesmo assim, art. 374, §2º); lucro real com receita cumulativa (usa 3,65%).
- **Arredondamento**: bcmath com 12 casas no meio do caminho; ao final, dinheiro em 2 casas e percentuais em 4, meio para cima (afastando do zero), sem "−0,00".

### Jornada — fim da escala 6x1 (`App\Domain\Workweek`)

A cobertura do posto é mantida e não há redução salarial; com limite legal menor, cobrir as mesmas horas exige mão de obra proporcionalmente maior.

```
nova jornada = mín(jornada da CCT, limite legal na data)    44h → 42h em 16/12/2026; 42h → 40h em 16/12/2027
fator        = jornada da CCT ÷ nova jornada                 44/42 = 1,047619 (+4,7619%); 44/40 = +10%; 42/40 = +5%
novo divisor = divisor da CCT × nova jornada ÷ jornada da CCT    220 → 210 → 200
ΔL           = custo de mão de obra × (fator − 1)
```

Combinação: `ΔL` entra na mesma equação do reequilíbrio tributário (acima), porque o custo extra também precisa ser grossado pelo IBS/CBS e pelo ISS; o resultado traz a variação tributária, a da jornada e a combinada.

### Divergências conhecidas (aguardando decisão)

Valores de referência da especificação × motor (R$ 1.000.000, ISS 0%, 2027). O motor **não** foi ajustado para bater; os testes de referência divergentes ficam `skipped` com esperado × obtido, e os valores obtidos estão travados nos testes unitários.

| Caso | Esperado | Obtido |
|---|---|---|
| Cumulativo, 10% materiais, TCU | +1,6838% | +1,3906% |
| Cumulativo, 10% materiais, Senado | +1,76% | +1,4400% |
| Não cumulativo, 10% materiais, TCU | −3,59% | −3,5818% ✓ |
| Não cumulativo, 10% materiais, Senado | −3,52% | −3,5310% ✓ |
| Equilíbrio do cumulativo, TCU | ~33% | 22,7759% |
| Equilíbrio do cumulativo, Senado | ~35,3–36% | 24,2520% |
| 6x1, etapa de 42h | +4,76% | +4,7619% ✓ |
| Limpeza lucro real, tributária + 6x1 (70% mão de obra, 10% materiais) | ~−0,08% | −0,0364% (TCU) / +0,0134% (Senado) |

## Roadmap

1. **MVP**: cadastro (tenant, usuários, fornecedores, contratos) → upload do contrato → extração por IA → check da reforma tributária (carga efetiva, cenários principal e alternativo) → relatório.
2. **Escala 6x1**: impacto da EC 141/2026 sobre contratos com mão de obra dedicada.
3. **Módulo Empresário**.
4. **Minutas e prazos**: geração de minutas (aditivos, pedidos de reequilíbrio/repactuação) e controle de prazos.
5. **Apps** (mobile/desktop) consumindo a mesma API.
