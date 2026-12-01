<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Radar de Licitações + controle genérico de módulos por cliente.
 *
 * - cliente_modulos: o cliente solicita um módulo e o Super Admin aprova
 *   (módulos que podem ter custo extra de serviço).
 * - licitacoes: base única coletada do PNCP (compartilhada entre clientes).
 * - licitacao_perfis: o que cada cliente quer encontrar.
 * - licitacao_matches: licitações que casaram com o perfil de um cliente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cliente_modulos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->string('modulo', 60);
            // solicitado | ativo | recusado | suspenso
            $table->string('status', 20)->default('solicitado');
            $table->text('mensagem_cliente')->nullable();
            $table->text('observacao_admin')->nullable();
            $table->timestamp('solicitado_em')->nullable();
            $table->timestamp('decidido_em')->nullable();
            $table->foreignId('decidido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cliente_id', 'modulo']);
            $table->index(['modulo', 'status']);
        });

        Schema::create('licitacoes', function (Blueprint $table) {
            $table->id();
            $table->string('numero_controle_pncp', 80)->unique();
            $table->string('orgao_cnpj', 20)->nullable();
            $table->string('orgao_nome')->nullable();
            $table->string('unidade_nome')->nullable();
            $table->char('uf', 2)->nullable();
            $table->string('municipio', 120)->nullable();
            $table->string('codigo_ibge', 10)->nullable();
            $table->unsignedSmallInteger('modalidade_id')->nullable();
            $table->string('modalidade_nome', 80)->nullable();
            $table->string('numero_compra', 60)->nullable();
            $table->unsignedSmallInteger('ano_compra')->nullable();
            $table->unsignedInteger('sequencial_compra')->nullable();
            $table->text('objeto');
            $table->text('informacao_complementar')->nullable();
            $table->decimal('valor_estimado', 16, 2)->nullable();
            $table->boolean('srp')->default(false);
            $table->string('situacao_nome', 80)->nullable();
            $table->timestamp('data_publicacao')->nullable();
            $table->timestamp('data_abertura_proposta')->nullable();
            $table->timestamp('data_encerramento_proposta')->nullable();
            $table->string('link_sistema_origem', 500)->nullable();
            $table->timestamp('coletado_em')->nullable();
            $table->timestamps();

            $table->index(['uf', 'data_encerramento_proposta']);
            $table->index('data_encerramento_proposta');
            $table->index('updated_at');
        });

        Schema::create('licitacao_perfis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->unique()->constrained('clientes')->cascadeOnDelete();
            $table->json('palavras_chave');
            $table->json('palavras_excluir')->nullable();
            $table->json('ufs');
            $table->json('municipios')->nullable();
            $table->json('modalidades')->nullable();
            $table->decimal('valor_min', 16, 2)->nullable();
            $table->decimal('valor_max', 16, 2)->nullable();
            $table->boolean('alerta_painel')->default(true);
            $table->boolean('alerta_whatsapp')->default(false);
            $table->string('whatsapp_numero', 20)->nullable();
            $table->timestamp('analisado_ate')->nullable();
            $table->timestamps();
        });

        Schema::create('licitacao_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('licitacao_id')->constrained('licitacoes')->cascadeOnDelete();
            // nova | interesse | participando | descartada
            $table->string('status', 20)->default('nova');
            $table->json('termos_encontrados')->nullable();
            $table->text('anotacao')->nullable();
            $table->timestamp('notificado_em')->nullable();
            $table->timestamps();

            $table->unique(['cliente_id', 'licitacao_id']);
            $table->index(['cliente_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('licitacao_matches');
        Schema::dropIfExists('licitacao_perfis');
        Schema::dropIfExists('licitacoes');
        Schema::dropIfExists('cliente_modulos');
    }
};
