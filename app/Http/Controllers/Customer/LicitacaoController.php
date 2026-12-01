<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ClienteModulo;
use App\Models\LicitacaoMatch;
use App\Models\LicitacaoPerfil;
use App\Services\Licitacoes\LicitacaoMatcher;
use App\Services\Licitacoes\LicitacaoNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Radar de Licitações — área do cliente. */
class LicitacaoController extends Controller
{
    public function index(Request $request)
    {
        $cliente = $this->cliente();
        $modulo = $cliente->modulo(ClienteModulo::LICITACOES);

        if (!$modulo || !$modulo->isAtivo()) {
            return view('customer.licitacoes.ativar', compact('modulo'));
        }

        $perfil = $cliente->licitacaoPerfil;
        if (!$perfil) {
            return redirect()->route('customer.licitacoes.perfil')
                ->with('success', 'Radar ativado! Configure o que você quer encontrar para começar.');
        }

        $status = $request->input('status', 'ativas');
        $busca = trim((string) $request->input('q', ''));
        $incluirEncerradas = $request->boolean('encerradas');

        $query = $cliente->licitacaoMatches()
            ->with('licitacao')
            ->join('licitacoes', 'licitacoes.id', '=', 'licitacao_matches.licitacao_id')
            ->select('licitacao_matches.*');

        if ($status === 'ativas') {
            $query->where('licitacao_matches.status', '!=', 'descartada');
        } elseif (array_key_exists($status, LicitacaoMatch::STATUS)) {
            $query->where('licitacao_matches.status', $status);
        }

        if (!$incluirEncerradas) {
            $query->where(fn ($w) => $w->whereNull('licitacoes.data_encerramento_proposta')
                ->orWhere('licitacoes.data_encerramento_proposta', '>=', now()));
        }

        if ($busca !== '') {
            $query->where(fn ($w) => $w->where('licitacoes.objeto', 'like', "%{$busca}%")
                ->orWhere('licitacoes.orgao_nome', 'like', "%{$busca}%")
                ->orWhere('licitacoes.municipio', 'like', "%{$busca}%"));
        }

        // Prazo mais próximo primeiro; sem data vai para o fim.
        $matches = $query
            ->orderByRaw('CASE WHEN licitacoes.data_encerramento_proposta IS NULL THEN 1 ELSE 0 END')
            ->orderBy('licitacoes.data_encerramento_proposta')
            ->paginate(20)
            ->withQueryString();

        $contagem = $cliente->licitacaoMatches()
            ->whereHas('licitacao', fn ($q) => $q->abertas())
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('customer.licitacoes.index', compact('matches', 'perfil', 'status', 'busca', 'incluirEncerradas', 'contagem'));
    }

    public function solicitar(Request $request, LicitacaoNotifier $notifier): RedirectResponse
    {
        $cliente = $this->cliente();
        $data = $request->validate(['mensagem' => 'nullable|string|max:1000']);

        $modulo = $cliente->modulo(ClienteModulo::LICITACOES);

        if ($modulo && in_array($modulo->status, [ClienteModulo::STATUS_ATIVO, ClienteModulo::STATUS_SOLICITADO], true)) {
            return redirect()->route('customer.licitacoes.index');
        }
        if ($modulo && $modulo->status === ClienteModulo::STATUS_SUSPENSO) {
            return back()->with('error', 'O módulo está suspenso. Fale com a NC5 pelo suporte para reativar.');
        }

        ClienteModulo::updateOrCreate(
            ['cliente_id' => $cliente->id, 'modulo' => ClienteModulo::LICITACOES],
            [
                'status' => ClienteModulo::STATUS_SOLICITADO,
                'mensagem_cliente' => $data['mensagem'] ?? null,
                'solicitado_em' => now(),
                'decidido_em' => null,
                'decidido_por' => null,
                'observacao_admin' => null,
            ]
        );

        $notifier->notificarSolicitacao($cliente, ClienteModulo::MODULOS[ClienteModulo::LICITACOES]);

        return redirect()->route('customer.licitacoes.index')
            ->with('success', 'Solicitação enviada! A equipe NC5 vai analisar e você será avisado aqui no painel.');
    }

    public function perfil()
    {
        $cliente = $this->clienteComModuloAtivo();
        if ($cliente instanceof RedirectResponse) {
            return $cliente;
        }

        $perfil = $cliente->licitacaoPerfil ?? new LicitacaoPerfil([
            'ufs' => [],
            'palavras_chave' => [],
            'alerta_painel' => true,
        ]);

        return view('customer.licitacoes.perfil', [
            'perfil' => $perfil,
            'ufs' => config('licitacoes.ufs'),
            'modalidades' => config('licitacoes.modalidades'),
        ]);
    }

