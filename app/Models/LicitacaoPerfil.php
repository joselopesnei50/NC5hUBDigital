<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** O que um cliente quer encontrar no Radar de Licitações. */
class LicitacaoPerfil extends Model
{
    protected $table = 'licitacao_perfis';

    protected $fillable = [
        'cliente_id',
        'palavras_chave',
        'palavras_excluir',
        'ufs',
        'municipios',
        'modalidades',
        'valor_min',
        'valor_max',
        'alerta_painel',
        'alerta_whatsapp',
        'whatsapp_numero',
        'analisado_ate',
    ];

    protected $casts = [
        'palavras_chave' => 'array',
        'palavras_excluir' => 'array',
        'ufs' => 'array',
        'municipios' => 'array',
        'modalidades' => 'array',
        'valor_min' => 'decimal:2',
        'valor_max' => 'decimal:2',
        'alerta_painel' => 'boolean',
        'alerta_whatsapp' => 'boolean',
        'analisado_ate' => 'datetime',
    ];

    public function cliente()
    {
        return $this->belongsTo(Cliente::class);
    }
}
