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
- **IA**: SDK oficial `anthropic-ai/sdk` (PHP), só dentro de `ClaudeContractExtractor` (extração, lote, contagem de tokens) e `ClaudeDocumentTriage` (triagem); fila no driver `database` (`php artisan queue:work`)
- **PDF**: leitura com `smalot/pdfparser` (LGPL-3.0), só dentro de `App\Support\PdfFirstPage` (texto da 1ª página para a triagem; decodifica o arquivo inteiro, por isso só abaixo de 5 MB); geração com `dompdf/dompdf` (LGPL-2.1), só dentro de `App\Support\PdfRenderer` — PHP puro, sem Node/Chrome no servidor; HTML autocontido (recursos remotos desligados), fonte DejaVu Sans, cache em `storage/framework/dompdf`
- **Serviços externos sem IA**: BrasilAPI (CNPJ), pelo HTTP client do Laravel, só dentro de `BrasilApiCompanyRegistry`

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
- **Fornecedores e contratos**: `suppliers.tax_regime` pode ser nulo (não informado); o motor deve apontar a falta, nunca presumir regime. Contrato só aponta para fornecedor do mesmo tenant (FK composta `(tenant_id, supplier_id)` + validação). Contratos `servico_dedicacao_exclusiva` são os alvos da análise 6x1. Contrato tem `status` `rascunho` (vindo da extração, editado só pelos campos extraídos) ou `conferido` (criado pela API ou conferido); só o conferido entra na análise.
- Todo PR roda `pest` e `pint` limpos.

## Multi-tenancy (por coluna)

- `tenants` é a raiz. Todo usuário de cliente pertence a um tenant (`users.tenant_id`, não preenchível em massa); a única exceção é o `super_admin`, da plataforma, com `tenant_id` nulo (invariante no model: super_admin ⇔ sem tenant). Ver "Administração em dois níveis".
- **Todo dado de negócio** tem `tenant_id` (FK `constrained()->restrictOnDelete()`, com índices compostos começando por `tenant_id`) e o model usa o trait `App\Tenancy\BelongsToTenant`, que:
  - aplica o escopo global `TenantScope` (filtra pelo tenant atual);
  - **falha fechado**: sem tenant no contexto, a consulta lança `TenantNotResolvedException`, nunca devolve "tudo";
  - preenche `tenant_id` na criação e impede criar para outro tenant ou mover registro entre tenants (`CrossTenantViolationException`).
- O tenant atual vive em `App\Tenancy\TenantContext` (singleton *scoped*, reiniciado a cada request/job).
  - HTTP: rotas de tenant ficam no grupo `['auth:sanctum', 'tenant']`. O middleware `tenant` roda antes do route-model binding.
  - Jobs, comandos e seeders: `app(TenantContext::class)->runAs($tenant, fn () => ...)`.
- Bypass só explícito e para tarefa de plataforma: `Model::withoutGlobalScope(TenantScope::class)`. Nunca usar `DB::table()` em tabela de negócio.
- `User` **não** tem escopo global (a autenticação precisa achá-lo antes de saber o tenant). Em código de tenant, listar usuários via `$tenant->users()`; usuário de outro tenant numa rota de usuários = 404 (resolvido por `$tenant->users()->findOrFail()`).
- O middleware `tenant` também corta usuário desativado (sessão encerrada na web, 401 na API) e manda o super_admin (sem tenant) ao módulo ADM (GET na web) ou devolve 403.
- Guardrails automáticos: `TenancyGuardrailsTest` falha se surgir tabela sem `tenant_id` fora da lista de exceções; `ArchTest` falha se um model em `App\Models` não usar `BelongsToTenant` (exceções: `Tenant`, `User`, `TaxParameter`, `MunicipalParameter`, `Municipality`, `ParameterRevision`). Adicionar exceção é decisão de revisão, não de conveniência.
- Exceções aprovadas (dado global de referência, sem `tenant_id`, sem escopo de tenant):
  - `parametros_tributarios` (`TaxParameter`): alíquotas e redutores por vigência e cenário, iguais para todos;
  - `parametros_municipais` (`MunicipalParameter`): regras do município por código IBGE (base do ISS com/sem IBS/CBS). A regra é do município, não do órgão que analisa o contrato; vários tenants do mesmo município leem a mesma linha. Aprovada em revisão em 11/12/2026.
  - `municipalities` (`Municipality`): lista de municípios do IBGE (código, nome, UF), dado público de referência. Aprovada em revisão em 11/12/2026.
  - `parameter_revisions` (`ParameterRevision`): histórico das duas tabelas globais acima (quem, quando, valor anterior e novo). Global como elas. Aprovada em revisão em 11/12/2026.

## Parâmetros tributários

- Tabela `parametros_tributarios` (model `TaxParameter`): vigência início/fim, alíquota CBS, alíquota IBS, redutor de compras governamentais, fator de transição do ISS/ICMS (`iss_icms_factor`: 100 até 2028; 90/80/70/60 de 2029 a 2032), status normativo e fonte normativa, por **cenário** (`principal` | `alternativo`).
- **Nenhuma alíquota ou redutor fixo no código.** O motor sempre busca `TaxParameter::findEffective($data, $cenario)`.
- Não há sobreposição de vigência dentro do mesmo cenário (validado no model).
- Dado global de referência, compartilhado por todos os tenants (sem `tenant_id`).
- Todo resultado de cálculo deve registrar o parâmetro usado (id, cenário, status normativo) e o relatório deve sinalizar valores não vigentes (`pendente_promulgacao`, `estimativa`).
- Carga inicial (`TaxParameterSeeder`, idempotente):
  - **principal, 2027**: CBS 10,4% + IBS 0,1%; redutor 39,7% — PRS 76/2026, aprovado pelo Senado em 09/12/2026, pendente de promulgação;
  - **alternativo, 2027**: valores do TCU (Acórdão 3.290/2026-TCU-Plenário) — CBS 11,2% + IBS 0,1% (11,3% de referência somada, como os 10,5% do Senado); redutor 44,2%.
- No CLI, `senado` = `principal` e `tcu` = `alternativo` (apelidos válidos para os dados de 2027).
- Parâmetros legais que não são IBS/CBS (PIS/Cofins atuais, margem de neutralidade, data de publicação da LC 214/2025, premissas do Acórdão 3.290/2026 — K e ICMS dos materiais —, etapas da jornada) ficam em `config/equilibra.php`, com a fonte.
- Regras por município (base do ISS com/sem IBS/CBS) ficam em `parametros_municipais` (model `MunicipalParameter`, global, por código IBGE).

## Motor de cálculo

Domínio puro em `app/Domain` (sem HTTP, sem Eloquent, sem helpers do framework — garantido pelo `ArchTest`). Parâmetros entram como DTOs (`TaxParameter::toTaxRates()`); a fronteira com o banco é `App\Services\ImpactSimulator`. Simulação no terminal: `php artisan equilibra:simular --help`.

### Reequilíbrio tributário (`App\Domain\Rebalancing`)

Método do **Acórdão 3.290/2026-TCU-Plenário, Apêndice B (Tabela B.1)**: preço = K × custos diretos + tributos. O reequilíbrio preserva K × custos diretos (líquidos de créditos) antes (2026) e depois (ano de referência, 2027–2033). Premissas padrão em `config/equilibra.php` (sobrescrevíveis por simulação): K = 1,15; ICMS embutido nos materiais em 2026 = 18%.

