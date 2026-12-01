<x-app-layout>
    <x-slot name="header">
        <h2 class="font-bold text-2xl text-[#0A1128] leading-tight tracking-tight">Radar de Licitações</h2>
    </x-slot>

    @include('customer.licitacoes._flash')

    <div class="max-w-3xl">
        <div class="bg-white border border-gray-200 rounded-3xl p-6 sm:p-8 shadow-sm">
            <div class="w-12 h-12 bg-[#FF7A1A]/10 text-[#FF7A1A] rounded-xl flex items-center justify-center mb-5">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
            </div>

            <h3 class="text-xl font-bold text-[#0A1128] mb-2">Encontre licitações abertas para o seu negócio</h3>
            <p class="text-[#64748B] text-sm leading-relaxed mb-6">
                O radar consulta o Portal Nacional de Contratações Públicas (PNCP), onde órgãos públicos de todo o Brasil
                publicam suas licitações, e separa para você as que combinam com o que você vende ou presta.
            </p>

            <ul class="space-y-3 mb-8 text-sm text-[#0A1128]">
                <li class="flex gap-3"><span class="text-[#FF7A1A] font-bold">1</span> Você escolhe palavras-chave, estados, cidades e faixa de valor.</li>
                <li class="flex gap-3"><span class="text-[#FF7A1A] font-bold">2</span> A busca roda automaticamente 3 vezes ao dia.</li>
                <li class="flex gap-3"><span class="text-[#FF7A1A] font-bold">3</span> As licitações novas aparecem aqui, com o prazo em destaque, e você recebe um aviso no painel ou no WhatsApp.</li>
            </ul>

            @if($modulo && $modulo->status === 'solicitado')
                <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-sm">
                    <p class="font-bold">Solicitação enviada em {{ $modulo->solicitado_em?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</p>
                    <p class="mt-1">A equipe NC5 está analisando. Você recebe um aviso aqui no painel assim que for aprovado.</p>
                </div>
            @elseif($modulo && $modulo->status === 'suspenso')
                <div class="p-4 rounded-2xl bg-gray-50 border border-gray-200 text-[#0A1128] text-sm">
                    <p class="font-bold">Módulo suspenso</p>
                    <p class="mt-1">Para reativar, fale com a NC5 pelo <a href="{{ route('customer.support') }}" class="text-[#FF7A1A] font-bold underline">suporte</a>.</p>
                    @if($modulo->observacao_admin)
                        <p class="mt-2 text-[#64748B]">Observação: {{ $modulo->observacao_admin }}</p>
                    @endif
                </div>
            @else
                @if($modulo && $modulo->status === 'recusado')
                    <div class="mb-5 p-4 rounded-2xl bg-red-50 border border-red-200 text-red-900 text-sm">
                        <p class="font-bold">Sua solicitação anterior não foi aprovada.</p>
                        @if($modulo->observacao_admin)
                            <p class="mt-1">Motivo: {{ $modulo->observacao_admin }}</p>
                        @endif
                        <p class="mt-1">Você pode solicitar novamente.</p>
                    </div>
                @endif

                <form method="POST" action="{{ route('customer.licitacoes.solicitar') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label for="mensagem" class="block text-sm font-bold text-[#0A1128] mb-1">Conte o que você busca (opcional)</label>
                        <textarea id="mensagem" name="mensagem" rows="3" maxlength="1000"
                                  class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-[#0A1128] focus:ring-[#0A1128] focus:outline-none text-sm"
                                  placeholder="Ex.: prestamos serviço de filmagem e edição de vídeo para prefeituras do interior de SP.">{{ old('mensagem') }}</textarea>
                    </div>
                    <p class="text-xs text-[#8A8F9C]">A ativação passa por aprovação da NC5 e pode ter custo adicional de serviço.</p>
                    <button type="submit" class="bg-[#0A1128] hover:bg-[#FF7A1A] text-white px-6 py-3 rounded-xl text-sm font-bold transition-colors shadow-lg">
                        Solicitar ativação
                    </button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
