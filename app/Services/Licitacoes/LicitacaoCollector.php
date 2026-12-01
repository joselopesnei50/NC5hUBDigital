<?php

namespace App\Services\Licitacoes;

use App\Models\ClienteModulo;
use App\Models\Licitacao;
use App\Models\LicitacaoPerfil;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Coleta as licitações abertas do PNCP e grava na base compartilhada.
 * Uma única coleta atende todos os clientes: só são varridos os estados
 * que algum cliente com o módulo ativo escolheu no perfil.
 */
class LicitacaoCollector
{
    public function __construct(protected PncpClient $pncp) {}

    /** Estados (UF) necessários pelos clientes com o módulo ativo. */
    public function ufsNecessarias(): array
    {
        $clientesAtivos = ClienteModulo::where('modulo', ClienteModulo::LICITACOES)
            ->ativos()
            ->pluck('cliente_id');

        return LicitacaoPerfil::whereIn('cliente_id', $clientesAtivos)
            ->pluck('ufs')
            ->flatten()
            ->filter(fn ($uf) => is_string($uf) && isset(config('licitacoes.ufs')[strtoupper($uf)]))
            ->map(fn ($uf) => strtoupper($uf))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  string[]  $ufs
     * @return array{ufs: array<string, array{gravadas: int, paginas: int, erro: ?string}>, total: int}
     */
    public function coletar(array $ufs, ?callable $progresso = null): array
    {
        $dataFinal = now(config('licitacoes.timezone_origem'))->addDays((int) config('licitacoes.janela_dias', 30));
        $resumo = ['ufs' => [], 'total' => 0];

        foreach ($ufs as $uf) {
            $resultado = $this->coletarUf($uf, $dataFinal);
            $resumo['ufs'][$uf] = $resultado;
            $resumo['total'] += $resultado['gravadas'];

            if ($progresso) {
                $progresso($uf, $resultado);
            }
        }

        return $resumo;
    }

    /** @return array{gravadas: int, paginas: int, erro: ?string} */
    public function coletarUf(string $uf, Carbon $dataFinal): array
    {
        $maxPaginas = (int) config('licitacoes.max_paginas_por_uf', 200);
        $pausa = (int) config('licitacoes.pausa_ms', 250);
        $gravadas = 0;
        $pagina = 1;
        $totalPaginas = 1;
        $erro = null;

        do {
            try {
                $resp = $this->pncp->contratacoesAbertas($uf, $dataFinal, $pagina);
            } catch (Throwable $e) {
                // Uma página com problema não derruba o estado inteiro: o que
                // já foi gravado fica, e a próxima varredura tenta de novo.
                $erro = $e->getMessage();
                Log::warning('Radar de Licitações: falha na coleta', ['uf' => $uf, 'pagina' => $pagina, 'erro' => $erro]);
                break;
            }

            $totalPaginas = $resp['total_paginas'];
            foreach ($resp['data'] as $registro) {
                if ($this->gravar($registro)) {
                    $gravadas++;
                }
            }

            $pagina++;
            if ($pausa > 0 && $pagina <= $totalPaginas) {
                usleep($pausa * 1000);
            }
        } while ($pagina <= $totalPaginas && $pagina <= $maxPaginas);

        return ['gravadas' => $gravadas, 'paginas' => $pagina - 1, 'erro' => $erro];
    }

    /** Converte um registro do PNCP e faz upsert. Retorna false se inválido. */
    public function gravar(array $r): bool
    {
        $numero = $r['numeroControlePNCP'] ?? null;
        $objeto = trim((string) ($r['objetoCompra'] ?? ''));
        if (!$numero || $objeto === '') {
            return false;
        }

        $orgao = $r['orgaoEntidade'] ?? [];
        $unidade = $r['unidadeOrgao'] ?? [];

        $dados = [
            'orgao_cnpj' => $orgao['cnpj'] ?? null,
            'orgao_nome' => $this->corta($orgao['razaoSocial'] ?? null, 255),
            'unidade_nome' => $this->corta($unidade['nomeUnidade'] ?? null, 255),
            'uf' => isset($unidade['ufSigla']) ? strtoupper($unidade['ufSigla']) : null,
            'municipio' => $this->corta($unidade['municipioNome'] ?? null, 120),
            'codigo_ibge' => isset($unidade['codigoIbge']) ? (string) $unidade['codigoIbge'] : null,
            'modalidade_id' => $r['modalidadeId'] ?? null,
            'modalidade_nome' => $this->corta($r['modalidadeNome'] ?? null, 80),
            'numero_compra' => $this->corta($r['numeroCompra'] ?? null, 60),
            'ano_compra' => $r['anoCompra'] ?? null,
            'sequencial_compra' => $r['sequencialCompra'] ?? null,
            'objeto' => $objeto,
            'informacao_complementar' => $r['informacaoComplementar'] ?? null,
            'valor_estimado' => is_numeric($r['valorTotalEstimado'] ?? null) ? $r['valorTotalEstimado'] : null,
            'srp' => (bool) ($r['srp'] ?? false),
            'situacao_nome' => $this->corta($r['situacaoCompraNome'] ?? null, 80),
            'data_publicacao' => $this->data($r['dataPublicacaoPncp'] ?? null),
            'data_abertura_proposta' => $this->data($r['dataAberturaProposta'] ?? null),
            'data_encerramento_proposta' => $this->data($r['dataEncerramentoProposta'] ?? null),
            'link_sistema_origem' => $this->corta($r['linkSistemaOrigem'] ?? null, 500),
            'coletado_em' => now(),
        ];

        $licitacao = Licitacao::firstOrNew(['numero_controle_pncp' => $numero]);
        $licitacao->fill($dados);

        // Só "toca" updated_at quando algo relevante mudou; assim o matcher
        // reanalisa apenas o que é novo ou foi alterado.
        if ($licitacao->exists && !$licitacao->isDirty(array_diff(array_keys($dados), ['coletado_em']))) {
            $licitacao->timestamps = false;
        }
        $licitacao->save();

        return true;
    }

    /** Apaga licitações encerradas há muito tempo que nenhum cliente acompanha. */
    public function limparAntigas(): int
    {
        $limite = now()->subDays((int) config('licitacoes.reter_encerradas_dias', 90));

        return Licitacao::where('data_encerramento_proposta', '<', $limite)
            ->whereDoesntHave('matches', fn ($q) => $q->whereIn('status', ['interesse', 'participando']))
            ->delete();
    }

    /** Datas do PNCP vêm no horário de Brasília, sem offset; gravamos em UTC. */
    protected function data(?string $valor): ?Carbon
    {
        if (!$valor) {
            return null;
        }

        try {
            return Carbon::parse($valor, config('licitacoes.timezone_origem'))->utc();
        } catch (Throwable) {
            return null;
        }
    }

    protected function corta(?string $valor, int $max): ?string
    {
        return $valor === null ? null : mb_substr(trim($valor), 0, $max);
    }
}