| Símbolo | Significado |
|---|---|
| `V` | valor-base do contrato (preço de 2026) |
| `C` | custos diretos implícitos no preço |
| `K` | 1 + custos indiretos + lucro, sobre os custos diretos |
| `μ` | % dos **custos diretos** em materiais/insumos com crédito (não % do preço) |
| `i` | ICMS embutido nos materiais em 2026 |
| `k` | PIS + Cofins: cumulativo 3,65% (lucro presumido, ou lucro real com receita do art. 10 da Lei 10.833/2003); não cumulativo 9,25% (lucro real) |
| `s`, `b` | alíquota do ISS e % do preço que forma a base do ISS |
| `f` | fator de transição do ISS no ano (`iss_icms_factor`) |
| `t` | CBS + IBS nominal do ano |
| `tₑ` | alíquota nas compras governamentais = `t × (1 − redutor)` |
| `ΔL` | acréscimo de mão de obra pela jornada, como parcela do preço de 2026 (0 sem mão de obra) |

```
Antes (2026), por unidade de custo direto:
  c₂₆ = não cumulativo ? k·(1 − i)·μ : 0              crédito de PIS/Cofins nos materiais sem ICMS
  V·(1 − s·b)·(1 − k) = (K − c₂₆)·C                    ISS sobre o preço; PIS/Cofins sobre o preço sem ISS
  → C = V·(1 − s·b)(1 − k) ÷ (K − c₂₆)
  Carga antes = s·b·V + k·(1 − s·b)·V − c₂₆·C

Depois (ano de referência):
  cr  = (1 − i)·μ·t ÷ (1 + t)                          material mantém o preço; o PIS/Cofins embutido dá lugar
                                                       ao IBS/CBS, creditável sobre o valor sem ICMS
  A₁  = C·(K − cr)                                     valor sem IBS/CBS e sem ISS
  ISS com IBS/CBS na base:  V₁ = A₁·(1 + tₑ) ÷ (1 − s·f·b)
  ISS sem IBS/CBS na base:  V₁ = A₁·(1 + tₑ·(1 − s·f·b)) ÷ (1 − s·f·b)
  Carga depois = A₁·tₑ − cr·C + ISS₁
  Variação     = V₁ ÷ V − 1                            repasse integral (art. 374, §1º)

Jornada combinada: V₁' = V₁ + ΔL·(1 − s·b)(1 − k)·g, com g = V₁ ÷ A₁ (o custo extra recebe K, IBS/CBS e ISS)
Ponto de virada:   μ* = K·(1 − g·D₀) ÷ (β − g·D₀·α), D₀ = (1 − s·b)(1 − k), α = (1 − i)·t ÷ (1 + t), β = k·(1 − i)·[não cumulativo]
```

- **Base do ISS por município**: tabela global `parametros_municipais` (código IBGE, `iss_includes_ibs_cbs` padrão `true`, `iss_rule_confirmed`). Sem regra cadastrada, vale "ISS com IBS/CBS na base" (coluna padrão da Tabela B.1). Enquanto não confirmada, alerta `iss_base_unconfirmed` com a variação na premissa oposta. Nunca supor IBS/CBS fora da base do ISS sem a regra do município.
- **Sentido** (só da variação tributária, arredondada a 4 casas): `> +margem` → `pedido_da_contratada` (art. 376); `< −margem` → `reducao_de_oficio` (art. 375); senão `neutro`. Margem padrão 0,10 p.p. (`EQUILIBRA_NEUTRAL_MARGIN`), sobrescrevível por simulação. A parte da jornada não usa os arts. 375/376: segue repactuação (Lei 14.133/2021).
- **Premissas**: 2026 sem efeito da CBS/IBS de teste; IRPJ/CSLL fora; ICMS do próprio contrato não modelado; a parcela de IBS/CBS destinada ao próprio ente não é abatida; mão de obra não gera crédito.
- **Não calcula (alerta `impeditivo`)**: regime não informado; Simples Nacional/MEI, com ou sem opção pelo regime regular (híbrido) — falta a parcela de PIS/Cofins e ISS do DAS.
- **Calcula com alerta**: proposta posterior a 16/01/2025 (`applicable = false`, valores só de referência); data da proposta ausente; estoques anteriores à reforma (crédito superestimado); parâmetro não vigente; regra do ISS não confirmada; créditos maiores que o débito; matriz de risco com o risco tributário na contratada (informativo: aplica-se mesmo assim, art. 374, §2º); lucro real com receita cumulativa (usa 3,65%).
- **Arredondamento**: bcmath com 12 casas no meio do caminho; ao final, dinheiro em 2 casas e percentuais em 4, meio para cima (afastando do zero), sem "−0,00".

### Jornada — fim da escala 6x1 (`App\Domain\Workweek`)

A cobertura do posto é mantida e não há redução salarial; com limite legal menor, cobrir as mesmas horas exige mão de obra proporcionalmente maior.

```
nova jornada = mín(jornada da CCT, limite legal na data)    44h → 42h em 16/12/2026; 42h → 40h em 16/12/2027
fator        = jornada da CCT ÷ nova jornada                 44/42 = 1,047619 (+4,7619%); 44/40 = +10%; 42/40 = +5%
novo divisor = divisor da CCT × nova jornada ÷ jornada da CCT    220 → 210 → 200
ΔL           = parcela do preço em mão de obra × (fator − 1)   no regime atual: 75% × 4,7619% = +3,5714%
```

Combinação: `ΔL` entra no regime novo pela fórmula acima (recebe K, IBS/CBS e ISS); o resultado traz a variação tributária, a da jornada (no regime atual e no novo) e a combinada.

**Empregado na execução** (`contracts.has_employee`: `true` | `false` | nulo = não informado; `App\Domain\Workweek\EmployeeRequirement`, puro): o limite de jornada protege empregados. Para contratada **MEI ou Simples Nacional**, a jornada só é calculada com `has_employee = true` (MEI: cálculo para 1 empregado, o máximo do MEI, LC 123/2006, art. 18-C, dito na nota da seção). Com `false` ou não informado: "Jornada não se aplica sem empregado", sem etapas, sem linha combinada (`analyses.inputs.workweek_not_applicable`), e a recomendação pede a comprovação (eSocial/CAGED) nos documentos e no checklist; não informado também entra em `missing_for_analysis`. Demais regimes (e regime não informado): cálculo normal, o campo não decide a jornada; mas "não" num contrato `servico_dedicacao_exclusiva` gera o alerta `has_employee_incoherent` (atenção: "Dado incoerente com dedicação exclusiva de mão de obra: confira."), na conferência do rascunho (`DraftChecks`), na seção 6x1 do relatório (`workweek.alerts`) e nas notas da recomendação. O texto da repactuação e a planilha pedida citam só as etapas que caem na vigência ("para a etapa de 42h" quando a de 40h começa depois do fim).

### Valores de referência

Compilado (Acórdão 3.290/2026, Tabela B.1; R$ 1.000.000, ISS 5% com IBS/CBS na base, K 1,15, ICMS 18%) × motor com os parâmetros do seed, em `tests/Feature/Rebalancing/ReferenceValuesTest.php` (tolerância 0,02 p.p.). Todos batem; nenhum teste pulado. Se surgir divergência, o motor **não** é ajustado para bater: o caso entra em `KNOWN_DIVERGENCES` (fica `skipped` com esperado × obtido) e é documentado aqui até a decisão.

