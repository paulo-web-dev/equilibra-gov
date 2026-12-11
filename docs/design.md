# Guia de design — Equilibra.gov

Identidade da interface web (módulo Órgão Público). Os valores abaixo são a fonte: estão em `tailwind.config.js` (tokens) e `resources/css/app.css` (componentes). Mudou um token → atualize os dois e este guia.

## Origem

Estilo inspirado em https://digital.unyflex.com.br/ e na tela de login do mesmo site (consultados em 11/12/2026): superfícies azul-marinho quase pretas, gradiente ciano → azul nos destaques, tipografia geométrica nos títulos, cantos bem arredondados. O site é escuro; aqui a área de trabalho é **clara** (fundo `#F5F7FB`, cards brancos), porque o produto é de leitura longa (relatórios, conferência campo a campo). O escuro ficou no menu lateral e na arte do login.

## Cores

| Token | Valor | Uso |
|---|---|---|
| `brand-600` | `#2563EB` | ação primária (botões, links ativos, gráficos de uma série) |
| `brand-700` | `#1D4ED8` | links e texto de destaque |
| `accent-400`/`500` | `#22D3EE` / `#06B6D4` | destaque ciano (ícones, `.gov` no logotipo) |
| `ink-950` | `#05080F` | fundo mais escuro da arte do login |
| `ink-850` | `#0B1B3F` | menu lateral |
| `surface` | `#F5F7FB` | fundo da área de trabalho |
| `line` | `#E3E8F0` | bordas dos cards e tabelas |
| `bg-brand-gradient` | `#00C2FF → #0072FF`, 135° | logotipo, botão "Entrar", selo do tour |
| `bg-hero` | radiais azuis sobre `#05080F → #0F2A5F` | arte do login, card "Economia potencial" |

Texto: `slate-900` (principal), `slate-600` (secundário, `.muted`). Nunca usar `slate-400`/`500` para texto sobre branco.

### Vereditos

Cada veredito tem uma cor fixa, igual no selo, no card grande, nos gráficos e na página "Como usar". A cor nunca aparece sozinha: o selo tem ícone e rótulo, e os gráficos têm legenda e tabela.

| Veredito | Marca (gráfico) | Texto | Fundo suave |
|---|---|---|---|
| Reduzir de ofício | `#047857` | `#047857` | `#ECFDF5` |
| Aguardar pedido | `#D97706` | `#92400E` | `#FFFBEB` |
| Sem efeito | `#4F46E5` | `#4338CA` | `#EEF2FF` |
| Faltam dados | `#E11D48` | `#BE123C` | `#FFF1F2` |

As quatro cores de marca passaram no validador de paleta categórica (faixa de luminosidade, croma mínimo, separação para daltonismo e contraste). O cinza para "sem efeito" foi recusado (croma abaixo do mínimo) e virou índigo. Classes: `.verdict-{categoria}` define as variáveis `--v`, `--v-mark`, `--v-soft`, `--v-line`, usadas por `.verdict-badge`, `.verdict-text`, `.verdict-soft`, `.verdict-line` e `.verdict-bar`.

### Confiança na conferência

`conf-alta` verde, `conf-media` âmbar, `conf-baixa` vermelho, sem confiança (valor do usuário) cinza — na borda esquerda do campo e na legenda.

## Contraste (WCAG AA, texto normal ≥ 4,5:1)

| Par | Razão |
|---|---|
| `slate-900` sobre branco | 17,85:1 |
| `slate-600` sobre branco / sobre `surface` | 7,58:1 / 7,07:1 |
| branco sobre `brand-600` (botão) | 5,17:1 |
| `brand-700` sobre branco (link) | 6,70:1 |
| `slate-300` / branco sobre `ink-850` (menu) | 11,38:1 / 16,90:1 |
| texto dos vereditos sobre o fundo suave | 4,84:1 (aguardar, com `#B45309`; o adotado `#92400E` é maior) a 7,07:1 |
| `amber-900` sobre `amber-50` (alerta de atenção) | 8,75:1 |

## Tipografia

