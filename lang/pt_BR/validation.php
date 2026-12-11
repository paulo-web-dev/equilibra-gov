<?php

/*
| Portuguese validation messages for the rules used by the API. Rules not
| listed here fall back to the framework's English messages — add them here
| when they start being used.
*/
return [
    'accepted' => 'O campo :attribute deve ser aceito.',
    'array' => 'O campo :attribute deve ser uma lista.',
    'boolean' => 'O campo :attribute deve ser verdadeiro ou falso.',
    'confirmed' => 'A confirmação do campo :attribute não confere.',
    'date' => 'O campo :attribute deve ser uma data válida.',
    'date_format' => 'O campo :attribute deve estar no formato :format.',
    'decimal' => 'O campo :attribute deve ter :decimal casas decimais.',
    'email' => 'O campo :attribute deve ser um endereço de e-mail válido.',
    'enum' => 'O valor informado em :attribute é inválido.',
    'exists' => 'O valor informado em :attribute não existe.',
    'file' => 'O campo :attribute deve ser um arquivo.',
    'in' => 'O valor informado em :attribute é inválido.',
    'integer' => 'O campo :attribute deve ser um número inteiro.',
    'max' => [
        'array' => 'O campo :attribute não pode ter mais de :max itens.',
        'file' => 'O arquivo :attribute não pode ter mais de :max kilobytes.',
        'numeric' => 'O campo :attribute não pode ser maior que :max.',
        'string' => 'O campo :attribute não pode ter mais de :max caracteres.',
    ],
    'mimes' => 'O arquivo :attribute deve ser do tipo: :values.',
    'min' => [
        'array' => 'O campo :attribute deve ter pelo menos :min itens.',
        'file' => 'O arquivo :attribute deve ter pelo menos :min kilobytes.',
        'numeric' => 'O campo :attribute deve ser pelo menos :min.',
        'string' => 'O campo :attribute deve ter pelo menos :min caracteres.',
    ],
    'numeric' => 'O campo :attribute deve ser um número.',
    'prohibited' => 'O campo :attribute não é permitido.',
    'regex' => 'O formato do campo :attribute é inválido.',
    'required' => 'O campo :attribute é obrigatório.',
    'string' => 'O campo :attribute deve ser um texto.',
    'unique' => 'O valor informado em :attribute já está em uso.',

    'attributes' => [
        'active_on' => 'vigente em',
        'category' => 'categoria',
        'city' => 'município',
        'cnpj' => 'CNPJ',
        'device_name' => 'nome do dispositivo',
        'email' => 'e-mail',
        'ends_on' => 'fim da vigência',
        'legal_name' => 'razão social',
        'monthly_value' => 'valor mensal',
        'number' => 'número do contrato',
        'object' => 'objeto',
        'opts_regular_ibs_cbs' => 'opção pelo regime regular de IBS/CBS',
        'password' => 'senha',
        'per_page' => 'itens por página',
        'pncp_control_number' => 'número de controle PNCP',
        'procurement_process' => 'processo',
        'search' => 'busca',
        'signed_on' => 'data de assinatura',
        'starts_on' => 'início da vigência',
        'state' => 'UF',
        'supplier_id' => 'fornecedor',
        'tax_regime' => 'regime tributário',
        'total_value' => 'valor global',
        'trade_name' => 'nome fantasia',
    ],
];