| Caso | Esperado | Senado | TCU |
|---|---|---|---|
| Cumulativo, 0% materiais | +2,45% / +2,43% | +2,4504% | +2,4253% |
| Cumulativo, 10% materiais | +1,76% / +1,6838% | +1,7562% | +1,6838% |
| Cumulativo, 100% materiais | −4,49% / −4,99% | −4,4912% | −4,9897% |
| Não cumulativo, 0% materiais | −3,50% / −3,53% | −3,5042% | −3,5278% |
| Não cumulativo, 10% materiais | −3,52% / −3,59% | −3,5216% | −3,5904% |
| Ponto de virada, ISS com | 35,3% / 32,7% | 35,3005% | 32,7078% |
| Ponto de virada, ISS sem | 31,0% / 28,7% | 30,9986% | 28,6962% |
| 6x1, etapa de 42h | +4,76% | +4,7619% | |
| Limpeza (lucro real, 10% materiais, 75% mão de obra): só jornada | +3,57% | +3,5714% | |
| Limpeza: combinado | −0,08% (−R$ 760) | −0,0754% (−R$ 753,56) | |

Na limpeza, o motor adota a conta do regime novo (o custo extra de mão de obra recebe K, IBS/CBS e ISS, sem crédito). O −R$ 760 do compilado é a conta multiplicativa (1 + tributária) × (1 + jornada) − 1 = −R$ 759,80, uma aproximação que aplica à mão de obra o efeito dos créditos dos materiais; a memória de cálculo mostra esse valor só para comparação.

## Extração por IA (upload → rascunho → conferência → análise)

Fluxo: `POST /api/contract-documents` (PDF, texto ou digitalizado) → job `ExtractContractDocument` na fila (driver `database`) → triagem (sem tipo informado) → extrator (Batch API na fila) → contrato em **rascunho** com um `extracted_fields` por campo → o usuário confere/corrige cada campo → `POST /contracts/{id}/review` grava os valores no contrato, marca **conferido** e roda `ContractAnalyzer` (reequilíbrio por cenário e ano com parâmetros + 6x1 se houver mão de obra), salvando em `analyses`.

- **Domínio** (`app/Domain/Extraction`, puro): interface `ContractExtractor`; `FieldCatalog` (35 campos, com instruções em português — é a fonte do prompt, do schema e da conferência; inclui a composição do BDI: `bdi_rate`, `pis_rate`, `cofins_rate`, `pis_cofins_rate` — só quando PIS e Cofins vêm numa linha única —, `cprb_rate`, `irpj_csll_rate`, `profit_rate`, `overhead_rate`); `DocumentGuidance` (o que procurar em cada tipo de documento); `FieldConsolidator` (qual documento vale para cada campo); `FieldNormalizer` (notação brasileira → forma canônica: dinheiro `"1500000.00"`, percentual 4 casas, data `Y-m-d`, CNPJ normalizado, booleano `true|false`, enums pelo valor).
- **`ClaudeContractExtractor`** (SDK oficial `anthropic-ai/sdk`): PDF direto como bloco `document` (base64, sem OCR à parte); saída estruturada por `output_config.format` (JSON schema: lista de itens campo/encontrado/valor/confiança/trecho/página/motivo); instruções do sistema com `cache_control` (prefixo estável: nada de data/hora ou id no prompt); `fallbacks: "default"` (beta `server-side-fallback-2026-07-01`) para recusas dos classificadores. Pensamento adaptativo padrão do modelo; `effort` configurável.
- **Tipo do documento** (`contrato`, `aditivo`, `planilha_custos`, `bdi`, `proposta`, `edital`, `extrato`): informado no envio (`type` opcional; no CLI, `--tipo`) ou identificado pela IA (`document_type` + `document_type_reason` na saída estruturada). Gravado em `contract_documents.type` com `type_source` (`usuario` | `ia`) e sempre em `detected_type`; a API expõe `type_mismatch` quando o informado e o identificado diferem. O prompt se adapta ao tipo **na mensagem do usuário** (`DocumentGuidance`), nunca nas instruções do sistema, que ficam idênticas para manter o cache.
- **Triagem** (`DocumentTriage` → `ClaudeDocumentTriage`, `claude-haiku-5-5`, effort `low`, sem fallback — o Haiku não tem): antes da extração, só quando o tipo não foi informado. `DocumentScreener` decide o que mandar: até 5 MB (`EQUILIBRA_TRIAGE_MAX_TEXT_MB`) com texto na 1ª página → só esse texto (início + fim, onde fica o carimbo das pranchas, e o nome do arquivo); 1ª página sem texto (digitalizado) → o PDF; acima de 5 MB → sem triagem, extraído direto (arquivo grande costuma ser o edital ou o contrato); falha na triagem → extraído direto, com o motivo em `triage_reason`. Categorias em `TriageCategory`: os 7 tipos de documento + `projeto_engenharia`, `memorial`, `parecer`, `aviso_sessao`, `relatorio_equilibra` (relatório gerado pelo próprio sistema) e `nao_contratacao` (documento que não é do processo de contratação) (**pulados**: status `pulado_triagem`, guardados sem extração) e `outro` (extraído). O relatório do Equilibra.gov é reconhecido **sem IA**, antes da triagem e mesmo com ela desligada (`DocumentScreener::isEquilibraReport`): pelo `Creator` do PDF (`PdfRenderer::CREATOR` = `Equilibra.gov`, gravado pelo dompdf em UTF-16) ou, até 5 MB, pelo cabeçalho "Equilibra.gov · Relatório" na 1ª página (relatórios antigos); método `reconhecido_sem_ia`, custo zero. O tipo da triagem vai à extração como indicação ("Tipo indicado pela triagem da 1ª página"). Forçar: `force=1` no envio, `POST /contract-documents/{id}/extract` (pulado ou falho; reaproveita a triagem gravada) ou `--todos` no CLI. Custo e categoria gravados em `contract_documents.triage_*`.
- **Batch API** (`ExtractionBatch`, fila apenas; `EQUILIBRA_EXTRACTION_BATCH`, padrão ligado): a extração vai como lote de um pedido (`custom_id` = `doc_{id}`), status `em_lote`; `CollectExtractionBatch` consulta com espera crescente (60 s, dobrando até 15 min) e grava o rascunho quando termina; desiste após 26 h (o lote expira em 24 h). O lote **não aceita `fallbacks`**: recusa no lote → nova tentativa direta, com fallback (cobrada a preço cheio). Custo estimado com o desconto do lote (`batch_discount` 0,50). O comando interativo sempre chama a API direto.
- **Acentuação quebrada** (`TextRepair`, puro): trechos, motivos e valores copiados do PDF passam por reparo de codificação palavra a palavra — Windows-1252 lido como Mac Roman ("licitaÁ„o" → "licitação", "CONCORR NCIA" → "CONCORRÊNCIA") e UTF-8 lido como Windows-1252 ("Ã§" → "ç") —, só quando a forma reparada parece mais português (palavra correta nunca muda); UTF-8 inválido removido, NFC.
- **Nunca inventar**: campo não encontrado = `null` com motivo; valor fora do formato do campo = `null` com o texto original em `ai_raw_value`; valor sem trecho literal ou página = confiança rebaixada para `baixa`. O conteúdo do PDF é tratado como dado (proteção contra instruções embutidas). `contractor_tax_regime` nunca é presumido; código IBGE só se escrito no documento.
- **Tabelas** (todas com `tenant_id`, nomes em inglês pela convenção): `contracts` (ganhou `status` `rascunho|conferido` e os campos da análise; colunas obrigatórias viraram nulas, e o model exige-as só quando conferido), `contract_documents` (arquivo em `tenants/{id}/contract-documents/{uuid}.pdf` no disco privado; `unique(tenant_id, sha256)`; tokens e modelo da extração), `extracted_fields` (valor atual + resposta original da IA: valor, confiança, trecho, página, motivo; quem conferiu e quando), `extracted_field_revisions` (auditoria: quem, valor anterior, valor novo), `analyses` (uma linha por cenário × ano, agrupadas por `run_uuid`; entradas, faltas e o resultado completo com a memória de cálculo).
- **Regras**: duplicata = mesmo SHA-256 no mesmo tenant (`409` com `existing_document_id`; em outro tenant é aceito, sem revelar nada). Documento enviado a contrato já conferido é guardado, mas não extraído (`nao_aplicavel`). Vários documentos do mesmo rascunho são **consolidados** (`FieldConsolidator`): para cada campo vale o documento mais adequado — identificação: contrato > extrato > aditivo > proposta > edital > planilha/BDI; valores e fim da vigência: aditivo primeiro; alíquotas, BDI, materiais, mão de obra, jornada e regime: BDI > planilha de custos > proposta > contrato; data da proposta: proposta primeiro —, depois a maior confiança, depois o documento mais recente; valor encontrado sempre vence ausência. Campo conferido ou alterado pelo usuário nunca muda; troca de valor gera revisão com o documento de origem. Campo que nenhum documento traz tem como motivo a **lista dos documentos lidos** ("Não encontrado em nenhum dos N documentos lidos: …"), não o motivo de um só; valor ilegível (com `ai_raw_value`) mantém a própria explicação. Rascunho não se altera por `PATCH /contracts/{id}`; campos conferidos ficam travados depois do `review`. Conferir exige todos os campos revisados e número, objeto, categoria, contratada, CNPJ, valor global e início da vigência. Fornecedor: achado pelo CNPJ no tenant ou criado; o regime confirmado é gravado nele.
- **Análise**: base = **saldo executado a partir de 01/01/2027** (início da CBS), pelo `BalanceEstimator` (ver Relatório). Sem `materials_share` ou `iss_rate`, a linha fica `calculable = false` com o que falta; sem regime, o motor dá o alerta impeditivo. 6x1 só com `labor_share` > 0 e jornada da CCT (sem jornada, a parte tributária roda e a 6x1 é apontada como faltante); divisor ausente = jornada × 5, registrado em `missing`. Custo de mão de obra = base × `labor_share`. Novas rodadas em `POST /contracts/{id}/analyses` (append-only).
- **Config/.env**: `ANTHROPIC_API_KEY` (ou perfil do `ant auth login`, lido pelo SDK), `EQUILIBRA_EXTRACTION_MODEL` (padrão `claude-sonnet-5-5`), `EQUILIBRA_EXTRACTION_EFFORT`, `EQUILIBRA_EXTRACTION_MAX_TOKENS`; tabela de preços em `config/equilibra.php` (`extraction.pricing`, `triage.pricing`) para o custo estimado gravado por documento (US$, meio para cima: 4 casas na extração, 6 na triagem). Triagem: `EQUILIBRA_TRIAGE` (padrão ligado), `EQUILIBRA_TRIAGE_MODEL` (padrão `claude-haiku-5-5`), `EQUILIBRA_TRIAGE_EFFORT`, `EQUILIBRA_TRIAGE_MAX_TEXT_MB`. Lote: `EQUILIBRA_EXTRACTION_BATCH`, `EQUILIBRA_BATCH_POLL_SECONDS`. Estimativa: `EQUILIBRA_ESTIMATED_OUTPUT_TOKENS` (8.000).
- **CLI**: `php artisan equilibra:extrair {arquivos*} [--tipo=] [--todos] [--estimar] [--json] [--salvar --tenant= [--usuario=]]` aceita arquivos e/ou pastas (todos os PDFs, em ordem natural), faz a triagem (sem `--tipo`) e lista os pulados, chama a API de verdade (direto, nunca em lote), consolida tudo num único rascunho — inclusive o **regime pela mesma prioridade do rascunho** (`DraftRegime`: Receita, se houver CNPJ, > BDI > ECF > IA) e os alertas — e imprime campo/valor/confiança/origem/página/trecho e o custo somado (extração + triagem). `--estimar` só faz a triagem e conta os tokens (endpoint gratuito `count_tokens`), com o custo direto e em lote, sem e com triagem. Sem `--salvar` não grava nada; com `--salvar`, cria o rascunho no tenant pelas mesmas regras da API (duplicatas conferidas antes de gastar tokens) e roda o enriquecimento.
- **Testes**: nunca chamam a API. Fluxo com `Tests\Support\FakeContractExtractor` (responde o caso de referência da limpeza), `FakeDocumentTriage` (categoria pelo nome do arquivo), `FakeExtractionBatch` e `FakeTokenCounter`; `PdfFactory` gera PDFs mínimos com e sem texto; o `phpunit.xml` desliga triagem e lote (os testes que os usam ligam); o extrator real é testado com transporte HTTP simulado (Guzzle `MockHandler`), conferindo o corpo enviado. A suíte define `memory_limit = 512M` no `phpunit.xml` (o ArchTest carrega todas as classes e o SDK é grande).

