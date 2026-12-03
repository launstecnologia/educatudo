            <input type="hidden" id="pi_num_parcelas" name="num_parcelas" value="13">
            <input type="hidden" id="pi_mes_inicio" name="mes_inicio" value="1">
            <input type="hidden" id="pi_mes_fim" name="mes_fim" value="12">
            <input type="hidden" id="pi_ano_cobranca" name="ano_cobranca" value="ano_anterior">
            <input type="hidden" id="pi_entrada_mes_inicio" name="entrada_mes_inicio" value="">
            <input type="hidden" id="pi_entrada_mes_fim" name="entrada_mes_fim" value="">
            <input type="hidden" id="pi_entrada_meses_json" name="entrada_meses_json" value="">
            <input type="hidden" id="pi_entrada_habilitada" name="entrada_habilitada" value="1">
            <input type="hidden" id="pi_entrada_num_parcelas_envio" name="entrada_num_parcelas" value="3">
            <input type="hidden" id="pi_categoria" name="categoria" value="mensalidade">

            <section>
                <h3 class="text-base font-semibold text-gray-900 mb-4">Cobrança</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <label for="pi_descricao" class="block text-sm font-medium text-gray-700 mb-1">
                            Descrição <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="pi_descricao" name="descricao" required placeholder="Ex: Mensalidade"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="pi_valor_base" class="block text-sm font-medium text-gray-700 mb-1">
                            <span id="pi_valor_base_label">Valor anual (R$)</span> <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="pi_valor_base" name="valor_base" required placeholder="0,00" inputmode="decimal"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="pi_unidade_id" class="block text-sm font-medium text-gray-700 mb-1">Empresa faturadora <span class="text-red-500">*</span></label>
                        <select id="pi_unidade_id" name="unidade_id"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="">Escola padrão</option>
                            <?php foreach ($unidades ?? [] as $u): ?>
                                <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars((string)$u['nome']) ?> — <?= htmlspecialchars((string)($u['razao_social'] ?? '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="flex items-start gap-3">
                            <input type="checkbox" name="fornecedor_externo" id="pi_fext" value="1"
                                   class="mt-0.5 rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                            <span>
                                <span class="block text-sm font-medium text-gray-700">Fornecedor externo</span>
                                <span class="block text-xs text-gray-500 mt-0.5">Marque se o pagamento é feito a terceiros (ex: editora, fornecedor de uniforme).</span>
                            </span>
                        </label>
                    </div>
                    <div id="pi-nome-instituicao-wrapper" class="sm:col-span-2 hidden">
                        <label for="pi_nome_instituicao" class="block text-sm font-medium text-gray-700 mb-1">Nome da Instituição</label>
                        <input type="text" id="pi_nome_instituicao" name="nome_instituicao" placeholder="Ex: Livraria XYZ"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                </div>
            </section>

            <section id="pi-pagamento" class="space-y-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="text-base font-semibold text-gray-900">Pagamento inicial</h3>
                    <label for="pi_entrada_habilitar" class="inline-flex items-center gap-2.5 cursor-pointer select-none">
                        <span class="text-sm font-medium text-gray-700">Habilitar</span>
                        <span class="relative inline-flex items-center">
                            <input type="checkbox" id="pi_entrada_habilitar" checked class="sr-only peer">
                            <span class="w-11 h-6 bg-gray-200 rounded-full peer-focus:ring-4 peer-focus:ring-blue-300 peer-checked:bg-blue-600 after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></span>
                        </span>
                    </label>
                </div>
                <div id="pi-pagamento-corpo" class="space-y-5">
                    <div>
                        <label for="pi_entrada_nome" class="block text-sm font-medium text-gray-700 mb-1">Nome da cobrança</label>
                        <input type="text" id="pi_entrada_nome" value="Parcela inicial"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                    <div>
                        <label for="pi_forma_calculo" class="block text-sm font-medium text-gray-700 mb-1">Forma de cálculo</label>
                        <select id="pi_forma_calculo"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="equivalente">Equivalente a uma mensalidade</option>
                            <option value="informado">Valor informado</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                        <div>
                            <label for="pi_valor_entrada" class="block text-sm font-medium text-gray-700 mb-1">Valor total da entrada</label>
                            <p id="pi_valor_entrada_vista" class="text-lg font-semibold text-gray-900 py-1">R$ 0,00</p>
                            <input type="text" id="pi_valor_entrada" name="valor_entrada" inputmode="decimal" placeholder="0,00"
                                   class="hidden w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                        </div>
                        <div>
                            <label for="pi_entrada_num_parcelas" class="block text-sm font-medium text-gray-700 mb-1">Parcelar entrada em</label>
                            <select id="pi_entrada_num_parcelas"
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                                <?php for ($n = 1; $n <= 6; $n++): ?>
                                    <option value="<?= $n ?>" <?= $n === 3 ? 'selected' : '' ?>><?= $n ?>x</option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="pi_primeiro_venc_entrada" class="block text-sm font-medium text-gray-700 mb-1">Primeiro vencimento</label>
                        <select id="pi_primeiro_venc_entrada"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <option value="contratacao">Na contratação</option>
                        </select>
                    </div>
                    <div id="pi-entrada-meses-wrap" class="space-y-3">
                        <p class="text-sm font-medium text-gray-700">Vencimento das demais parcelas da entrada</p>
                        <div id="pi-entrada-meses-lista" class="space-y-3"></div>
                    </div>
                    <input type="hidden" name="permite_desconto" value="0">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="permite_desconto" id="pi_permite_desconto" value="1" checked
                               class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                        Permitir desconto no pagamento inicial
                    </label>
                </div>
            </section>

            <section id="pi-anuidade" class="space-y-5">
                <h3 class="text-base font-semibold text-gray-900">Parcelamento da anuidade</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-5">
                    <div>
                        <p class="text-sm font-medium text-gray-700 mb-1">Saldo a parcelar</p>
                        <p id="pi_saldo_vista" class="text-lg font-semibold text-gray-900">R$ 0,00</p>
                    </div>
                    <div>
                        <label for="pi_qtd_saldo" class="block text-sm font-medium text-gray-700 mb-1">Quantidade de parcelas do saldo</label>
                        <select id="pi_qtd_saldo"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <?php for ($n = 1; $n <= 12; $n++): ?>
                                <option value="<?= $n ?>" <?= $n === 12 ? 'selected' : '' ?>><?= $n ?>x</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label for="pi_mes_inicio_ui" class="block text-sm font-medium text-gray-700 mb-1"><span id="pi_mes_inicio_label">Primeiro vencimento</span></label>
                        <select id="pi_mes_inicio_ui"
                                class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <option value="<?= $m ?>"><?= $m ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div id="pi-periodicidade">
                        <p class="block text-sm font-medium text-gray-700 mb-1">Periodicidade</p>
                        <p id="pi-periodicidade-valor" class="w-full px-3 py-2 border border-gray-200 rounded-lg bg-gray-50 text-gray-900">Mensal</p>
                    </div>
                    <div>
                        <label for="pi_dia_vencimento" class="block text-sm font-medium text-gray-700 mb-1">Dia de vencimento</label>
                        <input type="number" id="pi_dia_vencimento" name="dia_vencimento" min="1" max="31" placeholder="5"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500">
                    </div>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" id="pi_desconto_anuidade" checked
                           class="rounded border-gray-300 text-green-600 shadow-sm focus:border-green-300 focus:ring focus:ring-green-200 focus:ring-opacity-50">
                    Permitir desconto nas parcelas da anuidade
                </label>
            </section>

            <section id="pi-resumo" class="space-y-4">
                <h3 class="text-base font-semibold text-gray-900">Resumo financeiro</h3>
                <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 space-y-4">
                    <div id="pi-resumo-entrada">
                        <p id="pi-resumo-nome" class="text-sm text-gray-600">Parcela inicial</p>
                        <p id="pi-resumo-entrada-valor" class="text-lg font-semibold text-gray-900">R$ 0,00</p>
                        <p id="pi-resumo-entrada-detalhe" class="text-sm text-gray-500"></p>
                    </div>
                    <div class="border-t border-gray-200 pt-4">
                        <p class="text-sm text-gray-600">Saldo da anuidade</p>
                        <p id="pi-resumo-saldo" class="text-lg font-semibold text-gray-900">R$ 0,00</p>
                        <p id="pi-resumo-saldo-detalhe" class="text-sm text-gray-500"></p>
                    </div>
                    <div class="border-t border-gray-200 pt-4 space-y-1">
                        <div class="flex items-center justify-between">
                            <p class="text-sm text-gray-600">Total de cobranças</p>
                            <p id="pi-resumo-qtd" class="text-base font-semibold text-gray-900">0</p>
                        </div>
                        <p class="text-sm text-gray-900"><span class="font-semibold">Valor total anual</span> <span id="pi-resumo-anual" class="font-semibold">R$ 0,00</span></p>
                    </div>
                </div>
                <button type="button" id="pi_conferir"
                        class="w-full px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Conferir valores das parcelas
                </button>
                <div id="pi-conferir-lista" class="hidden rounded-xl border border-gray-200 divide-y divide-gray-100"></div>
            </section>
