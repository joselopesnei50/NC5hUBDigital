<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Licitação que casou com o perfil de um cliente. */
class LicitacaoMatch extends Model
{
    public const STATUS = [
        'nova' => 'Nova',
        'interesse' => 'Tenho interesse',
        'participando' => 'Vou participar',
        'descartada' => 'Descartada',
    ];

    protected $table = 'licitacao_matches';

    protected $fillable = [
        'cliente_id',
        'licitacao_id',
        'status',
        'termos_encontrados',
        'anotacao',
        'notificado_em',
    ];

    protected $casts = [
        'termos_encontrados' => 'array',
        'notificado_em' => 'datetime',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }

    public function licitacao()
    {
        return $this->belongsTo(Licitacao::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }
}