    public function salvarPerfil(Request $request, LicitacaoMatcher $matcher): RedirectResponse
    {
        $cliente = $this->clienteComModuloAtivo();
        if ($cliente instanceof RedirectResponse) {
            return $cliente;
        }

        $request->merge([
            'palavras_chave' => $this->lista($request->input('palavras_chave')),
            'palavras_excluir' => $this->lista($request->input('palavras_excluir')),
            'municipios' => $this->lista($request->input('municipios')),
            'valor_min' => $this->numero($request->input('valor_min')),
            'valor_max' => $this->numero($request->input('valor_max')),
        ]);

        $data = $request->validate([
            'palavras_chave' => 'required|array|min:1|max:30',
            'palavras_chave.*' => 'string|min:3|max:60',
            'palavras_excluir' => 'array|max:30',
            'palavras_excluir.*' => 'string|min:2|max:60',
            'ufs' => 'required|array|min:1',
            'ufs.*' => ['string', Rule::in(array_keys(config('licitacoes.ufs')))],
            'municipios' => 'array|max:50',
            'municipios.*' => 'string|max:120',
            'modalidades' => 'nullable|array',
            'modalidades.*' => ['integer', Rule::in(array_keys(config('licitacoes.modalidades')))],
            'valor_min' => 'nullable|numeric|min:0',
            'valor_max' => 'nullable|numeric|min:0|gte:valor_min',
            'alerta_painel' => 'nullable|boolean',
            'alerta_whatsapp' => 'nullable|boolean',
            'whatsapp_numero' => 'nullable|required_if:alerta_whatsapp,1|string|max:20',
        ], [
            'palavras_chave.required' => 'Informe pelo menos uma palavra-chave do que você vende ou presta.',
            'palavras_chave.*.min' => 'Cada palavra-chave precisa ter pelo menos 3 letras.',
            'ufs.required' => 'Escolha pelo menos um estado.',
            'valor_max.gte' => 'O valor máximo precisa ser maior que o mínimo.',
            'whatsapp_numero.required_if' => 'Informe o número de WhatsApp para receber os avisos.',
        ]);

        $perfil = LicitacaoPerfil::updateOrCreate(
            ['cliente_id' => $cliente->id],
            [
                'palavras_chave' => array_values($data['palavras_chave']),
                'palavras_excluir' => array_values($data['palavras_excluir'] ?? []),
                'ufs' => array_values(array_unique($data['ufs'])),
                'municipios' => array_values($data['municipios'] ?? []),
                'modalidades' => array_map('intval', array_values($data['modalidades'] ?? [])),
                'valor_min' => $data['valor_min'] ?? null,
                'valor_max' => $data['valor_max'] ?? null,
                'alerta_painel' => $request->boolean('alerta_painel'),
                'alerta_whatsapp' => $request->boolean('alerta_whatsapp'),
                'whatsapp_numero' => $data['whatsapp_numero'] ?? null,
                // Perfil mudou: reanalisar toda a base aberta.
                'analisado_ate' => null,
            ]
        );

        // Cruza já com o que está na base, sem disparar avisos.
        $encontradas = $matcher->processarPerfil($perfil)->count();

        $msg = $encontradas > 0
            ? "Perfil salvo! Encontramos {$encontradas} licitação(ões) aberta(s) para você."
            : 'Perfil salvo! Assim que surgirem licitações com o seu perfil, elas aparecem aqui. A busca roda 3 vezes ao dia.';

        return redirect()->route('customer.licitacoes.index')->with('success', $msg);
    }

    public function atualizarStatus(Request $request, LicitacaoMatch $match): RedirectResponse
    {
        $cliente = $this->clienteComModuloAtivo();
        if ($cliente instanceof RedirectResponse) {
            return $cliente;
        }
        abort_unless($match->cliente_id === $cliente->id, 404);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(LicitacaoMatch::STATUS))],
            'anotacao' => 'nullable|string|max:2000',
        ]);

        $match->update([
            'status' => $data['status'],
            'anotacao' => $request->has('anotacao') ? ($data['anotacao'] ?? null) : $match->anotacao,
        ]);

        return back()->with('success', 'Licitação marcada como "' . LicitacaoMatch::STATUS[$data['status']] . '".');
    }

    protected function cliente(): Cliente
    {
        $cliente = Auth::user()->cliente;
        abort_unless($cliente, 403);

        return $cliente;
    }

    protected function clienteComModuloAtivo(): Cliente|RedirectResponse
    {
        $cliente = $this->cliente();
        if (!$cliente->hasModuloAtivo(ClienteModulo::LICITACOES)) {
            return redirect()->route('customer.licitacoes.index');
        }

        return $cliente;
    }

    /** "vídeo, filmagem\naudiovisual" -> ['vídeo', 'filmagem', 'audiovisual'] */
    protected function lista(mixed $valor): array
    {
        if (is_array($valor)) {
            $valor = implode("\n", $valor);
        }

        return collect(preg_split('/[,;\n\r]+/', (string) $valor))
            ->map(fn ($v) => trim($v))
            ->filter()
            ->unique(fn ($v) => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($v)))
            ->values()
            ->all();
    }

    /** "1.500,00" -> 1500.00 */
    protected function numero(mixed $valor): ?string
    {
        $valor = trim((string) $valor);
        if ($valor === '') {
            return null;
        }
        if (str_contains($valor, ',')) {
            $valor = str_replace(['.', ','], ['', '.'], $valor);
        }

        return preg_replace('/[^0-9.]/', '', $valor);
    }
}