## Enriquecimento automático (sem IA)

Roda no job logo depois da extração (`ContractEnricher`, etapas `cnpj` → `regime` → `ibge`), de novo quando o usuário altera CNPJ, regime, alíquotas de PIS/Cofins do BDI, município ou UF de um rascunho, e sob demanda em `POST /api/contracts/{id}/enrich` (`?fresh=1` ignora o cache). **Falha nunca quebra o fluxo**: vira alerta no rascunho, e o contrato segue para conferência.

- **CNPJ → Receita Federal via BrasilAPI** (`BrasilApiCompanyRegistry`, interface `App\Domain\Enrichment\CompanyRegistry`): `GET https://brasilapi.com.br/api/cnpj/v1/{cnpj}`, timeout 5 s (conexão 3 s), sem novas tentativas, `User-Agent: Equilibra.gov` (nenhum dado do usuário). Respostas boas ficam 30 dias em cache **com a data da consulta original**; falhas não entram no cache. `404`/`400` = CNPJ não encontrado; timeout, `429`, `5xx` ou resposta estranha = indisponível.
- **Regime — ordem de prioridade** (`RegimeResolver`, puro): **usuário > Receita (Simples/MEI) > BDI do contrato > ECF > IA**. Sempre sujeito à conferência.
  - **Receita** (`RegimeFromRegistry`): `opcao_pelo_mei = true` → `mei`; `opcao_pelo_simples = true` → `simples_nacional`; origem `receita`, confiança alta, detalhe "… desde dd/mm/aaaa, segundo a Receita Federal via BrasilAPI (consulta em dd/mm/aaaa)". `false` → a Receita **não distingue lucro presumido de lucro real**: alerta `regime_choice_required`, e nenhuma fonte abaixo pode propor Simples/MEI (se a IA leu Simples e nada mais indica o regime, o campo é esvaziado). Opção ausente ou nula (a BrasilAPI omite em empresas grandes) = não informado, alerta `simples_option_unknown`.
  - **BDI** (`BdiRegime`): PIS + Cofins (separados ou na linha única) = 3,65% → cumulativo → `lucro_presumido` (ou lucro real com receita do art. 10 da Lei 10.833/2003, dito no detalhe); = 9,25% → não cumulativo → `lucro_real`. Origem `bdi` ("sugerido pelo BDI"), confiança média. **Entre 3,65% e 9,25% (exclusive) é ambíguo**: sem sugestão, alerta `bdi_pis_cofins_ambiguous` ("possível lucro real com receitas no regime cumulativo, art. 10 da Lei 10.833/2003"). Zero, abaixo de 3,65% (possível parcela do DAS) ou acima de 9,25% → sem sugestão, alerta informativo (`bdi_pis_cofins_zero`, `bdi_pis_cofins_unclear`; só um dos dois: `bdi_pis_cofins_incomplete`).
  - **ECF** (`RegimeResolver::fromEcf`): forma de tributação do ano mais recente em `regime_tributario` (LUCRO PRESUMIDO / LUCRO REAL; outras formas são ignoradas). Origem `receita_ecf`, confiança **baixa**, detalhe com o ano-calendário e a data da consulta. BDI e ECF divergentes → alerta `bdi_ecf_diverge` (vale o BDI).
  - **IA**: o que o documento diz, com a confiança da extração.
  - Usuário: valor conferido ou alterado nunca é trocado; divergência da Receita → `regime_diverges_from_registry` (atenção), de outra fonte → `regime_diverges_from_sources` (informativo).
  - Receita indisponível numa nova consulta: mantém os dados da última consulta boa do mesmo CNPJ (o regime não perde a base).
