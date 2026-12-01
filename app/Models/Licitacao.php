<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Licitação coletada do PNCP. Base compartilhada entre todos os clientes;
 * o vínculo com cada cliente fica em LicitacaoMatch.
 */
class Licitacao extends Model
{
    protected $table = 'licitacoes';

    protected $guarded = ['id'];

    protected $casts = [
        'valor_estimado' => 'decimal:2',
        'srp' => 'boolean',
        'data_publicacao' => 'datetime',
        'data_abertura_proposta' => 'datetime',
        'data_encerramento_proposta' => 'datetime',
        'coletado_em' => 'datetime',
    ];

    public function matches()
    {
        return $this->hasMany(LicitacaoMatch::class);
    }

    /** Ainda recebendo propostas (ou sem data de encerramento informada). */
    public function scopeAbertas(Builder $q): Builder
    {
        return $q->where(function ($w) {
            $w->whereNull('data_encerramento_proposta')
              ->orWhere('data_encerramento_proposta', '>=', now());
        });
    }

    /** Página pública do edital no PNCP. */
    public function getLinkPncpAttribute(): ?string
    {
        if (!$this->orgao_cnpj || !$this->ano_compra || !$this->sequencial_compra) {
            return null;
        }

        return rtrim(config('licitacoes.pncp_portal_url'), '/')
            . "/{$this->orgao_cnpj}/{$this->ano_compra}/{$this->sequencial_compra}";
    }

    /** Encerramento no horário de Brasília (o banco guarda em UTC). */
    public function encerramentoLocal(): ?Carbon
    {
        return $this->data_encerramento_proposta?->copy()->timezone(config('licitacoes.timezone_origem'));
    }

    /**
     * Dias de calendário (horário de Brasília) até o encerramento:
     * 0 = encerra hoje, 1 = amanhã, negativo = já passou o dia.
     */
    public function diasParaEncerrar(): ?int
    {
        if (!$this->data_encerramento_proposta) {
            return null;
        }

        $tz = config('licitacoes.timezone_origem');
        $hoje = now($tz)->startOfDay();
        $dia = $this->encerramentoLocal()->copy()->startOfDay();

        return (int) $hoje->diffInDays($dia, false);
    }

    public function isEncerrada(): bool
    {
        return $this->data_encerramento_proposta !== null && $this->data_encerramento_proposta->isPast();
    }
}
