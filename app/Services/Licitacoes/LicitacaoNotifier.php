<?php

namespace App\Services\Licitacoes;

use App\Models\AgentAlert;
use App\Models\Cliente;
use App\Models\LicitacaoMatch;
use App\Models\WhatsappInstance;
use App\Services\SystemCliente;
use App\Services\WhatsappSenderService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Avisa o cliente sobre licitações novas no radar: sininho do painel e,
 * se ele quiser, WhatsApp. Também avisa o Super Admin sobre solicitações.
 */
class LicitacaoNotifier
{
    public function __construct(protected WhatsappSenderService $sender) {}

    /** @param Collection<int, LicitacaoMatch> $matches */
    public function notificarNovas(Cliente $cliente, Collection $matches): void
    {
        if ($matches->isEmpty()) {
            return;
        }

        $perfil = $cliente->licitacaoPerfil;
        $matches->loadMissing('licitacao');
        $ordenadas = $matches->sortBy(fn ($m) => $m->licitacao->data_encerramento_proposta?->timestamp ?? PHP_INT_MAX)->values();
        $urgentes = $ordenadas->filter(fn ($m) => ($d = $m->licitacao->diasParaEncerrar()) !== null && $d <= 3)->count();
        $total = $ordenadas->count();

        $titulo = $total === 1 ? '1 licitação nova no seu radar' : "{$total} licitações novas no seu radar";
        $linhas = $ordenadas->take(3)->map(fn ($m) => '• ' . $this->resumo($m))->all();
        if ($total > 3) {
            $linhas[] = '…e mais ' . ($total - 3) . '.';
        }
        if ($urgentes > 0) {
            array_unshift($linhas, $urgentes === 1 ? '⚠️ 1 delas encerra em até 3 dias.' : "⚠️ {$urgentes} delas encerram em até 3 dias.");
        }

        if (!$perfil || $perfil->alerta_painel) {
            $this->alertaPainel($cliente->id, $urgentes > 0 ? 'atencao' : 'info', $titulo, implode("\n", $linhas), [
                'match_ids' => $ordenadas->pluck('id')->all(),
                'url' => route('customer.licitacoes.index'),
            ]);
        }

        if ($perfil && $perfil->alerta_whatsapp && $perfil->whatsapp_numero) {
            $mensagem = "📋 *Radar de Licitações — NC5*\n\n{$titulo}\n\n" . implode("\n", $linhas)
                . "\n\nVeja no painel: " . route('customer.licitacoes.index');
            $this->whatsapp($cliente->id, $perfil->whatsapp_numero, $mensagem);
        }

        LicitacaoMatch::whereIn('id', $ordenadas->pluck('id'))->update(['notificado_em' => now()]);
    }

    /** Avisa o Super Admin (sininho do admin) que um cliente pediu um módulo. */
    public function notificarSolicitacao(Cliente $cliente, string $nomeModulo): void
    {
        try {
            $sistemaId = SystemCliente::get()->id;
        } catch (Throwable $e) {
            return;
        }

        $nome = $cliente->razao_social ?: ($cliente->nome_fantasia ?? "Cliente #{$cliente->id}");
        $this->alertaPainel($sistemaId, 'atencao', "Solicitação de módulo: {$nomeModulo}",
            "{$nome} pediu a ativação do {$nomeModulo}. Aprove ou recuse em Aprovar Módulos.",
            ['cliente_id' => $cliente->id, 'url' => route('admin.modulos.index')]);
    }

    /** Avisa o cliente da decisão do Super Admin. */
    public function notificarDecisao(Cliente $cliente, string $nomeModulo, bool $aprovado, ?string $observacao = null): void
    {
        $titulo = $aprovado ? "{$nomeModulo} ativado" : "{$nomeModulo}: solicitação não aprovada";
        $mensagem = $aprovado
            ? 'Configure seu perfil de busca (palavras-chave e estados) para começar a receber licitações.'
            : 'A NC5 não aprovou a ativação neste momento.' . ($observacao ? " Motivo: {$observacao}" : '');

        $this->alertaPainel($cliente->id, 'info', $titulo, $mensagem, ['url' => route('customer.licitacoes.index')]);
    }

    protected function resumo(LicitacaoMatch $m): string
    {
        $l = $m->licitacao;
        $objeto = mb_strimwidth(preg_replace('/\s+/', ' ', $l->objeto), 0, 90, '…');
        $local = trim(($l->municipio ?? '') . '/' . ($l->uf ?? ''), '/');
        $prazo = $l->encerramentoLocal() ? ' — até ' . $l->encerramentoLocal()->format('d/m H:i') : '';

        return "{$objeto} ({$local}){$prazo}";
    }

    protected function alertaPainel(int $clienteId, string $severidade, string $titulo, string $mensagem, array $detalhes = []): void
    {
        try {
            AgentAlert::create([
                'cliente_id' => $clienteId,
                'tipo' => 'licitacoes',
                'severidade' => $severidade,
                'titulo' => mb_substr($titulo, 0, 255),
                'mensagem' => $mensagem,
                'detalhes' => $detalhes,
            ]);
        } catch (Throwable $e) {
            Log::warning('Radar de Licitações: falha ao gravar alerta', ['cliente_id' => $clienteId, 'erro' => $e->getMessage()]);
        }
    }

    /** Envia pela instância do próprio cliente; se não houver, pela da NC5. */
    protected function whatsapp(int $clienteId, string $numero, string $mensagem): void
    {
        try {
            $digitos = preg_replace('/\D+/', '', $numero);
            if (strlen($digitos) === 10 || strlen($digitos) === 11) {
                $digitos = '55' . $digitos;
            }
            if (strlen($digitos) < 12) {
                return;
            }

            $ids = [$clienteId];
            try {
                $ids[] = SystemCliente::get()->id;
            } catch (Throwable) {
            }

            foreach ($ids as $id) {
                $instancia = WhatsappInstance::where('cliente_id', $id)->where('status', 'open')->first();
                if ($instancia && $this->sender->isInstanceReady($instancia)) {
                    $this->sender->sendText($instancia, $digitos, $mensagem);
                    return;
                }
            }
        } catch (Throwable $e) {
            Log::warning('Radar de Licitações: falha no WhatsApp', ['cliente_id' => $clienteId, 'erro' => $e->getMessage()]);
        }
    }
}
