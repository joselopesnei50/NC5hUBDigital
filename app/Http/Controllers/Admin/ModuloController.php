<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClienteModulo;
use App\Services\Licitacoes\LicitacaoNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Super Admin: aprova, recusa e suspende módulos opcionais dos clientes. */
class ModuloController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status');

        $modulos = ClienteModulo::with(['cliente', 'decisor'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByRaw("CASE WHEN status = 'solicitado' THEN 0 ELSE 1 END")
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        $pendentes = ClienteModulo::where('status', ClienteModulo::STATUS_SOLICITADO)->count();

        return view('admin.modulos.index', compact('modulos', 'status', 'pendentes'));
    }

    public function aprovar(ClienteModulo $modulo, LicitacaoNotifier $notifier)
    {
        $this->decidir($modulo, ClienteModulo::STATUS_ATIVO, null);
        $notifier->notificarDecisao($modulo->cliente, $modulo->nome_modulo, true);

        return back()->with('success', "{$modulo->nome_modulo} ativado para {$modulo->cliente->razao_social}.");
    }

    public function recusar(Request $request, ClienteModulo $modulo, LicitacaoNotifier $notifier)
    {
        $data = $request->validate(['observacao_admin' => 'nullable|string|max:1000']);

        $this->decidir($modulo, ClienteModulo::STATUS_RECUSADO, $data['observacao_admin'] ?? null);
        $notifier->notificarDecisao($modulo->cliente, $modulo->nome_modulo, false, $data['observacao_admin'] ?? null);

        return back()->with('success', 'Solicitação recusada. O cliente foi avisado no painel.');
    }

    public function suspender(Request $request, ClienteModulo $modulo)
    {
        $data = $request->validate(['observacao_admin' => 'nullable|string|max:1000']);
        $this->decidir($modulo, ClienteModulo::STATUS_SUSPENSO, $data['observacao_admin'] ?? null);

        return back()->with('success', "{$modulo->nome_modulo} suspenso para {$modulo->cliente->razao_social}.");
    }

    protected function decidir(ClienteModulo $modulo, string $status, ?string $observacao): void
    {
        $modulo->update([
            'status' => $status,
            'observacao_admin' => $observacao,
            'decidido_em' => now(),
            'decidido_por' => Auth::id(),
        ]);
        $modulo->loadMissing('cliente');
    }
}
