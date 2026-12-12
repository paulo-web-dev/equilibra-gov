<?php

namespace App\Domain\Extraction;

use App\Domain\Extraction\Data\FieldDefinition;
use App\Domain\Extraction\Data\FieldType;
use App\Enums\BrazilianState;
use App\Enums\ContractCategory;
use App\Enums\TaxRegime;

/**
 * The contract fields the extraction looks for, in a fixed order. The order
 * and the texts are part of the cached prompt prefix: changing them is a
 * prompt change (new cache entry, re-check the evaluation).
 */
final class FieldCatalog
{
    /** @var array<string, FieldDefinition>|null */
    private static ?array $definitions = null;

    /** @return array<string, FieldDefinition> */
    public static function all(): array
    {
        return self::$definitions ??= self::build();
    }

    public static function get(string $key): ?FieldDefinition
    {
        return self::all()[$key] ?? null;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** @return array<string, FieldDefinition> */
    private static function build(): array
    {
        $fields = [
            new FieldDefinition('number', 'Número do contrato', FieldType::Text,
                'Número do instrumento como escrito (ex.: "012/2024"). Não confunda com o número do processo ou da licitação.'),
            new FieldDefinition('object', 'Objeto', FieldType::Text,
                'Texto da cláusula do objeto, resumido em até 3 frases sem mudar o sentido.'),
            new FieldDefinition('category', 'Categoria (Lei 14.133/2021)', FieldType::Choice,
                'Classifique o objeto: compra; servico; servico_dedicacao_exclusiva (serviço contínuo com postos de trabalho e mão de obra residente, como limpeza, vigilância, portaria, recepção); obra_servico_engenharia; locacao; outro. Use confiança média quando a classificação for sua, e diga no motivo em que se baseou.',
                array_map(fn (ContractCategory $c) => $c->value, ContractCategory::cases())),
            new FieldDefinition('contractor_name', 'Contratada (razão social)', FieldType::Text,
                'Razão social da empresa contratada, como escrita no documento.'),
            new FieldDefinition('contractor_cnpj', 'CNPJ da contratada', FieldType::Cnpj,
                'CNPJ da contratada (não o do órgão contratante). Pode ser numérico ou alfanumérico. Copie exatamente os caracteres.'),
            new FieldDefinition('contracting_party_name', 'Órgão contratante', FieldType::Text,
                'Nome do órgão ou entidade pública contratante (a parte que paga), como escrito no documento (ex.: "Prefeitura Municipal de …", "Câmara Municipal de …", "Serviço Autônomo de Água e Esgoto de …"). Não confunda com a contratada nem com a secretaria gestora, se o contratante for o município.'),
            new FieldDefinition('contracting_party_cnpj', 'CNPJ do órgão contratante', FieldType::Cnpj,
                'CNPJ do órgão ou entidade contratante (não o da contratada). Pode ser numérico ou alfanumérico. Copie exatamente os caracteres; se o documento não o trouxer, devolva vazio.'),
            new FieldDefinition('contractor_tax_regime', 'Regime tributário da contratada', FieldType::Choice,
                'mei, simples_nacional, lucro_presumido ou lucro_real. Só preencha se o documento declarar o regime (ex.: "optante pelo Simples Nacional") ou se a planilha de custos trouxer as alíquotas de PIS/Cofins: 0,65% + 3,00% indica lucro_presumido e 1,65% + 7,60% indica lucro_real; nesse caso use confiança média e explique no motivo. Sem essas evidências, devolva vazio: o regime nunca é presumido.',
                array_map(fn (TaxRegime $r) => $r->value, TaxRegime::cases())),
            new FieldDefinition('total_value', 'Valor global', FieldType::Money,
                'Valor global ou total do contrato (ou do aditivo, se o documento for um aditivo que altera o valor).'),
            new FieldDefinition('monthly_value', 'Valor mensal', FieldType::Money,
                'Valor mensal, quando o contrato o informar (serviços contínuos). Não calcule dividindo o valor global.'),
            new FieldDefinition('balance_value', 'Saldo a executar', FieldType::Money,
                'Saldo contratual ainda não executado, quando o documento o informar (comum em aditivos e apostilamentos). Não calcule.'),
            new FieldDefinition('balance_reference_date', 'Data de referência do saldo', FieldType::Date,
                'Data a que o saldo a executar se refere ("saldo em 30/11/2026"), quando o documento a informar. Sem saldo no documento, deixe nulo; sem data explícita, use a data do documento que traz o saldo e explique no motivo, com confiança baixa.'),
            new FieldDefinition('signed_on', 'Data de assinatura', FieldType::Date,
                'Data em que o instrumento foi assinado.'),
            new FieldDefinition('starts_on', 'Início da vigência', FieldType::Date,
                'Data de início da vigência. Se o contrato disser "a partir da assinatura", use a data de assinatura e explique no motivo.'),
            new FieldDefinition('ends_on', 'Fim da vigência', FieldType::Date,
                'Data final da vigência. Se vier como prazo ("12 meses"), calcule a partir do início, use confiança média e mostre a conta no motivo.'),
            new FieldDefinition('proposal_date', 'Data da proposta', FieldType::Date,
                'Data da proposta de preços da contratada (ou data-base do orçamento, se for o que o documento informar; diga qual no motivo). É usada para saber se a proposta é anterior à LC 214/2025.'),
            new FieldDefinition('city', 'Município da prestação', FieldType::Text,
                'Município onde o serviço é prestado ou o bem é entregue (é o que define o ISS). Sem a UF.'),
            new FieldDefinition('state', 'UF da prestação', FieldType::Choice,
                'Sigla da UF do município da prestação.',
                array_map(fn (BrazilianState $s) => $s->value, BrazilianState::cases())),
            new FieldDefinition('ibge_city_code', 'Código IBGE do município', FieldType::IbgeCode,
                'Código IBGE de 7 dígitos, SOMENTE se estiver escrito no documento. Não o deduza do nome do município.'),
            new FieldDefinition('iss_rate', 'Alíquota do ISS', FieldType::Percent,
                'Alíquota do ISS em %, geralmente na planilha de custos (módulo de tributos) ou na composição do BDI.'),
            new FieldDefinition('bdi_rate', 'BDI total', FieldType::Percent,
                'Percentual total do BDI (benefícios e despesas indiretas) adotado no preço, como escrito na composição do BDI ou na planilha.'),
            new FieldDefinition('pis_rate', 'PIS no BDI', FieldType::Percent,
                'Alíquota do PIS/Pasep na composição do BDI ou no módulo de tributos da planilha (ex.: 0.65 ou 1.65, ou uma alíquota efetiva menor). Se PIS e Cofins vierem numa única linha, deixe vazio e use pis_cofins_rate.'),
            new FieldDefinition('cofins_rate', 'Cofins no BDI', FieldType::Percent,
                'Alíquota da Cofins na composição do BDI ou no módulo de tributos (ex.: 3.00 ou 7.60, ou uma alíquota efetiva menor). Se vier somada ao PIS numa única linha, deixe vazio e use pis_cofins_rate.'),
            new FieldDefinition('pis_cofins_rate', 'PIS + Cofins (linha única)', FieldType::Percent,
                'Só quando o BDI ou a planilha trouxer PIS e Cofins numa única linha (ex.: "PIS/COFINS 3,65%"). Com as duas alíquotas separadas, deixe vazio.'),
            new FieldDefinition('cprb_rate', 'CPRB (desoneração da folha)', FieldType::Percent,
                'Alíquota da contribuição previdenciária sobre a receita bruta (CPRB, desoneração da folha), se constar do BDI ou da planilha.'),
            new FieldDefinition('irpj_csll_rate', 'IRPJ + CSLL no BDI', FieldType::Percent,
                'Percentual de IRPJ e CSLL na composição do BDI, somados se vierem separados (mostre a soma no motivo).'),
            new FieldDefinition('profit_rate', 'Lucro no BDI', FieldType::Percent,
                'Percentual de lucro (ou remuneração/bonificação) na composição do BDI.'),
            new FieldDefinition('overhead_rate', 'Administração central no BDI', FieldType::Percent,
                'Percentual de administração central (despesas administrativas/operacionais indiretas) na composição do BDI.'),
            new FieldDefinition('materials_share', '% dos custos diretos em materiais/insumos', FieldType::Percent,
                'Participação de materiais, insumos e equipamentos nos CUSTOS DIRETOS (antes de custos indiretos, lucro e tributos). Se a planilha trouxer os valores, calcule a razão, use confiança média e mostre a conta no motivo. Não estime sem planilha.'),
            new FieldDefinition('labor_share', '% do preço em mão de obra', FieldType::Percent,
                'Participação da mão de obra (remuneração, encargos e benefícios dos postos, com sua parte de custos indiretos, lucro e tributos) no PREÇO total. Calcule só a partir da planilha de custos, com confiança média e a conta no motivo.'),
            new FieldDefinition('cct_weekly_hours', 'Jornada semanal da convenção coletiva', FieldType::Hours,
                'Jornada semanal em horas usada na planilha ou prevista na convenção coletiva citada (ex.: 44). Escala 12x36 não é jornada semanal: devolva vazio e explique no motivo.'),
            new FieldDefinition('cct_monthly_divisor', 'Divisor mensal de horas', FieldType::Hours,
                'Divisor mensal de horas usado na planilha (ex.: 220).'),
            new FieldDefinition('has_employee', 'Possui empregado na execução', FieldType::Boolean,
                'true se o documento mostrar que a contratada executa o contrato com empregado (planilha com salário e encargos de empregado, posto com empregado registrado, menção a funcionário da contratada). false só se o documento disser que a própria contratada (ex.: o titular do MEI) executa o serviço, sem empregado. Vazio se o documento não tratar disso: nunca presuma pelo porte ou pelo regime.'),
            new FieldDefinition('adjustment_clause', 'Cláusula de reajuste', FieldType::Text,
                'Resumo da cláusula de reajuste ou repactuação: índice, periodicidade e data-base.'),
            new FieldDefinition('revision_clause', 'Cláusula de revisão / reequilíbrio', FieldType::Text,
                'Resumo da cláusula de revisão ou reequilíbrio econômico-financeiro, inclusive o que disser sobre alteração de tributos.'),
            new FieldDefinition('risk_matrix_clause', 'Matriz de risco', FieldType::Text,
                'Resumo da matriz de riscos: quem assume o risco de alteração da carga tributária (ou da legislação) e outros riscos econômicos relevantes.'),
            new FieldDefinition('tax_risk_assigned_to_contractor', 'Risco tributário alocado à contratada', FieldType::Boolean,
                'true se o contrato, a minuta anexa ao edital ou a matriz de riscos tiver cláusula que atribua à contratada os tributos, encargos fiscais ou o risco de sua alteração (ex.: "correrão por conta da contratada todos os tributos", "o preço inclui todos os tributos e encargos", risco tributário alocado à contratada na matriz). Essa cláusula basta para true, mesmo que outra cláusula preveja revisão por alteração tributária: cite em reason o número de cada item ou cláusula (ex.: "itens 10.24 e 25.4 da minuta") e mencione a de revisão, se houver. false só se o risco tributário for atribuído expressamente ao contratante. Vazio se o documento não tratar de tributos.'),
        ];

        $byKey = [];

        foreach ($fields as $field) {
            $byKey[$field->key] = $field;
        }

        return $byKey;
    }
}
