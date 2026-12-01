<?php

namespace App\Console\Commands;

use App\Models\Cliente;
use App\Services\Licitacoes\LicitacaoCollector;
use App\Services\Licitacoes\LicitacaoMatcher;
use App\Services\Licitacoes\LicitacaoNotifier;
use Illuminate\Console\Command;
use Throwable;

class SyncLicitacoes extends Command
{
    protected $signature = 'licitacoes:sync
                            {--uf=* : Coletar só estes estados (ex.: --uf=SP --uf=MG)}
                            {--sem-coleta : Não consultar o PNCP, só cruzar com o que já está na base}
                            {--sem-aviso : Não enviar avisos (painel/WhatsApp)}';

    protected $description = 'Radar de Licitações: coleta licitações abertas no PNCP, cruza com o perfil de cada cliente e avisa sobre as novas.';

    public function handle(LicitacaoCollector $collector, LicitacaoMatcher $matcher, LicitacaoNotifier $notifier): int
    {
        if (!$this->option('sem-coleta')) {
            $ufs = array_map('strtoupper', (array) $this->option('uf')) ?: $collector->ufsNecessarias();

            if (empty($ufs)) {
                $this->info('Nenhum cliente com o Radar de Licitações ativo e perfil configurado.');
            } else {
                $this->info('Coletando no PNCP: ' . implode(', ', $ufs));
                $resumo = $collector->coletar($ufs, function (string $uf, array $r) {
                    $linha = "  {$uf}: {$r['gravadas']} licitações em {$r['paginas']} página(s)";
                    $r['erro'] ? $this->warn($linha . " — interrompido: {$r['erro']}") : $this->line($linha);
                });
                $this->info("Total coletado: {$resumo['total']}");
            }

            $apagadas = $collector->limparAntigas();
            if ($apagadas > 0) {
                $this->line("Limpeza: {$apagadas} licitações encerradas antigas removidas.");
            }
        }

        $novos = $matcher->processarTodos();
        $this->info('Clientes com licitações novas: ' . count($novos));

        foreach ($novos as $clienteId => $matches) {
            $this->line("  cliente #{$clienteId}: {$matches->count()} nova(s)");
            if ($this->option('sem-aviso')) {
                continue;
            }
            try {
                if ($cliente = Cliente::find($clienteId)) {
                    $notifier->notificarNovas($cliente, $matches);
                }
            } catch (Throwable $e) {
                $this->warn("  falha ao avisar cliente #{$clienteId}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