- **Confiança por origem** (`extracted_fields.confidence`, também em cada revisão): IA = a da extração; Receita e IBGE = alta; BDI = média; ECF = baixa; usuário = sem confiança (é o valor conferido).
- Outros alertas: CNPJ não ativo (`cnpj_not_active`), razão social diferente da do documento (`legal_name_differs`), regime da IA substituído (`regime_ai_overridden`), opção pelo Simples/MEI posterior à data da proposta (`regime_changed_after_proposal`), CNPJ não encontrado, Receita indisponível, falha inesperada. A razão social da Receita preenche `contractor_name` quando o documento não a traz.
- **Município → código IBGE**: tabela global `municipalities` (`Municipality`; 5.571 municípios da API de localidades do IBGE, em `database/data/municipios_ibge.csv`, seed `MunicipalitySeeder`, idempotente). Busca por nome sem acento, caixa, apóstrofo ou hífen (`App\Support\PlaceName`) e pela UF. Um resultado → preenche o código (origem `ibge`) e, se faltar, a UF. Nenhum ou vários (só acontece sem UF: nome é único dentro da UF) → fica para o usuário, com alerta e os candidatos. Código lido no documento nunca é sobrescrito; se não bater com o município, alerta `ibge_code_differs`.
- **Regras de escrita**: campo conferido nunca muda (divergência vira alerta); valor preenchido automaticamente acompanha sua entrada (é retirado se a nova consulta não o sustenta); cada mudança grava uma revisão com a origem.
- **Origem de cada campo** (`FieldSource`: `ia` | `receita` | `receita_ecf` | `bdi` | `ibge` | `usuario`): em `extracted_fields.source`/`source_detail` (valor atual) e em cada `extracted_field_revisions` (a auditoria começa com a leitura da IA, `user_id` nulo nas origens automáticas). `corrected` = o usuário mudou o valor em relação ao último valor automático.
- Resultado em `contracts.enrichment` (`cnpj`, `regime` — escolhido e candidatos de cada fonte — e `ibge`: status, dados, alertas), exposto em `ContractResource.enrichment` e em `GET /contracts/{id}/fields` (`meta.alerts`, `meta.enrichment`).
- **CLI**: `php artisan equilibra:cnpj {cnpj} [--sem-cache] [--json]` consulta de verdade (usa o mesmo cache) e mostra o regime que seria adotado (Receita, ou o pré-preenchimento pela ECF; num contrato, o BDI vem antes da ECF).
- **Testes**: `Http::preventStrayRequests()` no `TestCase` — nenhum teste sai para a rede. `Tests\Support\BrasilApiFake` responde com dados fictícios no formato real da BrasilAPI.

## Relatório (sem IA)

Gerado sempre da **última análise** do contrato (mesmo `run_uuid`); nada é recalculado na hora, exceto as duas etapas da jornada (42h e 40h), que saem do `WorkweekSimulator` com os dados do contrato. Nunca consulta serviço externo.

- **Base do reequilíbrio = saldo executado a partir de 01/01/2027, nunca o valor global** (`App\Domain\Balance\BalanceEstimator`, puro; enum `BalanceMethod`). Ordem: (1) vigência termina antes da data → R$ 0,00 (`encerrado_antes_da_cbs`; a análise calcula os percentuais sobre o valor global só como referência, e a recomendação é **sem efeito**, antes de qualquer outra regra, inclusive MEI); (2) saldo a executar informado, **com a data de referência** (`balance_reference_date`, exigida pela API quando há saldo; campo também extraído) → na própria data, usado como está (`saldo_informado`); em data anterior a 01/01/2027, desconta a execução estimada até 31/12/2026 (valor mensal × meses, mostrando a conta); em data posterior, soma a execução entre as datas (`saldo_informado_ajustado`); sem valor mensal, ajuste pelos dias; sem a data, o saldo é tomado em 01/01/2027 com alerta pedindo a data; (3) valor mensal × meses de 01/2027 até o fim da vigência, mês parcial pelos dias (`estimado_valor_mensal`, "saldo estimado", com a conta); (4) sem valor mensal → valor global × (dias a partir de 2027 ÷ dias totais), **com alerta** (`estimado_proporcional`); (5) sem fim da vigência → valor global, com alerta. A análise grava a estimativa em `analyses.inputs.balance` (valor, método, conta, alerta); o relatório a expõe em `base`. A prioridade (R$ 500 mil) usa esse saldo. Na jornada, cada etapa incide sobre o saldo a partir da **própria data de início** (42h: desde 16/12/2026, incluindo 16 a 31/12/2026; 40h: desde 16/12/2027; etapa sem saldo = "não se aplica"); o corte em 01/01/2027 vale só para a parte tributária. Quando há conta combinada e a etapa começa antes de 01/01/2027, o relatório explica os dois valores (`workweek.tax_base_reconciliation`: acréscimo sobre o saldo da etapa × sobre a base tributária, e a diferença, que é a mão de obra de 16 a 31/12/2026). Contrato encerrado antes da CBS mas vigente numa etapa (ex.: até 31/12/2026) continua com a repactuação da jornada.
- **Ordem do relatório (PDF)**: capa e resumo (com a base e a conta) → 1. Recomendação e rito (e documentos a pedir) → 2. Próximos passos (checklist com datas, `recommendation.next_steps`: `action`, `due` Y-m-d ou nulo, `when`) → 3. Impacto (Senado; TCU numa linha de comparação; cenário não calculado = quadro com o motivo, sem tabela vazia) → 4. 6x1 → 5. Dados conferidos (só campos preenchidos e os que faltam para a análise — `missing_for_analysis`; BDI vazio não aparece) → Anexos (A: memória Senado; B: memória TCU, com os alertas do TCU; C: premissas e fontes) → aviso → **Responsável pela análise** (nome, cargo, data e assinatura em branco; `responsible` no JSON). Nome do órgão sem parêntese duplicado (tipo do órgão separado por "·").
- **Datas do checklist** (cada item com `nature`: `legal`, `contrato`, `recomendado` ou `sem_data`, e `nature_label`): legais — 01/01/2027 (efeitos da redução), 16/12/2026 e 16/12/2027 (etapas, se o contrato estiver vigente), 16/10/2027 (aditivo), pedido durante a vigência (art. 376, II); do contrato — fim da vigência; **recomendado, não é prazo legal** — 31/12/2026 para requisitar documentos e instruir o processo (rotulado "(recomendado)" e explicado na legenda do PDF); sem data legal, a regra ("prazo fixado pelo órgão", "até 90 dias do protocolo", "na publicação"). Itens da jornada em ordem cronológica.

