<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="font-bold text-2xl text-[#0A1128] leading-tight tracking-tight">Perfil de busca</h2>
                <p class="text-sm text-[#8A8F9C] mt-1">Diga ao radar o que procurar. Você pode mudar quando quiser.</p>
            </div>
            @if($perfil->exists)
                <a href="{{ route('customer.licitacoes.index') }}" class="text-sm font-bold text-[#8A8F9C] hover:text-[#FF7A1A]">&larr; Voltar ao radar</a>
            @endif
        </div>
    </x-slot>

    @include('customer.licitacoes._flash')

    @php
        $join = fn ($v) => implode(', ', (array) $v);
        $ufsSel = old('ufs', $perfil->ufs ?? []);
        $modSel = array_map('intval', old('modalidades', $perfil->modalidades ?? []));
        $whats = (bool) old('alerta_whatsapp', $perfil->alerta_whatsapp);
    @endphp

    <form method="POST" action="{{ route('customer.licitacoes.perfil.update') }}" class="max-w-4xl space-y-6" x-data="{ whats: {{ $whats ? 'true' : 'false' }} }">
        @csrf
        @method('PUT')

        <section class="bg-white border border-gray-200 rounded-3xl p-6 shadow-sm space-y-5">
            <h3 class="font-bold text-[#0A1128]">1. O que você procura</h3>
            <div>
                <label for="palavras_chave" class="block text-sm font-bold text-[#0A1128] mb-1">Palavras-chave <span class="text-[#FF7A1A]">*</span></label>
                <textarea id="palavras_chave" name="palavras_chave" rows="3" required
                          class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-[#0A1128] focus:ring-[#0A1128] focus:outline-none text-sm"
                          placeholder="filmagem, edição de vídeo, audiovisual, produção de conteúdo">{{ old('palavras_chave', $join($perfil->palavras_chave)) }}</textarea>
                <p class="text-xs text-[#8A8F9C] mt-1">Separe por vírgula. O radar procura no objeto da licitação, sem diferenciar acentos nem maiúsculas. "vídeo" também encontra "vídeos".</p>
            </div>
            <div>
                <label for="palavras_excluir" class="block text-sm font-bold text-[#0A1128] mb-1">Ignorar licitações que tenham</label>
                <input id="palavras_excluir" name="palavras_excluir" type="text"
                       value="{{ old('palavras_excluir', $join($perfil->palavras_excluir)) }}"
                       class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-[#0A1128] focus:ring-[#0A1128] focus:outline-none text-sm"
                       placeholder="videomonitoramento, câmera de segurança">
                <p class="text-xs text-[#8A8F9C] mt-1">Útil para cortar resultados parecidos que não são do seu ramo.</p>
            </div>
        </section>

        <section class="bg-white border border-gray-200 rounded-3xl p-6 shadow-sm space-y-5">
            <h3 class="font-bold text-[#0A1128]">2. Onde você atende</h3>
            <div>
                <p class="block text-sm font-bold text-[#0A1128] mb-2">Estados <span class="text-[#FF7A1A]">*</span></p>
                <div class="grid grid-cols-3 sm:grid-cols-5 md:grid-cols-7 gap-2">
                    @foreach($ufs as $sigla => $nome)
                        <label class="flex items-center gap-2 px-3 py-2 rounded-xl border text-sm cursor-pointer transition-colors has-[:checked]:bg-[#0A1128] has-[:checked]:text-white has-[:checked]:border-[#0A1128] border-gray-200 hover:border-[#0A1128]" title="{{ $nome }}">
                            <input type="checkbox" name="ufs[]" value="{{ $sigla }}" class="rounded text-[#FF7A1A] focus:ring-[#FF7A1A]" @checked(in_array($sigla, $ufsSel, true))>
                            <span class="font-bold">{{ $sigla }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
            <div>
                <label for="municipios" class="block text-sm font-bold text-[#0A1128] mb-1">Só nestas cidades (opcional)</label>
                <input id="municipios" name="municipios" type="text"
                       value="{{ old('municipios', $join($perfil->municipios)) }}"
                       class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-[#0A1128] focus:ring-[#0A1128] focus:outline-none text-sm"
                       placeholder="Araraquara, São Carlos, Ribeirão Preto">
                <p class="text-xs text-[#8A8F9C] mt-1">Deixe em branco para receber de todas as cidades dos estados escolhidos.</p>
            </div>
        </section>

        <section class="bg-white border border-gray-200 rounded-3xl p-6 shadow-sm space-y-5">
            <h3 class="font-bold text-[#0A1128]">3. Filtros (opcionais)</h3>
            <div>
                <p class="block text-sm font-bold text-[#0A1128] mb-2">Modalidades</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2">
                    @foreach($modalidades as $id => $nome)
                        <label class="flex items-center gap-2 text-sm text-[#0A1128]">
                            <input type="checkbox" name="modalidades[]" value="{{ $id }}" class="rounded text-[#FF7A1A] focus:ring-[#FF7A1A]" @checked(in_array($id, $modSel, true))>
                            {{ $nome }}
                        </label>
                    @endforeach
                </div>
                <p class="text-xs text-[#8A8F9C] mt-2">Nenhuma marcada = todas.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="valor_min" class="block text-sm font-bold text-[#0A1128] mb-1">Valor estimado mínimo (R$)</label>
                    <input id="valor_min" name="valor_min" type="text" inputmode="decimal"
                           value="{{ old('valor_min', $perfil->valor_min !== null ? number_format((float) $perfil->valor_min, 2, ',', '.') : '') }}"
                           class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-[#0A1128] focus:ring-[#0A1128] focus:outline-none text-sm" placeholder="0,00">
                </div>
                <div>
                    <label for="valor_max" class="block text-sm font-bold text-[#0A1128] mb-1">Valor estimado máximo (R$)</label>
                    <input id="valor_max" name="valor_max" type="text" inputmode="decimal"
                           value="{{ old('valor_max', $perfil->valor_max !== null ? number_format((float) $perfil->valor_max, 2, ',', '.') : '') }}"
                           class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-[#0A1128] focus:ring-[#0A1128] focus:outline-none text-sm" placeholder="Sem limite">
                </div>
            </div>
            <p class="text-xs text-[#8A8F9C]">Licitações com valor sigiloso (não informado) sempre aparecem.</p>
        </section>

        <section class="bg-white border border-gray-200 rounded-3xl p-6 shadow-sm space-y-4">
            <h3 class="font-bold text-[#0A1128]">4. Avisos</h3>
            <input type="hidden" name="alerta_painel" value="0">
            <label class="flex items-center gap-3 text-sm text-[#0A1128]">
                <input type="checkbox" name="alerta_painel" value="1" class="rounded text-[#FF7A1A] focus:ring-[#FF7A1A]" @checked(old('alerta_painel', $perfil->alerta_painel ?? true))>
                Avisar no sininho do painel quando surgirem licitações novas
            </label>
            <input type="hidden" name="alerta_whatsapp" value="0">
            <label class="flex items-center gap-3 text-sm text-[#0A1128]">
                <input type="checkbox" name="alerta_whatsapp" value="1" x-model="whats" class="rounded text-[#FF7A1A] focus:ring-[#FF7A1A]">
                Avisar também no WhatsApp
            </label>
            <div x-show="whats" x-cloak>
                <label for="whatsapp_numero" class="block text-sm font-bold text-[#0A1128] mb-1">Número do WhatsApp</label>
                <input id="whatsapp_numero" name="whatsapp_numero" type="tel"
                       value="{{ old('whatsapp_numero', $perfil->whatsapp_numero) }}"
                       class="w-full sm:w-72 rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-[#0A1128] focus:ring-[#0A1128] focus:outline-none text-sm" placeholder="(16) 99999-9999">
            </div>
        </section>

        <div class="flex items-center gap-4">
            <button type="submit" class="bg-[#0A1128] hover:bg-[#FF7A1A] text-white px-6 py-3 rounded-xl text-sm font-bold transition-colors shadow-lg">
                Salvar e buscar
            </button>
            @if($perfil->exists)
                <a href="{{ route('customer.licitacoes.index') }}" class="text-sm font-bold text-[#8A8F9C] hover:text-[#0A1128]">Cancelar</a>
            @endif
        </div>
    </form>
</x-app-layout>
