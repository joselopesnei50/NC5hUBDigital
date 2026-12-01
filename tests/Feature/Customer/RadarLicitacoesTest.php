<?php

namespace Tests\Feature\Customer;

use App\Models\AgentAlert;
use App\Models\Cliente;
use App\Models\ClienteModulo;
use App\Models\Licitacao;
use App\Models\LicitacaoMatch;
use App\Models\LicitacaoPerfil;
use App\Models\User;
use App\Services\Licitacoes\LicitacaoCollector;
use App\Services\Licitacoes\LicitacaoMatcher;
use App\Services\SystemCliente;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RadarLicitacoesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['licitacoes.pausa_ms' => 0, 'licitacoes.tentativas' => 1]);
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- helpers

    protected function novoCliente(string $nome = 'Produtora Teste'): array
    {
        $user = User::factory()->create(['role' => 'cliente']);
        $cliente = Cliente::create(['razao_social' => $nome, 'user_id' => $user->id]);
        $user->update(['cliente_id' => $cliente->id]);

        return [$user->fresh(), $cliente];
    }

    protected function ativarModulo(Cliente $cliente): ClienteModulo
    {
        return ClienteModulo::create([
            'cliente_id' => $cliente->id,
            'modulo' => ClienteModulo::LICITACOES,
            'status' => ClienteModulo::STATUS_ATIVO,
            'solicitado_em' => now(),
            'decidido_em' => now(),
        ]);
    }

    protected function perfil(Cliente $cliente, array $extra = []): LicitacaoPerfil
    {
        return LicitacaoPerfil::create(array_merge([
            'cliente_id' => $cliente->id,
            'palavras_chave' => ['vídeo', 'filmagem'],
            'palavras_excluir' => ['videomonitoramento'],
            'ufs' => ['SP'],
            'alerta_painel' => true,
        ], $extra));
    }

    /** Registro no formato exato da API /v1/contratacoes/proposta do PNCP. */
    protected function registroPncp(array $o = []): array
    {
        $seq = $o['seq'] ?? random_int(1, 99999);

        return [
            'numeroControlePNCP' => $o['numero'] ?? "46634358000177-1-" . str_pad((string) $seq, 6, '0', STR_PAD_LEFT) . '/2026',
            'orgaoEntidade' => ['cnpj' => '46634358000177', 'razaoSocial' => 'MUNICIPIO DE ARARAQUARA', 'poderId' => 'E', 'esferaId' => 'M'],
            'unidadeOrgao' => [
                'ufNome' => 'São Paulo', 'ufSigla' => $o['uf'] ?? 'SP',
                'municipioNome' => $o['municipio'] ?? 'Araraquara', 'codigoIbge' => '3503208',
                'codigoUnidade' => '1', 'nomeUnidade' => 'Secretaria de Comunicação',
            ],
            'anoCompra' => 2026,
            'sequencialCompra' => $seq,
            'numeroCompra' => (string) $seq,
            'objetoCompra' => $o['objeto'] ?? 'Contratação de empresa para FILMAGEM e edição de VIDEOS institucionais',
            'informacaoComplementar' => $o['info'] ?? null,
            'valorTotalEstimado' => array_key_exists('valor', $o) ? $o['valor'] : 85000.50,
            'srp' => false,
            'modalidadeId' => $o['modalidade'] ?? 6,
            'modalidadeNome' => 'Pregão - Eletrônico',
            'situacaoCompraNome' => 'Divulgada no PNCP',
            'dataPublicacaoPncp' => '2026-11-25T09:00:00',
            'dataAberturaProposta' => '2026-11-26T08:00:00',
            'dataEncerramentoProposta' => $o['encerra'] ?? '2026-12-10T10:00:00',
            'linkSistemaOrigem' => 'https://compras.exemplo.gov.br/edital/123',
        ];
    }

    protected bool $pncpForaDoAr = false;

    protected function fakePncp(array $porUf): void
    {
        Http::fake(function (HttpRequest $request) use ($porUf) {
            if ($this->pncpForaDoAr) {
                return Http::response('erro interno', 500);
            }
            if (!str_contains($request->url(), 'pncp.gov.br/api/consulta/v1/contratacoes/proposta')) {
                return Http::response('não esperado', 500);
            }
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);
            $paginas = $porUf[$q['uf']] ?? [];
            $pagina = (int) $q['pagina'];
            if (empty($paginas)) {
                return Http::response('', 204);
            }

            return Http::response([
                'data' => $paginas[$pagina - 1] ?? [],
                'totalRegistros' => array_sum(array_map('count', $paginas)),
                'totalPaginas' => count($paginas),
                'numeroPagina' => $pagina,
                'paginasRestantes' => max(0, count($paginas) - $pagina),
                'empty' => false,
            ]);
        });
    }

    // ------------------------------------------------ solicitação e aprovação

    public function test_cliente_sem_modulo_ve_tela_de_ativacao_e_solicita()
    {
        [$user, $cliente] = $this->novoCliente();
        $this->actingAs($user);

        $this->get(route('customer.licitacoes.index'))
            ->assertOk()
            ->assertSee('Solicitar ativação')
            ->assertSee('pode ter custo adicional');

        $this->post(route('customer.licitacoes.solicitar'), ['mensagem' => 'Fazemos vídeos para prefeituras'])
            ->assertRedirect(route('customer.licitacoes.index'));

        $this->assertDatabaseHas('cliente_modulos', [
            'cliente_id' => $cliente->id,
            'modulo' => 'licitacoes',
            'status' => 'solicitado',
            'mensagem_cliente' => 'Fazemos vídeos para prefeituras',
        ]);

        // Super Admin recebe aviso no sininho dele (cliente sistema)
        $this->assertTrue(AgentAlert::where('cliente_id', SystemCliente::get()->id)->where('tipo', 'licitacoes')->exists());

        $this->get(route('customer.licitacoes.index'))->assertOk()->assertSee('Solicitação enviada');
    }

    public function test_sem_aprovacao_nao_acessa_perfil_nem_radar()
    {
        [$user, $cliente] = $this->novoCliente();
        ClienteModulo::create(['cliente_id' => $cliente->id, 'modulo' => 'licitacoes', 'status' => 'solicitado', 'solicitado_em' => now()]);
        $this->actingAs($user);

        $this->get(route('customer.licitacoes.perfil'))->assertRedirect(route('customer.licitacoes.index'));
        $this->put(route('customer.licitacoes.perfil.update'), ['palavras_chave' => 'video', 'ufs' => ['SP']])
            ->assertRedirect(route('customer.licitacoes.index'));
        $this->assertDatabaseCount('licitacao_perfis', 0);
    }

    public function test_admin_aprova_e_cliente_e_levado_ao_perfil()
    {
        [$user, $cliente] = $this->novoCliente();
        $modulo = ClienteModulo::create(['cliente_id' => $cliente->id, 'modulo' => 'licitacoes', 'status' => 'solicitado', 'solicitado_em' => now()]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.modulos.index'))
            ->assertOk()->assertSee('Produtora Teste')->assertSee('Radar de Licitações')->assertSee('Aprovar');

        $this->actingAs($admin)->post(route('admin.modulos.aprovar', $modulo))->assertRedirect();

        $modulo->refresh();
        $this->assertSame('ativo', $modulo->status);
        $this->assertSame($admin->id, $modulo->decidido_por);
        $this->assertTrue(AgentAlert::where('cliente_id', $cliente->id)->where('titulo', 'like', '%ativado%')->exists());

        $this->actingAs($user)->get(route('customer.licitacoes.index'))->assertRedirect(route('customer.licitacoes.perfil'));
        $this->actingAs($user)->get(route('customer.licitacoes.perfil'))->assertOk()->assertSee('Palavras-chave');
    }

    public function test_recusa_com_motivo_permite_nova_solicitacao_e_suspenso_nao()
    {
        [$user, $cliente] = $this->novoCliente();
        $modulo = ClienteModulo::create(['cliente_id' => $cliente->id, 'modulo' => 'licitacoes', 'status' => 'solicitado', 'solicitado_em' => now()]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.modulos.recusar', $modulo), ['observacao_admin' => 'Fale com o comercial primeiro'])->assertRedirect();
        $this->assertSame('recusado', $modulo->fresh()->status);

        $this->actingAs($user)->get(route('customer.licitacoes.index'))->assertSee('Fale com o comercial primeiro');
        $this->actingAs($user)->post(route('customer.licitacoes.solicitar'))->assertRedirect();
        $this->assertSame('solicitado', $modulo->fresh()->status);

        $modulo->update(['status' => 'suspenso']);
        $this->actingAs($user)->post(route('customer.licitacoes.solicitar'))->assertSessionHas('error');
        $this->assertSame('suspenso', $modulo->fresh()->status);
    }

    public function test_cliente_nao_acessa_rotas_do_admin()
    {
        [$user, $cliente] = $this->novoCliente();
        $modulo = ClienteModulo::create(['cliente_id' => $cliente->id, 'modulo' => 'licitacoes', 'status' => 'solicitado']);

        $this->actingAs($user)->get(route('admin.modulos.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.modulos.aprovar', $modulo))->assertForbidden();
        $this->assertSame('solicitado', $modulo->fresh()->status);
    }

    // ------------------------------------------------------------------ perfil

    public function test_perfil_exige_palavra_chave_e_estado()
    {
        [$user, $cliente] = $this->novoCliente();
        $this->ativarModulo($cliente);
        $this->actingAs($user);

        $this->put(route('customer.licitacoes.perfil.update'), ['palavras_chave' => '', 'ufs' => []])
            ->assertSessionHasErrors(['palavras_chave', 'ufs']);

        $this->put(route('customer.licitacoes.perfil.update'), ['palavras_chave' => 'video', 'ufs' => ['XX']])
            ->assertSessionHasErrors(['ufs.0']);

        $this->put(route('customer.licitacoes.perfil.update'), ['palavras_chave' => 'video', 'ufs' => ['SP'], 'alerta_whatsapp' => 1])
            ->assertSessionHasErrors(['whatsapp_numero']);
    }

    public function test_salvar_perfil_converte_listas_e_valores_e_ja_busca_na_base()
    {
        [$user, $cliente] = $this->novoCliente();
        $this->ativarModulo($cliente);
        app(LicitacaoCollector::class)->gravar($this->registroPncp(['seq' => 10]));

        $this->actingAs($user)->put(route('customer.licitacoes.perfil.update'), [
            'palavras_chave' => "filmagem, Vídeo\naudiovisual, video",
            'palavras_excluir' => 'videomonitoramento',
            'ufs' => ['SP', 'MG'],
            'municipios' => 'Araraquara, São Carlos',
            'modalidades' => ['6', '8'],
            'valor_min' => '1.000,00',
            'valor_max' => '200.000,00',
            'alerta_painel' => 1,
            'alerta_whatsapp' => 0,
        ])->assertRedirect(route('customer.licitacoes.index'))
          ->assertSessionHas('success', fn ($m) => str_contains($m, 'Encontramos 1'));

        $perfil = $cliente->fresh()->licitacaoPerfil;
        $this->assertSame(['filmagem', 'Vídeo', 'audiovisual'], $perfil->palavras_chave);
        $this->assertSame(['SP', 'MG'], $perfil->ufs);
        $this->assertSame(['Araraquara', 'São Carlos'], $perfil->municipios);
        $this->assertSame([6, 8], $perfil->modalidades);
        $this->assertSame('1000.00', (string) $perfil->valor_min);
        $this->assertSame('200000.00', (string) $perfil->valor_max);
        $this->assertSame(1, LicitacaoMatch::where('cliente_id', $cliente->id)->count());
    }

    // ----------------------------------------------------------------- coleta

    public function test_coletor_grava_registro_com_datas_convertidas_e_upsert()
    {
        $collector = app(LicitacaoCollector::class);
        $reg = $this->registroPncp(['seq' => 77]);

        $this->assertTrue($collector->gravar($reg));
        $l = Licitacao::first();
        $this->assertSame('SP', $l->uf);
        $this->assertSame('Araraquara', $l->municipio);
        $this->assertSame('MUNICIPIO DE ARARAQUARA', $l->orgao_nome);
        $this->assertSame('85000.50', (string) $l->valor_estimado);
        // 10:00 em Brasília = 13:00 UTC
        $this->assertSame('2026-12-10 13:00:00', $l->data_encerramento_proposta->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('10/12/2026 10:00', $l->encerramentoLocal()->format('d/m/Y H:i'));
        $this->assertSame('https://pncp.gov.br/app/editais/46634358000177/2026/77', $l->link_pncp);

        // Mesma licitação de novo, sem mudanças: não duplica nem "toca" updated_at
        $antes = $l->updated_at->toDateTimeString();
        Carbon::setTestNow(now()->addHour());
        $collector->gravar($reg);
        $this->assertSame(1, Licitacao::count());
        $this->assertSame($antes, Licitacao::first()->updated_at->toDateTimeString());

        // Mudou o prazo: atualiza e toca updated_at
        $collector->gravar(array_merge($reg, ['dataEncerramentoProposta' => '2026-12-15T10:00:00']));
        $this->assertNotSame($antes, Licitacao::first()->updated_at->toDateTimeString());

        $this->assertFalse($collector->gravar(['numeroControlePNCP' => null, 'objetoCompra' => 'x']));
    }

    public function test_coletor_percorre_paginas_e_aguenta_vazio_e_erro()
    {
        $this->fakePncp([
            'SP' => [
                [$this->registroPncp(['seq' => 1]), $this->registroPncp(['seq' => 2])],
                [$this->registroPncp(['seq' => 3])],
            ],
            'AC' => [],
        ]);

        $resumo = app(LicitacaoCollector::class)->coletar(['SP', 'AC']);

        $this->assertSame(3, $resumo['ufs']['SP']['gravadas']);
        $this->assertSame(2, $resumo['ufs']['SP']['paginas']);
        $this->assertSame(0, $resumo['ufs']['AC']['gravadas']);
        $this->assertNull($resumo['ufs']['AC']['erro']);
        $this->assertSame(3, Licitacao::count());

        Http::assertSent(fn ($r) => str_contains($r->url(), 'tamanhoPagina=50') && str_contains($r->url(), 'dataFinal=20261231'));

        // PNCP fora do ar: não quebra, só registra o erro
        $this->pncpForaDoAr = true;
        $resumo = app(LicitacaoCollector::class)->coletar(['SP']);
        $this->assertSame(0, $resumo['ufs']['SP']['gravadas']);
        $this->assertNotNull($resumo['ufs']['SP']['erro']);
        $this->assertSame(3, Licitacao::count());
    }

    public function test_so_coleta_estados_de_clientes_com_modulo_ativo()
    {
        [, $ativo] = $this->novoCliente('Ativo');
        $this->ativarModulo($ativo);
        $this->perfil($ativo, ['ufs' => ['SP', 'mg']]);

        [, $pendente] = $this->novoCliente('Pendente');
        ClienteModulo::create(['cliente_id' => $pendente->id, 'modulo' => 'licitacoes', 'status' => 'solicitado']);
        $this->perfil($pendente, ['ufs' => ['RJ']]);

        $this->assertSame(['MG', 'SP'], app(LicitacaoCollector::class)->ufsNecessarias());
    }

    // ------------------------------------------------------------- cruzamento

    public function test_matcher_aplica_palavras_acentos_exclusoes_e_filtros()
    {
        [, $cliente] = $this->novoCliente();
        $this->ativarModulo($cliente);
        $perfil = $this->perfil($cliente, [
            'municipios' => ['araraquara', 'São Carlos'],
            'modalidades' => [6, 8],
            'valor_max' => 100000,
        ]);
        $c = app(LicitacaoCollector::class);

        $c->gravar($this->registroPncp(['seq' => 1, 'objeto' => 'Produção de VÍDEOS institucionais']));                  // casa (acento/plural)
        $c->gravar($this->registroPncp(['seq' => 2, 'objeto' => 'Serviço de videomonitoramento urbano']));              // excluída
        $c->gravar($this->registroPncp(['seq' => 3, 'objeto' => 'Aquisição de material de limpeza']));                  // sem palavra
        $c->gravar($this->registroPncp(['seq' => 4, 'objeto' => 'Filmagem de eventos', 'municipio' => 'Campinas']));    // cidade fora
        $c->gravar($this->registroPncp(['seq' => 5, 'objeto' => 'Filmagem de eventos', 'uf' => 'MG']));                // estado fora
        $c->gravar($this->registroPncp(['seq' => 6, 'objeto' => 'Filmagem de eventos', 'valor' => 500000]));           // acima do valor
        $c->gravar($this->registroPncp(['seq' => 7, 'objeto' => 'Filmagem de eventos', 'valor' => null]));             // sigiloso: entra
        $c->gravar($this->registroPncp(['seq' => 8, 'objeto' => 'Filmagem de eventos', 'modalidade' => 12]));          // modalidade fora
        $c->gravar($this->registroPncp(['seq' => 9, 'objeto' => 'Filmagem de eventos', 'encerra' => '2026-11-20T10:00:00'])); // encerrada
        $c->gravar($this->registroPncp(['seq' => 10, 'objeto' => 'Gestão de mídia', 'info' => 'inclui edição de video', 'municipio' => 'SÃO CARLOS'])); // via info complementar

        $novos = app(LicitacaoMatcher::class)->processarPerfil($perfil);

        $seqs = $novos->map(fn ($m) => $m->licitacao->sequencial_compra)->sort()->values()->all();
        $this->assertSame([1, 7, 10], $seqs);
        $this->assertSame(['video'], LicitacaoMatch::whereHas('licitacao', fn ($q) => $q->where('sequencial_compra', 1))->first()->termos_encontrados);

        // Segunda rodada não duplica
        $this->assertCount(0, app(LicitacaoMatcher::class)->processarPerfil($perfil->fresh()));
        $this->assertSame(3, LicitacaoMatch::count());
    }

    public function test_comando_sync_ponta_a_ponta_com_aviso_no_painel()
    {
        [, $cliente] = $this->novoCliente();
        $this->ativarModulo($cliente);
        $this->perfil($cliente);

        $this->fakePncp(['SP' => [[
            $this->registroPncp(['seq' => 1, 'objeto' => 'Filmagem aérea com drone', 'encerra' => '2026-12-02T18:00:00']),
            $this->registroPncp(['seq' => 2, 'objeto' => 'Compra de cadeiras']),
        ]]]);

        $this->artisan('licitacoes:sync')
            ->expectsOutputToContain('Coletando no PNCP: SP')
            ->expectsOutputToContain('Clientes com licitações novas: 1')
            ->assertSuccessful();

        Http::assertSent(fn ($r) => str_contains($r->url(), 'uf=SP'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'uf=RJ'));

        $this->assertSame(1, LicitacaoMatch::where('cliente_id', $cliente->id)->count());
        $this->assertNotNull(LicitacaoMatch::first()->notificado_em);

        $alerta = AgentAlert::where('cliente_id', $cliente->id)->where('tipo', 'licitacoes')->latest('id')->first();
        $this->assertNotNull($alerta);
        $this->assertSame('1 licitação nova no seu radar', $alerta->titulo);
        $this->assertSame('atencao', $alerta->severidade); // encerra em até 3 dias
        $this->assertStringContainsString('Filmagem aérea com drone', $alerta->mensagem);

        // Rodar de novo não gera aviso repetido
        $this->artisan('licitacoes:sync')->expectsOutputToContain('Clientes com licitações novas: 0')->assertSuccessful();
        $this->assertSame(1, AgentAlert::where('cliente_id', $cliente->id)->where('tipo', 'licitacoes')->count());
    }

    public function test_limpeza_apaga_encerradas_antigas_mas_preserva_acompanhadas()
    {
        [, $cliente] = $this->novoCliente();
        $c = app(LicitacaoCollector::class);
        $c->gravar($this->registroPncp(['seq' => 1, 'encerra' => '2026-07-01T10:00:00']));
        $c->gravar($this->registroPncp(['seq' => 2, 'encerra' => '2026-07-01T10:00:00']));
        $c->gravar($this->registroPncp(['seq' => 3, 'encerra' => '2026-12-20T10:00:00']));
        LicitacaoMatch::create(['cliente_id' => $cliente->id, 'licitacao_id' => Licitacao::where('sequencial_compra', 2)->value('id'), 'status' => 'participando']);

        $this->assertSame(1, $c->limparAntigas());
        $this->assertEqualsCanonicalizing([2, 3], Licitacao::pluck('sequencial_compra')->all());
    }

    // ------------------------------------------------------------------ radar

    public function test_radar_lista_por_prazo_muda_status_e_isola_clientes()
    {
        [$user, $cliente] = $this->novoCliente();
        $this->ativarModulo($cliente);
        $this->perfil($cliente);
        $c = app(LicitacaoCollector::class);
        $c->gravar($this->registroPncp(['seq' => 1, 'objeto' => 'Filmagem com prazo longo', 'encerra' => '2026-12-28T10:00:00']));
        $c->gravar($this->registroPncp(['seq' => 2, 'objeto' => 'Filmagem com prazo curto', 'encerra' => '2026-12-03T10:00:00']));
        app(LicitacaoMatcher::class)->processarTodos();

        $resp = $this->actingAs($user)->get(route('customer.licitacoes.index'))->assertOk();
        $resp->assertSeeInOrder(['Filmagem com prazo curto', 'Filmagem com prazo longo']);
        $resp->assertSee('Ver edital no PNCP');
        $resp->assertSee('03/12/2026 10:00');

        $match = LicitacaoMatch::whereHas('licitacao', fn ($q) => $q->where('sequencial_compra', 1))->first();
        $this->actingAs($user)->patch(route('customer.licitacoes.status', $match), ['status' => 'participando'])->assertRedirect();
        $this->assertSame('participando', $match->fresh()->status);

        $this->actingAs($user)->patch(route('customer.licitacoes.status', $match), ['status' => 'descartada']);
        $this->actingAs($user)->get(route('customer.licitacoes.index'))->assertDontSee('Filmagem com prazo longo');
        $this->actingAs($user)->get(route('customer.licitacoes.index', ['status' => 'descartada']))->assertSee('Filmagem com prazo longo');

        $this->actingAs($user)->patch(route('customer.licitacoes.status', $match), ['status' => 'invalido'])->assertSessionHasErrors('status');

        // Outro cliente não mexe no radar alheio
        [$outro, $outroCliente] = $this->novoCliente('Outra Empresa');
        $this->ativarModulo($outroCliente);
        $this->actingAs($outro)->patch(route('customer.licitacoes.status', $match), ['status' => 'interesse'])->assertNotFound();
        $this->assertSame('descartada', $match->fresh()->status);
    }

    public function test_dias_para_encerrar_conta_dias_de_calendario_em_brasilia()
    {
        // Agora: 01/12/2026 12:00 UTC = 09:00 em Brasília
        $c = app(LicitacaoCollector::class);
        $c->gravar($this->registroPncp(['seq' => 1, 'encerra' => '2026-12-01T23:59:00']));
        $c->gravar($this->registroPncp(['seq' => 2, 'encerra' => '2026-12-02T06:00:00']));
        $c->gravar($this->registroPncp(['seq' => 3, 'encerra' => '2026-12-05T10:00:00']));

        $dias = Licitacao::orderBy('sequencial_compra')->get()->map->diasParaEncerrar()->all();
        $this->assertSame([0, 1, 4], $dias);
    }

    public function test_menu_do_cliente_tem_radar()
    {
        [$user] = $this->novoCliente();
        $this->actingAs($user)->get(route('customer.licitacoes.index'))->assertSee('Radar de Licitações');
        $this->actingAs($user)->get(route('customer.index'))->assertSee(route('customer.licitacoes.index'), false);
    }
}