- **Inter** (variável, `font-sans`): corpo, tabelas, formulários. Números em `tabular-nums`.
- **Sora** (variável, `font-display`): títulos (`h1`–`h3`), valores grandes dos KPIs e do veredito.
- Arquivos locais em `public/fonts` (pacotes `@fontsource-variable`, licença SIL OFL 1.1), carregados por `@font-face` em `resources/css/app.css`. Nada de Google Fonts.

## Forma

- Cantos: `rounded-xl` (botões, campos), `rounded-2xl` (cards), `rounded-3xl` (card do veredito, arte).
- Sombras: `shadow-card` (cards), `shadow-lift` (hover, popover do tour), `shadow-glow` (logotipo).
- Espaço: cards com `p-5`/`p-6`; grade de 4 px do Tailwind.

## Componentes (`resources/css/app.css` e `resources/views/components`)

- **Superfícies**: `.card`, `.card-tight`, `.card-title`, `.page-head`, `.eyebrow`, `.muted`.
- **Botões**: `.btn` (primário), `.secondary`, `.ok`, `.danger`, `.ghost`, `.small`, `.gradient`.
- **Selos**: `.badge` (`.ok`, `.warn`, `.bad`, `.info`) e `<x-verdict-badge :category="...">`.
- **Alertas**: `.alert` (`.ok`, `.error`, `.impeditivo`, `.atencao`, `.informativo`), sempre com ícone e o nível escrito.
- **Tabelas**: `.table-wrap` (rola na horizontal no celular) + `table.list`, `.num` para valores.
- **Estado vazio**: `<x-empty-state icon title action action-url>` diz o que fazer a seguir.
- **Ícones**: Lucide 0.468.0 (ISC), SVG em `resources/svg/lucide`, inseridos inline por `<x-icon name="..." />` (`App\Support\Icon`): sem `class`/`width` do arquivo, `aria-hidden` por padrão ou `role="img"` com `label`.

## Gráficos (Chart.js 4.4.7, local)

- Rosca por veredito, barras horizontais do impacto em R$ (10 maiores, clique abre o contrato), linha de contratos analisados por mês (12 meses), barras por regime tributário.
- Um eixo só por gráfico; grade discreta; série única em `brand-600`; vereditos nas cores acima.
- Cada gráfico tem legenda em HTML e "Ver os dados em tabela" (`<details>`), e os dados vão num `<script type="application/json" id="dashboard-data">`.
- `prefers-reduced-motion` desliga as animações.

## Acessibilidade

- Link "Pular para o conteúdo"; `main#conteudo`; menu com `aria-current="page"`; botão de recolher com `aria-expanded`.
- Foco visível (`focus-visible:ring-2 ring-brand-500`) em tudo que é clicável, inclusive a área de arrastar arquivos.
- Formulários com `label` explícito; erros em texto, nunca só pela cor.
- Contagem regressiva dos prazos escrita por extenso ("faltam 20 dias"), com a natureza do prazo (legal ou recomendado).
- Impressão: o menu lateral e os elementos `.no-print` somem (`@media print`).

## Layout

- Menu lateral fixo (≥ 1024 px), recolhível para só ícones (estado guardado no navegador, `$persist` do Alpine); no celular vira gaveta aberta pelo botão da barra superior.
- Conteúdo até 1440 px; grades de 1 coluna no celular, 2–3 no tablet/desktop.
- Testado em 390 px de largura: nenhuma página rola na horizontal (só as tabelas, dentro do card).

## Build (só em desenvolvimento)

Produção não precisa de Node: o CSS compilado (`public/css/app.css`), as fontes, os ícones e as bibliotecas (`public/vendor/chartjs`, `public/vendor/driverjs`, `public/vendor/pdfjs`) estão no repositório.

```bash
npm install
npm run build        # copia fontes, ícones e bibliotecas (scripts/copy-vendor.mjs) e compila o CSS
npm run watch:css    # recompila ao salvar (o composer dev já roda)
```

Classe nova numa view Blade, num componente Livewire ou em `public/js` → rode `npm run build:css` e commite o `public/css/app.css`. Classe montada em tempo de execução (veredito, confiança, nível do alerta) entra no `safelist` do `tailwind.config.js`.
