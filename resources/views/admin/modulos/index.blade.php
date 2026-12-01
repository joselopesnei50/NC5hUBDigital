<x-admin-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-bold text-2xl text-[#0A1128] leading-tight tracking-tight">Solicitações de Módulos</h2>
            <p class="text-sm text-[#8A8F9C] mt-1">Módulos opcionais que os clientes pediram para ativar. Podem ter custo extra de serviço.</p>
        </div>
    </x-slot>

    @if(session('success'))
        <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 font-medium">{{ session('success') }}</div>
    @endif

    <div class="mb-6 flex items-center gap-2 flex-wrap">
        @foreach(['' => 'Todos', 'solicitado' => 'Pendentes', 'ativo' => 'Ativos', 'recusado' => 'Recusados', 'suspenso' => 'Suspensos'] as $v => $l)
            <a href="{{ route('admin.modulos.index', $v ? ['status' => $v] : []) }}"
               class="px-3 py-1.5 rounded-full text-xs font-bold border transition-colors {{ ($status ?? '') === $v ? 'bg-[#0A1128] text-white border-[#0A1128]' : 'bg-white text-[#8A8F9C] border-gray-200 hover:border-[#0A1128]' }}">
                {{ $l }}@if($v === 'solicitado' && $pendentes > 0) <span class="ml-1 bg-[#FF7A1A] text-white rounded-full px-1.5">{{ $pendentes }}</span>@endif
            </a>
        @endforeach
    </div>

    <div class="bg-white border border-gray-200 rounded-2xl overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-[#F4F5F7] border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-4 text-xs font-semibold text-[#8A8F9C] uppercase">Cliente</th>
                        <th class="px-6 py-4 text-xs font-semibold text-[#8A8F9C] uppercase">Módulo</th>
                        <th class="px-6 py-4 text-xs font-semibold text-[#8A8F9C] uppercase">Pedido</th>
                        <th class="px-6 py-4 text-xs font-semibold text-[#8A8F9C] uppercase">Status</th>
                        <th class="px-6 py-4 text-xs font-semibold text-[#8A8F9C] uppercase text-right">Ação</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($modulos as $m)
                        <tr class="align-top" x-data="{ recusar: false, suspender: false }">
                            <td class="px-6 py-4">
                                <p class="font-bold text-[#0A1128]">{{ $m->cliente->razao_social ?? '—' }}</p>
                                @if($m->mensagem_cliente)
                                    <p class="text-xs text-[#64748B] mt-1 max-w-sm">"{{ $m->mensagem_cliente }}"</p>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-sm text-[#0A1128] whitespace-nowrap">{{ $m->nome_modulo }}</td>
                            <td class="px-6 py-4 text-xs text-[#8A8F9C]">{{ $m->solicitado_em?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') ?? '—' }}</td>
                            <td class="px-6 py-4">
                                @php
                                    $cor = ['solicitado' => 'bg-amber-100 text-amber-800', 'ativo' => 'bg-emerald-100 text-emerald-800', 'recusado' => 'bg-red-100 text-red-700', 'suspenso' => 'bg-gray-100 text-gray-700'][$m->status] ?? 'bg-gray-100 text-gray-700';
                                @endphp
                                <span class="text-[11px] font-bold px-2 py-1 rounded-md whitespace-nowrap {{ $cor }}">{{ $m->status_label }}</span>
                                @if($m->decidido_em)
                                    <p class="text-[11px] text-[#8A8F9C] mt-1">{{ $m->decidido_em->timezone('America/Sao_Paulo')->format('d/m/Y') }}{{ $m->decisor ? ' por ' . $m->decisor->name : '' }}</p>
                                @endif
                                @if($m->observacao_admin)
                                    <p class="text-[11px] text-[#64748B] mt-1 max-w-xs">{{ $m->observacao_admin }}</p>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div class="flex flex-col items-end gap-2">
                                    @if(in_array($m->status, ['solicitado', 'recusado', 'suspenso'], true))
                                        <form method="POST" action="{{ route('admin.modulos.aprovar', $m) }}">
                                            @csrf
                                            <button class="bg-[#0A1128] hover:bg-[#FF7A1A] text-white px-4 py-2 rounded-lg text-xs font-bold transition-colors">
                                                {{ $m->status === 'solicitado' ? 'Aprovar' : 'Ativar' }}
                                            </button>
                                        </form>
                                    @endif
                                    @if($m->status === 'solicitado')
                                        <button type="button" @click="recusar = !recusar" class="text-xs font-bold text-red-600 hover:underline">Recusar</button>
                                        <form x-show="recusar" x-cloak method="POST" action="{{ route('admin.modulos.recusar', $m) }}" class="flex flex-col items-end gap-2 w-64">
                                            @csrf
                                            <textarea name="observacao_admin" rows="2" placeholder="Motivo (o cliente verá)" class="w-full rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-xs"></textarea>
                                            <button class="px-3 py-1.5 rounded-lg text-xs font-bold bg-red-600 text-white">Confirmar recusa</button>
                                        </form>
                                    @endif
                                    @if($m->status === 'ativo')
                                        <button type="button" @click="suspender = !suspender" class="text-xs font-bold text-[#8A8F9C] hover:text-red-600">Suspender</button>
                                        <form x-show="suspender" x-cloak method="POST" action="{{ route('admin.modulos.suspender', $m) }}" class="flex flex-col items-end gap-2 w-64">
                                            @csrf
                                            <textarea name="observacao_admin" rows="2" placeholder="Motivo (opcional)" class="w-full rounded-lg border border-gray-300 bg-white px-2 py-1.5 text-xs"></textarea>
                                            <button class="px-3 py-1.5 rounded-lg text-xs font-bold bg-gray-800 text-white">Confirmar suspensão</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-10 text-center text-sm text-[#8A8F9C]">Nenhuma solicitação.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-6">{{ $modulos->links() }}</div>
</x-admin-layout>
