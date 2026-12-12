<?php

namespace App\Domain\Extraction;

use App\Enums\DocumentType;

/**
 * What to look for in each kind of document. Goes in the user turn (after the
 * PDF), so the cached system prompt stays the same for every type.
 */
final class DocumentGuidance
{
    public static function for(DocumentType $type): string
    {
        return match ($type) {
            DocumentType::Contract => 'Contrato: identificação (número, objeto, categoria, órgão contratante e contratada, com os CNPJs), datas e vigência, valores, município da prestação e as cláusulas de reajuste, revisão e matriz de riscos. Se houver planilha de custos ou BDI anexos, extraia também as alíquotas e percentuais.',
            DocumentType::Amendment => 'Termo aditivo: extraia o que o aditivo altera ou fixa — novo valor global ou mensal, prorrogação (nova data de fim), repactuação, novas cláusulas. Em number, use o número do CONTRATO aditado (cite o número do aditivo em reason). Campos que o aditivo não trata ficam vazios: não os copie de memória do contrato.',
            DocumentType::CostSheet => 'Planilha de custos e formação de preços: alíquotas do módulo de tributos (ISS, PIS, Cofins, CPRB), composição do BDI ou dos custos indiretos e lucro, participação de materiais/insumos nos custos diretos, participação da mão de obra no preço, jornada e divisor de horas da convenção coletiva. Número do contrato, datas e cláusulas normalmente não constam: deixe vazios.',
            DocumentType::Bdi => 'Composição do BDI: BDI total e cada parcela — administração central, lucro, IRPJ/CSLL, PIS, Cofins (separados ou numa linha única), ISS e CPRB. Os demais campos normalmente não constam: deixe vazios.',
            DocumentType::Proposal => 'Proposta: data da proposta (proposal_date, a data de assinatura ou emissão da proposta), contratada (proponente) e CNPJ, órgão destinatário (contratante), valor proposto (em total_value, com confiança média e a observação de que é valor da proposta), objeto e, se anexas, a planilha de custos e o BDI. Número do contrato normalmente não consta.',
            DocumentType::Notice => 'Edital: objeto, categoria, município da prestação, regras de reajuste, revisão e matriz de riscos (inclusive da minuta anexa) e, se houver, o modelo de planilha. O valor estimado da licitação NÃO é o valor do contrato: não o use em total_value. O órgão contratante é o que promove a licitação (nome e CNPJ). Contratada, CNPJ da contratada e número do contrato não constam do edital: deixe vazios.',
            DocumentType::Summary => 'Extrato publicado: número do contrato, objeto, órgão contratante, contratada e os CNPJs, valor, data de assinatura e vigência. Os demais campos normalmente não constam: deixe vazios.',
        };
    }

    /** User-turn text: the informed type's guidance, or every type's when the AI must identify it. */
    public static function request(?DocumentType $informed, bool $fromTriage = false): string
    {
        if ($informed !== null) {
            return ($fromTriage ? 'Tipo indicado pela triagem da 1ª página' : 'Tipo informado no envio').": {$informed->label()} ({$informed->value}).\n"
                .self::for($informed)."\n"
                .'Confirme o tipo em document_type; se o conteúdo for claramente de outro tipo, informe o tipo identificado e explique em document_type_reason. Depois, preencha todos os campos do catálogo.';
        }

        $all = '';

        foreach (DocumentType::cases() as $type) {
            $all .= "- {$type->value}: ".self::for($type)."\n";
        }

        return "O tipo do documento não foi informado. Primeiro identifique-o em document_type, com a justificativa em document_type_reason (ex.: o título da primeira página). Depois preencha todos os campos do catálogo seguindo a orientação do tipo identificado:\n".$all;
    }
}