- **Contrato**: `GET /api/contracts/{id}/report` (`?format=json|pdf`, ou `Accept: application/pdf`); sem análise → `409`. `ContractReportBuilder` monta as seções: (a) cabeçalho — órgão, contrato, contratada e situação na Receita (do enriquecimento; "não consultada" em contrato cadastrado pela API); (b) resumo em 3 linhas — quem age, percentual e R$ sobre a base (saldo a executar ou valor global; Senado e TCU), prazo; (c) dados conferidos com a origem de cada campo (`extracted_fields`: IA + página, Receita, BDI, IBGE, usuário; contrato sem extração = "Usuário — Cadastro do contrato"); (d) reforma tributária com os cenários lado a lado, alertas e memória de cálculo; (e) 6x1 — etapas 42h e 40h e prazo do aditivo; (f) recomendação — rito e documentos a pedir; (g) premissas e fontes; (h) aviso de que não substitui a análise jurídica. Views Blade em `resources/views/reports`.
- **Recomendação** (`App\Domain\Report\RecommendationEngine`, puro, determinístico). Ordem das regras: sem análise → **MEI** (sem efeito: DAS-MEI fixo, LC 123/2006, art. 18-A; LC 214, art. 41, § 2º; alerta se houver mão de obra, cessão de mão de obra vedada ao MEI salvo LC 123, art. 18-B) → **Simples Nacional** (faltam dados: composição do DAS; opção pelo regime regular, LC 214, art. 41, § 3º) → nenhum cenário calculável (faltam dados, com o que falta e os documentos que o trazem) → **proposta posterior a 16/01/2025** (sem efeito: fora do Capítulo IV, art. 373, § 1º; valores só de referência; eventual revisão pela Lei 14.133, art. 134) → **contrato que termina antes de 2027** (sem efeito; refazer se prorrogado) → sentido da variação do cenário principal (o alternativo só se o principal não calcula; divergência entre cenários vira nota): redução → **reduzir de ofício** (art. 375: manifestação da contratada assegurada, a LC não fixa prazo); aumento → **aguardar pedido** (art. 376: durante a vigência e antes de prorrogação, II; instruído com cálculo, IV; procedimento específico e prioritário; decisão em 90 dias do protocolo, prorrogável uma vez, suspenso enquanto a contratada não atende, § 1º; ajuste provisório a critério da Administração, §§ 4º e 5º; preferência pela alteração da remuneração, § 2º); neutro → sem efeito. Lucro presumido: a explicação compara materiais com o ponto de virada. **Prioridade** (Acórdão 3.290/2026): base abaixo de R$ 500 mil = prioridade baixa, comparando o impacto com o custo de instrução de R$ 13.910,40 (a revisão de ofício continua devida); a partir de R$ 500 mil = prioritário. **Mão de obra**: soma a repactuação (Lei 14.133, art. 135) por aditivo até 16/10/2027 (EC 141/2026, art. 9º) e os documentos da CCT. Rito conferido com o texto compilado da LC 214/2025 no Planalto (arts. 373–377, sem alterações).
- **Carteira do órgão**: `GET /api/reports/portfolio` (`json|pdf`): todos os contratos do tenant (rascunhos e não analisados em "faltam dados") em 4 grupos (`ReportCategory`: `reduzir_de_oficio`, `aguardar_pedido`, `sem_efeito`, `faltam_dados`), cada um ordenado pelo impacto em R$ (valor absoluto, maior primeiro), com totais. Só os dois primeiros grupos têm `impact_amount`; nos demais, o percentual calculado vai em `reference_percent`.
- **Enums**: `RebalancingActor` (`orgao_de_oficio`, `contratada_pede`, `ninguem`, `a_definir`), `ReportCategory`. `TaxScenario::sourceLabel()` = Senado/TCU.
- **Parâmetros** em `config/equilibra.php` (`report`): limite de saldo, custo de instrução (`instruction_hours` × `instruction_hourly_cost` = 80 h × R$ 173,88 = R$ 13.910,40, testado em `ReportConfigTest`), início da reforma, 90 dias, prazo e fonte do aditivo da jornada. Fontes **conferidas em 11/12/2026** (`*_verified_on`, exibido nas premissas do relatório): Acórdão 3.290/2026-TCU-Plenário (R$ 500 mil; 80 h × R$ 173,88) e EC 141/2026, art. 9º (aditivo até 16/10/2027). Mudou a fonte → atualiza o valor e a data de conferência juntos.
- **CLI**: `php artisan equilibra:relatorio {contrato} [--pdf=arquivo.pdf] [--json] [--analisar]` (tarefa de plataforma: acha o contrato em qualquer tenant e roda como ele). Exemplos em `docs/exemplos/` (gerados do seed local: limpeza de referência no lucro real e limpeza MEI da Câmara).
- **Seed local** (`DatabaseSeeder`, só em `local`): Prefeitura (3 contratos + a limpeza de referência 015/2024) e Câmara Municipal (limpeza MEI 003/2025), todos fictícios, analisados na primeira carga.

## Interface web (Blade + Livewire)

Telas server-side em Blade com **Livewire 3** (Alpine incluso) e **Tailwind CSS 3**, autenticação por **sessão** (guard `web`). Identidade visual, tokens, contraste e componentes em `docs/design.md`. Rotas em `routes/web.php` (nomes sem prefixo: `dashboard`, `contracts.*`, `documents.*`; os da API têm `api.`), grupo `['auth', 'tenant']` — o mesmo middleware de tenant da API, antes do route-model binding (registro de outro tenant = 404). Visitante vai para `/entrar` (`redirectGuestsTo`). Login com `throttle:10,1`.

