<?php

return [
    /*
    | API pública de consultas do PNCP (Portal Nacional de Contratações
    | Públicas). Não exige login. Documentação:
    | https://pncp.gov.br/api/consulta/swagger-ui/index.html
    */
    'pncp_base_url' => env('PNCP_BASE_URL', 'https://pncp.gov.br/api/consulta'),
    'pncp_portal_url' => 'https://pncp.gov.br/app/editais',

    'timeout' => (int) env('PNCP_TIMEOUT', 30),
    'tentativas' => 3,

    // Máximo aceito pela API no endpoint de contratações.
    'tamanho_pagina' => 50,

    // Proteção contra varreduras gigantes (SP passa de 100 páginas).
    'max_paginas_por_uf' => (int) env('PNCP_MAX_PAGINAS_UF', 200),

    // Pausa entre requisições (ms) para não sobrecarregar a API pública.
    'pausa_ms' => (int) env('PNCP_PAUSA_MS', 250),

    // Licitações com encerramento até hoje + N dias entram na coleta.
    'janela_dias' => (int) env('PNCP_JANELA_DIAS', 30),

    // Licitações encerradas há mais de N dias são apagadas, exceto as que
    // algum cliente marcou como "interesse" ou "participando".
    'reter_encerradas_dias' => 90,

    // Fuso dos horários que o PNCP devolve (sem offset).
    'timezone_origem' => 'America/Sao_Paulo',

    'ufs' => [
        'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas',
        'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal',
        'ES' => 'Espírito Santo', 'GO' => 'Goiás', 'MA' => 'Maranhão',
        'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais',
        'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco',
        'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte',
        'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia', 'RR' => 'Roraima',
        'SC' => 'Santa Catarina', 'SP' => 'São Paulo', 'SE' => 'Sergipe',
        'TO' => 'Tocantins',
    ],

    // Códigos de modalidade do PNCP (Lei 14.133).
    'modalidades' => [
        1 => 'Leilão eletrônico',
        2 => 'Diálogo competitivo',
        3 => 'Concurso',
        4 => 'Concorrência eletrônica',
        5 => 'Concorrência presencial',
        6 => 'Pregão eletrônico',
        7 => 'Pregão presencial',
        8 => 'Dispensa de licitação',
        9 => 'Inexigibilidade',
        10 => 'Manifestação de interesse',
        11 => 'Pré-qualificação',
        12 => 'Credenciamento',
        13 => 'Leilão presencial',
    ],
];
