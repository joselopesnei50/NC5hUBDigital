<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h2 class="font-bold text-2xl text-[#0A1128] leading-tight tracking-tight">Radar de Licitações</h2>
                <p class="text-sm text-[#8A8F9C] mt-1">
                    Buscando: <span class="font-semibold text-[#0A1128]">{{ implode(', ', array_slice($perfil->palavras_chave ?? [], 0, 6)) }}{{ count($perfil->palavras_chave ?? []) > 6 ? '…' : '' }}</span>
                    em <span class="font-semibold text-[#0A1128]">{{ implode(', ', $perfil->ufs ?? []) }}</span>
                </p>
            </div>
            <a href="{{ route('customer.licitacoes.perfil') }}" class="bg-white border border-gray-200 hover:border-[#0A1128] text-[#0A1128] px-5 py-2.5 rounded-xl text-sm font-bold transition-colors w-fit flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                Editar perfil de busca
            </a>
        </div>
    </x-slot>

    @include('customer.licitacoes._flash')

    @php
        $abas = [
            'ativas' => ['Em aberto', ($contagem['nova'] ?? 0) + ($contagem['interesse'] ?? 0) + ($contagem['participando'] ?? 0)],
            'nova' => ['Novas', $contagem['nova'] ?? 0],
            'interesse' => ['Tenho interesse', $contagem['interesse'] ?? 0],
            'participando' => ['Vou participar', $contagem['participando'] ?? 0],
            'descartada' => ['Descartadas', $contagem['descartada'] ?? 0],
        ];
        $brl = fn ($v) => $v === null ? 'Sigiloso / não informado' : 'R$ ' . number_format((float) $v, 2, ',', '.');
    @endphp

    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 mb-6">
        <div class="flex items-center gap-2 flex-wrap">
            @foreach($abas as $chave => [$rotulo, $qtd])
                <a href="{{ route('customer.licitacoes.index', array_filter(['status' => $chave, 'q' => $busca ?: null, 'encerradas' => $incluirEncerradas ? 1 : null])) }}"
                   class="px-3 py-1.5 rounded-full text-xs font-bold border transition-colors {{ $status === $chave ? 'bg-[#0A1128] text-white border-[#0A1128]' : 'bg-white text-[#8A8F9C] border-gray-200 hover:border-[#0A1128]' }}">
                    {{ $rotulo }} <span class="opacity-70">{{ $qtd }}</span>
                </a>
            @endforeach
        </div>
        <form method="GET" class="flex items-center gap-2 flex-wrap">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="search" name="q" value="{{ $busca }}" placeholder="Buscar no radar…"
                   class="rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-[#0A1128] focus:ring-[#0A1128] focus:outline-none text-sm w-full sm:w-56">
            <label class="flex items-center gap-2 text-xs font-semibold text-[#8A8F9C]">
                <input type="checkbox" name="encerradas" value="1" onchange="this.form.submit()" class="rounded text-[#FF7A1A] focus:ring-[#FF7A1A]" @checked($incluirEncerradas)>
                Mostrar encerradas
            </label>
        </form>
    </div>

    <div class="space-y-4">
        @forelse($matches as $match)
            @php
                $l = $match->licitacao;
                $dias = $l->diasParaEncerrar();
                $encerra = $l->encerramentoLocal();
                $urgente = $dias !== null && $dias >= 0 && $dias <= 3;
            @endphp
            <article class="bg-white border {{ $urgente && !$l->isEncerrada() ? 'border-[#FF7A1A]/40' : 'border-gray-200' }} rounded-2xl p-5 shadow-sm">
                <div class="flex flex-col md:flex-row md:items-start gap-4">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap mb-2">
                            @if($match->status === 'nova')
                                <span class="text-[10px] font-bold uppercase tracking-wider bg-[#FF7A1A] text-white px-2 py-0.5 rounded-md">Nova</span>
                            @elseif($match->status === 'interesse')
                                <span class="text-[10px] font-bold uppercase tracking-wider bg-sky-100 text-sky-800 px-2 py-0.5 rounded-md">Tenho interesse</span>
                            @elseif($match->status === 'participando')
                                <span class="text-[10px] font-bold uppercase tracking-wider bg-emerald-100 text-emerald-800 px-2 py-0.5 rounded-md">Vou participar</span>
                            @else
                                <span class="text-[10px] font-bold uppercase tracking-wider bg-gray-100 text-gray-600 px-2 py-0.5 rounded-md">Descartada</span>
                            @endif
                            <span class="text-xs font-semibold text-[#64748B]">{{ $l->modalidade_nome }}</span>
                            <span class="text-xs text-[#8A8F9C]">·</span>
                            <span class="text-xs font-semibold text-[#64748B]">{{ $l->municipio }}/{{ $l->uf }}</span>
                        </div>

                        <h3 class="text-[15px] font-bold text-[#0A1128] leading-snug" title="{{ $l->objeto }}">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $l->objeto), 260) }}</h3>
                        <p class="text-sm text-[#64748B] mt-1">{{ $l->orgao_nome }}@if($l->unidade_nome && $l->unidade_nome !== $l->orgao_nome) — {{ $l->unidade_nome }}@endif</p>

                        @if(!empty($match->termos_encontrados))
                            <div class="flex items-center gap-1.5 flex-wrap mt-3">
                                <span class="text-[11px] text-[#8A8F9C]">Encontrado por:</span>
                                @foreach($match->termos_encontrados as $termo)
                                    <span class="text-[11px] font-semibold bg-[#F4F5F7] text-[#0A1128] px-2 py-0.5 rounded-md">{{ $termo }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="md:w-56 shrink-0 md:text-right space-y-1">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#8A8F9C]">Valor estimado</p>
                        <p class="text-sm font-bold text-[#0A1128]">{{ $brl($l->valor_estimado) }}</p>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#8A8F9C] pt-2">Propostas até</p>
                        @if($encerra)
                            <p class="text-sm font-bold {{ $l->isEncerrada() ? 'text-gray-400' : ($urgente ? 'text-[#E5651A]' : 'text-[#0A1128]') }}">
                                {{ $encerra->format('d/m/Y H:i') }}
                            </p>
                            <p class="text-xs {{ $urgente ? 'text-[#E5651A] font-bold' : 'text-[#8A8F9C]' }}">
                                @if($l->isEncerrada()) Encerrada
                                @elseif($dias === 0) Encerra hoje
                                @elseif($dias === 1) Encerra amanhã
                                @else Faltam {{ $dias }} dias
                                @endif
                            </p>
                        @else
                            <p class="text-sm text-[#8A8F9C]">Não informado</p>
                        @endif
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-4 pt-4 border-t border-gray-100">
                    <div class="flex items-center gap-3 flex-wrap">
                        @if($l->link_pncp)
                            <a href="{{ $l->link_pncp }}" target="_blank" rel="noopener" class="text-sm font-bold text-[#0A1128] hover:text-[#FF7A1A] inline-flex items-center gap-1">
                                Ver edital no PNCP
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            </a>
                        @endif
                        @if($l->link_sistema_origem)
                            <a href="{{ $l->link_sistema_origem }}" target="_blank" rel="noopener" class="text-sm font-semibold text-[#64748B] hover:text-[#FF7A1A]">Sistema do órgão</a>
                        @endif
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        @foreach(['interesse' => 'Tenho interesse', 'participando' => 'Vou participar', 'descartada' => 'Descartar'] as $novo => $rotulo)
                            @if($match->status !== $novo)
                                <form method="POST" action="{{ route('customer.licitacoes.status', $match) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $novo }}">
                                    <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors
                                        {{ $novo === 'descartada' ? 'border-gray-200 text-[#8A8F9C] hover:border-red-300 hover:text-red-600' : 'border-gray-200 text-[#0A1128] hover:border-[#0A1128]' }}">
                                        {{ $rotulo }}
                                    </button>
                                </form>
                            @endif
                        @endforeach
                        @if($match->status === 'descartada')
                            <form method="POST" action="{{ route('customer.licitacoes.status', $match) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="nova">
                                <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-bold border border-gray-200 text-[#0A1128] hover:border-[#0A1128]">Restaurar</button>
                            </form>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="bg-white border border-dashed border-gray-300 rounded-2xl p-10 text-center">
                <p class="font-bold text-[#0A1128]">Nenhuma licitação por aqui ainda</p>
                <p class="text-sm text-[#8A8F9C] mt-1 max-w-md mx-auto">
                    O radar busca no PNCP 3 vezes ao dia. Se demorar a aparecer algo, experimente acrescentar sinônimos
                    nas palavras-chave ou mais estados no seu perfil.
                </p>
            </div>
        @endforelse
    </div>

    <div class="mt-6">{{ $matches->links() }}</div>

    <p class="text-xs text-[#8A8F9C] mt-6">
        Fonte: Portal Nacional de Contratações Públicas (PNCP). Confira sempre o edital oficial antes de participar.
    </p>
</x-app-layout>