- **Front-end sem Node em produção**: o Tailwind compila `resources/css/app.css` para `public/css/app.css`, que é commitado (`npm run build:css`; `npm run watch:css` no `composer dev`). Classe nova numa view, componente Livewire ou `public/js` → recompilar e commitar; classe montada em tempo de execução (veredito, confiança, nível de alerta) vai no `safelist` do `tailwind.config.js`. Bibliotecas, fontes e ícones locais, copiados de `node_modules` por `scripts/copy-vendor.mjs` (`npm run vendor`): Chart.js 4.4.7 (`public/vendor/chartjs`), Driver.js 1.3.1 (`public/vendor/driverjs`), Inter e Sora variáveis (`public/fonts`, OFL), Lucide 0.468.0 (`resources/svg/lucide`, inseridos por `<x-icon>` via `App\Support\Icon`). Nada de CDN (testado em `RedesignTest`). O JS do Livewire sai da rota do próprio pacote; a rota de atualização (`/livewire/update`) está registrada em `routes/web.php` com `['auth', 'tenant']`, para que os componentes rodem no tenant da sessão.
- **Layout**: menu lateral recolhível (`$persist` do Alpine; gaveta no celular), link para pular ao conteúdo, foco visível. Componentes Blade: `x-icon`, `x-empty-state` (todo estado vazio diz o próximo passo), `x-verdict-badge` (selo colorido do veredito, com ícone e rótulo).
- **Livewire** (`App\Livewire`): `ContractsTable` (busca, situação e veredito na URL: `?q=`, `?status=`, `?veredito=`; veredito da carteira), `DocumentsTable` (`wire:poll.10s` só enquanto há extração em andamento) e `ExtractionWatcher` (na conferência; recarrega a página quando a extração termina). Substituem o antigo `meta refresh`.
- **Painel** (`App\Services\Reports\DashboardMetrics`, sobre a carteira do `PortfolioReportBuilder`, sem regra nova): KPIs (cadastrados, analisados, aguardando conferência, impacto a reduzir e a aumentar, **economia potencial** = soma, por contrato em "reduzir de ofício", de |impacto| − custo de instrução de R$ 13.910,40, nunca abaixo de zero); gráficos Chart.js (rosca por veredito, 10 maiores impactos em R$, contratos analisados por mês nos últimos 12 meses, contratos conferidos por regime), cada um com legenda e tabela; "Precisa da sua atenção" (rascunhos a conferir, faltam dados, prazos com contagem regressiva: 31/12/2026 **recomendado** se houver contrato a agir; 16/10/2027 **legal** se houver repactuação da jornada); checklist de progresso do órgão em 5 passos (o "relatório aberto" vem de `tenants.first_report_viewed_at`, gravado ao abrir `/contratos/{id}/relatorio`).
- **Guia**: tour no primeiro acesso (Driver.js, `public/js/onboarding.js`, 6 passos: envio → contratos/conferência → painel → atenção → "Como usar"); ao fechar, `POST /guia/concluido` grava `users.onboarded_at`; `?tour=1` reabre. Página `/como-usar` (`GuideController`): passo a passo ilustrado, vereditos e glossário (CBS, IBS, redutor, carga efetiva, ponto de virada, cumulativo, 6x1, ofício, pedido, saldo, cenários, BDI).
- **Resultado em destaque**: "Marcar como conferido e analisar" e "Refazer análise" levam a `/contratos/{id}#veredito`, com o card grande do veredito (cor por categoria, percentual e R$ sobre a base, prazo), Senado × TCU lado a lado, o bloco da jornada 6x1, a recomendação, os próximos passos e os botões "Baixar relatório PDF" e "Refazer análise".
- **Envio acima do limite**: `PostTooLargeException` vira, na web, volta a `/documentos/enviar?erro=tamanho` com mensagem amigável (limites do PHP lidos por `App\Support\UploadLimits`) e, na API, `413` em JSON com a mesma mensagem em português. A tela de envio também confere o tamanho no navegador antes de enviar.
- **Controllers** em `App\Http\Controllers\Web`, finos: chamam os mesmos serviços da API (`DocumentIntake`, `ContractReview`, `ContractEnricher`, `ContractAnalyzer`, `ContractReportBuilder`, `PortfolioReportBuilder`). Regra nova vai no serviço, nunca só na tela. `BusinessRuleViolation` é capturada e vira mensagem na sessão (`status`/`error`/`refused`, ou `field.{campo}` na conferência).
- **Envio de vários arquivos** sem rascunho escolhido: abre um rascunho vazio antes, para que as extrações (que rodam depois, na fila) se consolidem nele; se todos forem recusados (duplicatas), o rascunho vazio é apagado. Um arquivo só segue o fluxo da API (o rascunho nasce na extração).
- **Conferência**: valores exibidos e pré-preenchidos por `App\Support\FieldDisplay` (notação brasileira; o `FieldNormalizer` lê de volta). "Confirmar os de confiança alta" só confirma campos não revisados com confiança `alta` da origem atual.
- **Relatório**: a página do contrato mostra o resumo e embute o HTML do próprio `reports.contract` (`/contratos/{id}/relatorio`; `?format=pdf` baixa o PDF) — um só template para tela e PDF.
- **Conferência lado a lado**: PDF.js 4.10.38 (Apache-2.0) copiado do pacote npm `pdfjs-dist` para `public/vendor/pdfjs` (`pdf.min.mjs`, `pdf.worker.min.mjs`, `cmaps/`, `standard_fonts/`, `LICENSE`) — sem CDN e sem build; para atualizar, troque os arquivos pela nova versão do pacote. `public/js/review-viewer.js` (módulo ES) abre o documento da evidência (`data-document`, `data-page`, `data-excerpt` em cada campo), renderiza a página com camada de texto e destaca o trecho comparando texto compactado (sem acento, caixa e espaços; tenta o trecho inteiro e prefixos de 160/80/40/20 caracteres). PDF digitalizado (sem texto) só vai à página. Cor do campo pela confiança da origem atual: `conf-alta` verde, `conf-media` amarelo, `conf-baixa` vermelho, sem confiança (valor do usuário) cinza.
- **Parâmetros globais** (só o `super_admin`, middleware `super_admin` → 403; ver "Administração em dois níveis"): só ele edita `parametros_tributarios` e `parametros_municipais` (`/admin/...`, middleware `admin` → 403). Toda criação ou alteração passa por `App\Services\Admin\ParameterEditor`, que grava `parameter_revisions` (valores antes/depois já sem cast: percentual `"10.4000"`, data `Y-m-d`, enum pelo valor, booleano) e converte a recusa do model (faixa, vigência sobreposta) em mensagem. Alterar parâmetro não refaz análises sozinho: a tela do parâmetro lista as **análises afetadas** e tem o botão "Refazer análises afetadas" (`App\Services\Admin\AffectedAnalyses`, tarefa de plataforma: percorre todos os tenants e roda o `ContractAnalyzer` em cada um com `runAs`, append-only, `created_by` = admin). Afetados: parâmetro tributário → contratos conferidos cuja última análise tem linha do mesmo cenário num ano da vigência, ou que estão vigentes no início dela (vigência nova acrescenta um ano à análise); regra municipal → contratos conferidos com o mesmo código IBGE. O super_admin não pertence a cliente (`tenant_id` nulo).
- **Seed `DemoMoncoesSeeder`** (`php artisan db:seed --class=DemoMoncoesSeeder`, idempotente, fora do `DatabaseSeeder`): Prefeitura (59.854.927/0001-31) e Câmara (51.345.890/0001-04) de Monções-SP, IBGE 3531001; contrato 03/2026 da Câmara (limpeza por MEI, CNPJ 55.988.060/0001-56) com os dados do contrato assinado, lidos com `equilibra:extrair` e com a página citada no seeder — objeto (p. 1), R$ 24.000,00 em 12 × R$ 2.000,00 (p. 2), assinatura em 16/01/2026 (p. 6), vigência de 12 meses: 16/01/2026 a 15/01/2027 (p. 4), sem data da proposta, tributos atribuídos à contratada (p. 2) —, categoria `servico_dedicacao_exclusiva` (limpeza é cessão de mão de obra; sem reequilíbrio tributário por ser MEI); 80% de mão de obra e jornada de 44h/220 são **premissas de demonstração** (o contrato não traz planilha nem CCT); empregado na execução não informado (o contrato não diz), então a jornada não se aplica até a Câmara confirmar; razão social não gravada (vem do enriquecimento) e dois contratos fictícios da Prefeitura marcados "CONTRATO FICTÍCIO DE DEMONSTRAÇÃO" (lucro real com mão de obra; lucro presumido com 50% de materiais).
- **Testes**: `tests/Feature/Web` (sessão com `actingAs($user, 'web')`, extrator falso, fila síncrona; admin em `AdminParametersTest`; redesign, Livewire, painel, guia e limite de envio em `RedesignTest`; os auxiliares `signIn()` e `webAnalyzedContract()` ficam em `tests/Pest.php`), `tests/Feature/Seeders/DemoMoncoesSeederTest.php`.

## Administração em dois níveis

Sem regra de cálculo nova. Perfis em `users.role` (`UserRole`, nunca preenchível em massa):

| Perfil | Valor | Tenant | Faz |
|---|---|---|---|
| Super administrador | `super_admin` | nenhum | módulo ADM (`/admin`): clientes, planos, parâmetros globais, "entrar como" |
| Gestor | `gestor` | cliente | tudo do analista + `Usuários` e `Meu órgão` |
| Analista | `analista` | cliente | envia, confere, enriquece e analisa (padrão da coluna e da factory) |
| Leitor | `leitor` | cliente | só consulta (painel, contratos, documentos, relatórios, conferência em leitura) |

