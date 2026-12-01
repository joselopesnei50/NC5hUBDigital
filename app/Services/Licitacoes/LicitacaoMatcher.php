<?php

namespace App\Services\Licitacoes;

use App\Models\ClienteModulo;
use App\Models\Licitacao;
use App\Models\LicitacaoMatch;
use App\Models\LicitacaoPerfil;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Cruza as licitações da base com o perfil de cada cliente.
 * A API do PNCP não filtra por palavra-chave, então a busca é feita aqui,
 * sem diferenciar maiúsculas nem acentos ("vídeo" encontra "VIDEO").
 */
class LicitacaoMatcher
{
    /**
     * Roda para todos os clientes com o módulo ativo.
     *
     * @return array<int, Collection<int, LicitacaoMatch>> novos matches por cliente_id
     */
    public function processarTodos(): array
    {
        $ativos = ClienteModulo::where('modulo', ClienteModulo::LICITACOES)->ativos()->pluck('cliente_id');

        $novos = [];
        LicitacaoPerfil::whereIn('cliente_id', $ativos)->each(function (LicitacaoPerfil $perfil) use (&$novos) {
            $encontrados = $this->processarPerfil($perfil);
            if ($encontrados->isNotEmpty()) {
                $novos[$perfil->cliente_id] = $encontrados;
            }
        });

        return $novos;
    }

    /**
     * Analisa as licitações abertas novas/alteradas desde a última análise
     * do perfil e cria os matches que ainda não existem.
     *
     * @return Collection<int, LicitacaoMatch> apenas os matches criados agora
     */
    public function processarPerfil(LicitacaoPerfil $perfil): Collection
    {
        $inicio = now();
        $chaves = $this->normalizarLista($perfil->palavras_chave ?? []);
        $exclusoes = $this->normalizarLista($perfil->palavras_excluir ?? []);
        $municipios = $this->normalizarLista($perfil->municipios ?? []);
        $ufs = array_map('strtoupper', $perfil->ufs ?? []);
        $criados = new Collection();

        if (empty($chaves) || empty($ufs)) {
            return $criados;
        }

        $query = Licitacao::query()
            ->abertas()
            ->whereIn('uf', $ufs)
            ->when($perfil->analisado_ate, fn ($q) => $q->where('updated_at', '>=', $perfil->analisado_ate))
            ->when(!empty($perfil->modalidades), fn ($q) => $q->whereIn('modalidade_id', $perfil->modalidades))
            ->when($perfil->valor_min !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('valor_estimado')->orWhere('valor_estimado', '>=', $perfil->valor_min)))
            ->when($perfil->valor_max !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('valor_estimado')->orWhere('valor_estimado', '<=', $perfil->valor_max)))
            ->whereNotIn('id', LicitacaoMatch::where('cliente_id', $perfil->cliente_id)->select('licitacao_id'));

        $query->orderBy('id')->chunkById(500, function ($licitacoes) use ($perfil, $chaves, $exclusoes, $municipios, $criados) {
            foreach ($licitacoes as $licitacao) {
                if ($municipios && !in_array($this->normalizar((string) $licitacao->municipio), $municipios, true)) {
                    continue;
                }

                $texto = $this->normalizar($licitacao->objeto . ' ' . $licitacao->informacao_complementar);

                if ($this->encontrar($texto, $exclusoes)) {
                    continue;
                }

                $termos = $this->encontrar($texto, $chaves);
                if (!$termos) {
                    continue;
                }

                $criados->push(LicitacaoMatch::create([
                    'cliente_id' => $perfil->cliente_id,
                    'licitacao_id' => $licitacao->id,
                    'status' => 'nova',
                    'termos_encontrados' => $termos,
                ]));
            }
        });

        $perfil->forceFill(['analisado_ate' => $inicio])->save();

        return $criados;
    }

    /** Termos da lista presentes no texto (início de palavra: "video" casa "videos"). */
    public function encontrar(string $textoNormalizado, array $termos): array
    {
        $achados = [];
        foreach ($termos as $termo) {
            if (preg_match('/(?<![a-z0-9])' . preg_quote($termo, '/') . '/', $textoNormalizado)) {
                $achados[] = $termo;
            }
        }

        return $achados;
    }

    public function normalizar(string $texto): string
    {
        $texto = Str::lower(Str::ascii($texto));
        $texto = preg_replace('/[^a-z0-9]+/', ' ', $texto);

        return trim(preg_replace('/\s+/', ' ', $texto));
    }

    /** @return string[] */
    public function normalizarLista(array $itens): array
    {
        return collect($itens)
            ->map(fn ($i) => $this->normalizar((string) $i))
            ->filter(fn ($i) => $i !== '')
            ->unique()
            ->values()
            ->all();
    }
}
