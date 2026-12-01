<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Módulo opcional de um cliente, ativado mediante aprovação do Super Admin.
 * Fluxo: cliente solicita -> admin aprova (ativo) ou recusa; admin pode suspender.
 */
class ClienteModulo extends Model
{
    public const LICITACOES = 'licitacoes';

    public const STATUS_SOLICITADO = 'solicitado';
    public const STATUS_ATIVO = 'ativo';
    public const STATUS_RECUSADO = 'recusado';
    public const STATUS_SUSPENSO = 'suspenso';

    /** Módulos que exigem aprovação, com o nome exibido nas telas. */
    public const MODULOS = [
        self::LICITACOES => 'Radar de Licitações',
    ];

    protected $table = 'cliente_modulos';

    protected $fillable = [
        'cliente_id',
        'modulo',
        'status',
        'mensagem_cliente',
        'observacao_admin',
        'solicitado_em',
        'decidido_em',
        'decidido_por',
    ];

    protected $casts = [
        'solicitado_em' => 'datetime',
        'decidido_em' => 'datetime',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function decisor()
    {
        return $this->belongsTo(User::class, 'decidido_por');
    }

    public function scopeAtivos(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_ATIVO);
    }

    public function isAtivo(): bool
    {
        return $this->status === self::STATUS_ATIVO;
    }

    public function getNomeModuloAttribute(): string
    {
        return self::MODULOS[$this->modulo] ?? $this->modulo;
    }

    public function getStatusLabelAttribute(): string
    {
        return [
            self::STATUS_SOLICITADO => 'Aguardando aprovação',
            self::STATUS_ATIVO => 'Ativo',
            self::STATUS_RECUSADO => 'Recusado',
            self::STATUS_SUSPENSO => 'Suspenso',
        ][$this->status] ?? $this->status;
    }
}