- **Policies** (`app/Policies`, regra comum em `TenantAccess`): leitura = usuário ativo do cliente; escrita = leitura + perfil que escreve (gestor/analista) + assinatura nem suspensa nem vencida + fora do "entrar como"; registro de outro tenant = 404. Aplicadas por `->can()` nas rotas web e da API (`middlewareFor` nos `apiResource`) e por `@can` nas views (botões somem; a URL direta dá 403 com o motivo em português). Gestão de usuários e "Meu órgão": `TenantAccess::manage` (só gestor).
- **Cliente** (`tenants`): + `sphere` (`GovernmentSphere`: municipal/estadual/federal), `subtype` ganhou `outro`, `population`; plano `plan` (`SubscriptionPlan`: `ate_10_mil`, `de_10_a_50_mil`, `acima_50_mil`, `camara`, `empresa`, `personalizado`), `max_users`, `max_analyses_per_year` (nulo = sem limite), `subscription_starts_on/ends_on` (`DateOnly`), `subscription_status` (`SubscriptionStatus`: `ativo`, `em_teste`, `suspenso`, `vencido`). Plano, limites e assinatura não são preenchíveis em massa. Situação **efetiva** em `Tenant::subscriptionStatus()`: ativo ou em teste com fim no passado = vencido. **Suspenso ou vencido = só leitura**, com faixa no layout e o motivo nas recusas (`Tenant::readOnlyMessage()`); a API expõe `tenant.read_only` em `/me`.
- **Planos** em `config/equilibra.php` (`plans`): limites padrão copiados ao cliente (campo vazio no formulário = padrão do plano; `sem_limite` = nulo). Sem plano escolhido, `SubscriptionPlan::suggest()` usa o tipo (câmara, empresa) e a população (≤ 10 mil, ≤ 50 mil, acima; sem população = personalizado).
- **Limites** (`App\Services\Platform\PlanUsage`): usuários = ativos + convites pendentes (desativado libera a vaga; reativar ocupa de novo); contratos analisados no ano = contratos distintos com análise no ano civil — reanalisar um já contado não consome; checado em `ContractReview::confirm` e nos dois endpoints de análise (web e API), nunca no `ContractAnalyzer` (seeders e "Refazer análises afetadas" não contam como uso do cliente). Mensagem: "Limite do plano atingido: …". Custo de IA do mês = soma de `ContractDocument::spentUsd()` dos documentos recebidos no mês.
- **Usuários** (`App\Services\Platform\TenantUsers`): convite cria o usuário com senha inutilizável e envia `UserInvitation` (broker `invitations` em `config/auth.php`, mesma tabela `password_reset_tokens`, validade 7 dias); aceitar em `/convite/{token}` define a senha e entra. Regras: e-mail único na plataforma; só perfis de cliente; ninguém muda o próprio perfil nem se desativa; o cliente nunca fica sem gestor ativo; desativar apaga os tokens da API e o convite pendente. Login (web e token) recusa desativado e convite pendente com a mesma mensagem de senha errada.
- **Senha**: `/esqueci-a-senha` (mesma resposta para qualquer e-mail; convite pendente recebe o convite de novo; desativado não recebe nada) → `PasswordResetLink` (broker `users`, 60 min) → `/redefinir-senha/{token}`.
- **Módulo ADM** (`/admin`, `App\Http\Controllers\Web\Admin`): painel (clientes por situação efetiva, assinaturas que vencem em 30 dias — `equilibra.platform.expiring_days` —, uso de IA por cliente no mês e no anterior); lista de clientes com busca (nome, município, CNPJ) e filtros (situação, tipo, plano), uso (usuários × limite, contratos no ano × limite, IA no mês); cadastro (`App\Services\Platform\TenantProvisioning`): CNPJ preenche pela BrasilAPI (`?cnpj=` no formulário; razão social como na Receita, município pelo código IBGE da resposta ou pelo nome), município resolvido na lista do IBGE (código gravado), gestor convidado na mesma transação; edição com auditoria separada de cadastro (`cliente_alterado`) e plano (`plano_alterado`).
- **"Entrar como"** (`App\Services\Platform\Impersonation`): o super_admin entra como um usuário ativo do cliente (padrão: o primeiro gestor ativo); a sessão guarda `impersonator_id`; faixa "Você está vendo como X" com "Voltar ao ADM" (`POST /entrar-como/encerrar`). **Só visualização**: toda escrita é negada pela policy (o registro sairia em nome do usuário do cliente). Início e fim na auditoria do cliente, visível ao gestor em "Meu órgão".
- **Auditoria** (`audit_logs`, model `AuditLog` com `BelongsToTenant`, append-only, escrita só por `App\Services\Platform\AuditTrail`): `tenant_id`, quem (`user_id`), `impersonator_id`, ação (`AuditAction`: cliente cadastrado/alterado, plano alterado, convite enviado/reenviado/aceito, perfil alterado, usuário desativado/reativado, "entrar como" iniciado/encerrado, senha redefinida), sujeito, descrição, `changes` `{campo: {from, to}}` (valores como gravados) e IP. Ações da plataforma são gravadas com `runAs` no tenant afetado.
- **CLI**: `php artisan equilibra:admin {email} [--nome=] [--remover]` cria o super_admin (sem tenant) e imprime o link do convite; reativa se já existe; `--remover` desativa (nunca o último ativo). E-mail de cliente não vira da plataforma.
- **Seeds**: `PlatformAdminSeeder` (`superadmin@equilibra.gov.test`, chamado pelo `DatabaseSeeder` local e pelo `DemoMoncoesSeeder`); Monções com gestor, analista e leitor da Câmara (plano câmara, 4 usuários) e gestor e analista da Prefeitura (até 10 mil hab., em teste até 31/12/2026); usuários de demonstração de versões anteriores ficam desativados. Senha de todos: `password`.
- **Testes**: `tests/Feature/Platform` (perfis na web e na API, só leitura por assinatura, isolamento entre clientes, ADM, convites e senha, "entrar como", limites do plano); `Notification::fake()` para os e-mails. Auxiliares `platformDraft()` e `platformConfirmFields()` em `tests/Pest.php`; factory com `manager()`, `analyst()`, `reader()`, `superAdmin()`, `invited()`, `deactivated()`.

## Roadmap

1. **MVP**: cadastro (tenant, usuários, fornecedores, contratos) → upload do contrato → extração por IA → check da reforma tributária (carga efetiva, cenários principal e alternativo) → relatório.
2. **Escala 6x1**: impacto da EC 141/2026 sobre contratos com mão de obra dedicada.
3. **Módulo Empresário**.
4. **Minutas e prazos**: geração de minutas (aditivos, pedidos de reequilíbrio/repactuação) e controle de prazos.
5. **Apps** (mobile/desktop) consumindo a mesma API.

Redesign da interface (Livewire + Tailwind, painel com KPIs e gráficos, guia e tour): entregue em 11/12/2026.

Administração em dois níveis (módulo ADM da plataforma, perfis gestor/analista/leitor, planos e limites, convites, auditoria, "entrar como"): entregue em 12/12/2026.

Interface web do módulo Órgão Público (Blade): entregue em 11/12/2026 — painel da carteira (cards com totais por grupo), envio, documentos, conferência lado a lado com o PDF, contrato com relatório e admin dos parâmetros globais.
