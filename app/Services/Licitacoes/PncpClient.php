<?php

namespace App\Services\Licitacoes;

use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Cliente da API pública de consultas do PNCP.
 *
 * Observações sobre a API (verificadas na prática):
 * - Filtros de palavra-chave são ignorados: a filtragem por assunto é feita
 *   do nosso lado (LicitacaoMatcher).
 * - Páginas de no máximo 50 registros.
 * - Instável: responde 5xx/timeout de vez em quando, por isso há retry.
 * - Sem resultados, pode responder 204 sem corpo.
 */
class PncpClient
{
    /**
     * Uma página de contratações com recebimento de propostas em aberto.
     *
     * @return array{data: array<int, array>, total_paginas: int, total_registros: int}
     */
    public function contratacoesAbertas(string $uf, Carbon $dataFinal, int $pagina = 1, ?int $modalidade = null): array
    {
        $query = array_filter([
            'dataFinal' => $dataFinal->format('Ymd'),
            'uf' => strtoupper($uf),
            'codigoModalidadeContratacao' => $modalidade,
            'pagina' => $pagina,
            'tamanhoPagina' => (int) config('licitacoes.tamanho_pagina', 50),
        ], fn ($v) => $v !== null);

        $url = rtrim(config('licitacoes.pncp_base_url'), '/') . '/v1/contratacoes/proposta';

        $response = Http::acceptJson()
            ->timeout((int) config('licitacoes.timeout', 30))
            ->retry((int) config('licitacoes.tentativas', 3), 1500, function ($exception) {
                // Repete só em falha de conexão ou erro do servidor (5xx).
                $resp = $exception->response ?? null;
                return $resp === null || $resp->serverError();
            }, false)
            ->get($url, $query);

        if ($response->status() === 204 || trim((string) $response->body()) === '') {
            return ['data' => [], 'total_paginas' => 0, 'total_registros' => 0];
        }

        if (!$response->successful()) {
            Log::warning('PNCP: resposta inesperada', [
                'status' => $response->status(),
                'query' => $query,
                'body' => mb_substr((string) $response->body(), 0, 500),
            ]);
            throw new RuntimeException("PNCP respondeu HTTP {$response->status()} para UF {$uf}, página {$pagina}");
        }

        $json = $response->json() ?? [];

        return [
            'data' => is_array($json['data'] ?? null) ? $json['data'] : [],
            'total_paginas' => (int) ($json['totalPaginas'] ?? 0),
            'total_registros' => (int) ($json['totalRegistros'] ?? 0),
        ];
    }
}
