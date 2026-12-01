<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cliente extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public const MAX_USERS_PAINEL = 5;

    public function contratos()
    {
        return $this->hasMany(Contrato::class);
    }

    public function faturas()
    {
        return $this->hasMany(Fatura::class);
    }

    public function materiais()
    {
        return $this->hasMany(Material::class);
    }

    public function relatorios()
    {
        return $this->hasMany(Relatorio::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function briefings()
    {
        return $this->hasMany(Briefing::class);
    }

    public function pedidos()
    {
        return $this->hasMany(PedidoServico::class);
    }

    public function clientesFinais()
    {
        return $this->hasMany(ClienteFinal::class);
    }

    public function pedidosClientesFinais()
    {
        return $this->hasMany(PedidoCliente::class);
    }

    public function produtosServicos()
    {
        return $this->hasMany(ProdutoServico::class);
    }

    public function fornecedores()
    {
        return $this->hasMany(Fornecedor::class);
    }

    public function landingPage()
    {
        return $this->hasOne(LandingPage::class);
    }

    public function landingPages()
    {
        return $this->hasMany(LandingPage::class);
    }

    /** Módulos opcionais (com aprovação do Super Admin). */
    public function modulos()
    {
        return $this->hasMany(ClienteModulo::class);
    }

    public function modulo(string $modulo): ?ClienteModulo
    {
        return $this->modulos()->where('modulo', $modulo)->first();
    }

    public function hasModuloAtivo(string $modulo): bool
    {
        return $this->modulos()->where('modulo', $modulo)->ativos()->exists();
    }

    public function licitacaoPerfil()
    {
        return $this->hasOne(LicitacaoPerfil::class);
    }

    public function licitacaoMatches()
    {
        return $this->hasMany(LicitacaoMatch::class);
    }

    public function termosImagem()
    {
        return $this->hasMany(TermoImagem::class);
    }
}
