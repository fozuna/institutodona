<?php use App\Core\DateHelper; use App\Core\Security; /** @var array $items */ /** @var array $filters */ /** @var array $clientes */ /** @var array $departamentos */ /** @var array $setores */ /** @var array $metrics */ /** @var bool $canManage */ /** @var bool $canDeleteAuditorias */ /** @var bool $canEditRealizada */ ?>
<?php
    $mediaGeral = $metrics['geral']['media'] ?? null;
    $countGeral = (int)($metrics['geral']['count'] ?? 0);
    $mediaFiltrada = $metrics['filtrada']['media'] ?? null;
    $countFiltrada = (int)($metrics['filtrada']['count'] ?? 0);
?>
<div class="p-6">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-bold">Auditorias</h1>
        <div class="flex items-center gap-2">
            <a href="index.php?route=auditorias/relatorio_executivo" class="px-4 py-2 rounded bg-gray-200 text-brand-brown">Relatório Executivo</a>
            <?php if (!empty($canManage)): ?>
                <a href="index.php?route=auditorias/create" class="px-4 py-2 rounded bg-brand-red text-white">Cadastrar Nova Auditoria</a>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="index.php" id="filtroAuditoriasForm" class="bg-white shadow rounded p-4 mb-4 grid grid-cols-1 md:grid-cols-12 gap-3">
        <input type="hidden" name="route" value="auditorias/index" />
        <?php
            $clientes = $clientes ?? []; $departamentos = $departamentos ?? []; $setores = $setores ?? []; $filters = $filters ?? [];
            // Item 11: Empresa, Departamento, Setor, Status e Farol aceitam varias opcoes.
            $selClientes = array_map('strval', array_values(array_filter($filters['clientes'] ?? [], static fn($v): bool => (int)$v > 0)));
            $selDepartamentos = array_map('strval', array_values(array_filter($filters['departamentos'] ?? [], static fn($v): bool => (int)$v > 0)));
            $selSetores = array_map('strval', $filters['setores'] ?? []);
            $selStatus = array_map('strval', $filters['status'] ?? []);
            $selFarol = array_map('strval', $filters['farol'] ?? []);
            $clienteNomePorId = [];
            foreach ($clientes as $c) { $clienteNomePorId[(int)$c['id']] = (string)$c['nome_empresa']; }

            $optsClientes = array_map(static fn(array $c): array => ['value' => (string)(int)$c['id'], 'label' => (string)$c['nome_empresa']], $clientes);

            // Departamentos homonimos de empresas diferentes ganham o nome da empresa como complemento.
            $depNomeCount = [];
            foreach ($departamentos as $d) { $depNomeCount[mb_strtolower((string)$d['nome'])] = ($depNomeCount[mb_strtolower((string)$d['nome'])] ?? 0) + 1; }
            $optsDepartamentos = array_map(static function (array $d) use ($depNomeCount): array {
                $dup = ($depNomeCount[mb_strtolower((string)$d['nome'])] ?? 0) > 1;
                return [
                    'value' => (string)(int)$d['id'],
                    'label' => (string)$d['nome'],
                    'sub' => $dup ? (string)($d['cliente'] ?? '') : '',
                    'clientes' => implode(',', array_map('intval', $d['clientes'] ?? [])),
                ];
            }, $departamentos);

            $optsSetores = array_map(static fn(array $s): array => [
                'value' => (string)(int)$s['id'],
                'label' => (string)$s['nome'],
                'sub' => (string)($s['departamento'] ?? ''),
                'clientes' => implode(',', array_map('intval', $s['clientes'] ?? [])),
            ], $setores);

            $multiFilters = [
                ['id' => 'clientes', 'name' => 'clientes[]', 'label' => 'Empresa', 'all' => 'Todas', 'options' => $optsClientes, 'selected' => $selClientes],
                ['id' => 'departamentos', 'name' => 'departamentos[]', 'label' => 'Departamento', 'all' => 'Todos', 'options' => $optsDepartamentos, 'selected' => $selDepartamentos, 'dependsOn' => 'clientes'],
                ['id' => 'setores', 'name' => 'setores[]', 'label' => 'Setor', 'all' => 'Todos', 'options' => $optsSetores, 'selected' => $selSetores, 'dependsOn' => 'clientes', 'emptyHint' => 'Selecione uma Empresa para listar os setores.'],
                ['id' => 'status', 'name' => 'status[]', 'label' => 'Status', 'all' => 'Todos', 'selected' => $selStatus, 'options' => [
                    ['value' => 'Rascunho', 'label' => 'Rascunho'],
                    ['value' => 'Agendada', 'label' => 'Agendada'],
                    ['value' => 'Em Auditoria', 'label' => 'Em Auditoria'],
                    ['value' => 'Realizada', 'label' => 'Realizada'],
                ]],
                ['id' => 'farol', 'name' => 'farol[]', 'label' => 'Farol', 'all' => 'Todos', 'selected' => $selFarol, 'options' => [
                    ['value' => 'vermelho', 'label' => 'Vermelho'],
                    ['value' => 'amarelo', 'label' => 'Amarelo'],
                    ['value' => 'verde', 'label' => 'Verde'],
                ]],
            ];
            foreach ($multiFilters as $ms) { include __DIR__ . '/_filtro_multiselect.php'; }
        ?>
        <?php if (!empty($filters['ignorados'])): ?>
            <div class="md:col-span-12 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded p-2" role="status">
                Algumas seleções não pertencem às empresas escolhidas e foram desconsideradas:
                <?= htmlspecialchars(implode(', ', array_map(
                    static fn($k, $n): string => $n . ' em ' . ['clientes' => 'Empresa', 'departamentos' => 'Departamento', 'setores' => 'Setor'][$k],
                    array_keys($filters['ignorados']), $filters['ignorados']
                ))) ?>.
            </div>
        <?php endif; ?>
        <div class="md:col-span-2">
            <label class="block text-sm">Início</label>
            <input name="inicio" value="<?= htmlspecialchars(isset($filters['inicio']) && $filters['inicio'] ? DateHelper::formatDate((string)$filters['inicio']) : '') ?>" placeholder="DD/MM/YYYY" class="border rounded p-2 w-full" />
        </div>
        <div class="md:col-span-2">
            <label class="block text-sm">Fim</label>
            <input name="fim" value="<?= htmlspecialchars(isset($filters['fim']) && $filters['fim'] ? DateHelper::formatDate((string)$filters['fim']) : '') ?>" placeholder="DD/MM/YYYY" class="border rounded p-2 w-full" />
        </div>
        <div class="md:col-span-4">
            <label class="block text-sm">Busca por nome</label>
            <input name="q" id="filtroNomeTempoReal" value="<?= htmlspecialchars($filters['q'] ?? '') ?>" placeholder="Nome da auditoria, empresa, setor ou departamento" class="border rounded p-2 w-full" />
        </div>
        <input type="hidden" name="sort_col" id="sortCol" value="<?= htmlspecialchars($filters['sort_col'] ?? 'data') ?>" />
        <input type="hidden" name="sort_dir" id="sortDir" value="<?= htmlspecialchars($filters['sort_dir'] ?? 'desc') ?>" />
        <div class="md:col-span-2 flex items-end gap-2">
            <button type="submit" id="btnFiltrar" class="px-4 py-2 rounded bg-brand-red text-white">Filtrar</button>
            <a href="index.php?route=auditorias/index" id="auditoriasClearFiltersLink" class="px-4 py-2 rounded bg-gray-200 text-brand-brown">Limpar</a>
            <button type="button" id="btnRedefinirFiltrosSalvos" class="px-4 py-2 rounded bg-white border border-gray-300 text-brand-brown whitespace-nowrap">Redefinir salvos</button>
        </div>
        <div class="md:col-span-6">
            <div class="h-full border rounded p-3 bg-gray-50">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="bg-white border rounded p-3">
                        <div class="text-xs uppercase tracking-wide text-gray-500">Média Geral Abrangente</div>
                        <?php if ($countGeral > 0 && $mediaGeral !== null): ?>
                            <div class="text-2xl font-bold text-brand-brown mt-1"><?= number_format((float)$mediaGeral, 2, ',', '.') ?></div>
                            <div class="text-xs text-gray-500 mt-1">Base: <?= $countGeral ?> auditoria(s) realizada(s)</div>
                        <?php else: ?>
                            <div class="text-sm text-gray-500 mt-2">Sem dados suficientes para cálculo.</div>
                        <?php endif; ?>
                    </div>
                    <div class="bg-white border rounded p-3">
                        <div class="text-xs uppercase tracking-wide text-gray-500">Média Filtrada Pelo Farol</div>
                        <?php if ($countFiltrada > 0 && $mediaFiltrada !== null): ?>
                            <div class="text-2xl font-bold text-brand-brown mt-1"><?= number_format((float)$mediaFiltrada, 2, ',', '.') ?></div>
                            <div class="text-xs text-gray-500 mt-1">Base: <?= $countFiltrada ?> auditoria(s) com filtros ativos</div>
                        <?php else: ?>
                            <div class="text-sm text-gray-500 mt-2">Nenhuma auditoria compatível com os filtros atuais.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <div id="auditoriasSkeleton" class="hidden bg-white shadow rounded p-4 mb-4">
        <div class="animate-pulse space-y-2">
            <div class="h-4 bg-gray-200 rounded w-1/3"></div>
            <div class="h-4 bg-gray-200 rounded w-full"></div>
            <div class="h-4 bg-gray-200 rounded w-full"></div>
            <div class="h-4 bg-gray-200 rounded w-2/3"></div>
        </div>
    </div>

    <?php if (empty($items)): ?>
        <div class="bg-white shadow rounded p-10 text-center">
            <div class="text-xl font-semibold mb-2">Nenhuma auditoria cadastrada</div>
            <div class="text-gray-600 mb-4">Cadastre a primeira auditoria para iniciar o acompanhamento.</div>
            <?php if (!empty($canManage)): ?>
                <a href="index.php?route=auditorias/create" class="px-4 py-2 rounded bg-brand-red text-white">Cadastrar Nova Auditoria</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="bg-white shadow rounded overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left border-b">
                        <th class="p-3"><button type="button" class="sort-link" data-col="nome">Nome da Auditoria</button></th>
                        <th class="p-3"><button type="button" class="sort-link" data-col="setor">Setor</button></th>
                        <th class="p-3"><button type="button" class="sort-link" data-col="departamento">Departamento</button></th>
                        <th class="p-3"><button type="button" class="sort-link" data-col="data">Data Agendada</button></th>
                        <th class="p-3"><button type="button" class="sort-link" data-col="status">Status</button></th>
                        <th class="p-3">Farol</th>
                        <th class="p-3">Questões</th>
                        <th class="p-3">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $row): ?>
                        <?php $isAgendada = (($row['status'] ?? '') === 'Agendada'); ?>
                        <tr class="border-b">
                            <td class="p-3">
                                <div class="font-semibold"><?= htmlspecialchars($row['nome_auditoria'] ?? '') ?></div>
                                <div class="text-xs text-gray-500"><?= htmlspecialchars($row['cliente_nome'] ?? '') ?></div>
                                <?php if (!empty($row['responsaveis_nomes'])): ?>
                                    <div class="text-xs text-gray-500">Responsáveis: <?= htmlspecialchars($row['responsaveis_nomes']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="p-3"><?= htmlspecialchars($row['setor_nome'] ?? '') ?></td>
                            <td class="p-3"><?= htmlspecialchars($row['departamento_nome'] ?? 'Não informado') ?></td>
                            <td class="p-3"><?= htmlspecialchars(DateHelper::formatDate((string)($row['data_auditoria'] ?? ''))) ?></td>
                            <td class="p-3">
                                <span class="px-2 py-1 rounded text-xs <?= $isAgendada ? 'bg-yellow-100 text-yellow-700' : 'bg-green-100 text-green-700' ?>">
                                    <?= htmlspecialchars($row['status']) ?>
                                </span>
                            </td>
                            <td class="p-3">
                                <?php if (($row['status'] ?? '') === 'Realizada'): ?>
                                    <?php $pct = isset($row['conformidade_pct']) ? (float)$row['conformidade_pct'] : null; ?>
                                    <?php if ($pct !== null): ?>
                                        <?php
                                            $color = 'bg-red-100 text-red-700';
                                            if ($pct >= 100) $color = 'bg-green-100 text-green-700';
                                            elseif ($pct >= 75) $color = 'bg-yellow-100 text-yellow-700';
                                        ?>
                                        <span class="px-2 py-1 rounded text-xs font-semibold <?= $color ?>"><?= number_format($pct, 0) ?>%</span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-500">-</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-xs text-gray-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-3"><?= (int)($row['total_questoes'] ?? 0) ?></td>
                            <td class="p-3 whitespace-nowrap">
                                <a class="text-brand-brown icon-action mr-2" href="index.php?route=auditorias/show&id=<?= (int)$row['id'] ?>" title="Abrir"><span data-feather="eye"></span></a>
                                <?php if (!empty($canManage) && (($row['status'] ?? '') !== 'Realizada' || !empty($canEditRealizada))): ?>
                                    <a class="text-brand-pink icon-action mr-2" href="index.php?route=auditorias/edit&id=<?= (int)$row['id'] ?>" title="Editar"><span data-feather="edit"></span></a>
                                <?php endif; ?>
                                <?php if (!empty($canManage) && (($row['status'] ?? '') !== 'Realizada')): ?>
                                    <a class="text-brand-red icon-action mr-2" href="index.php?route=auditorias/auditar&id=<?= (int)$row['id'] ?>" title="Auditar"><span data-feather="check-circle"></span></a>
                                <?php endif; ?>
                                <?php if (!empty($canDeleteAuditorias)): ?>
                                    <button type="button" class="text-brand-brown icon-action" data-open-delete="<?= (int)$row['id'] ?>" title="Excluir"><span data-feather="trash-2"></span></button>
                                <?php endif; ?>
                                <?php if (!empty($canManage)): ?>
                                    <button type="button" class="text-brand-brown icon-action ml-2" data-duplicate
                                        data-id="<?= (int)$row['id'] ?>"
                                        data-nome="<?= htmlspecialchars($row['nome_auditoria'] ?? '') ?>"
                                        data-data="<?= htmlspecialchars($row['data_auditoria'] ?? '') ?>"
                                        title="Duplicar Auditoria"><span data-feather="copy"></span></button>
                                    
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
            $qsBase = $_GET;
            $qsBase['route'] = 'auditorias/index';
        ?>
        <div class="mt-4 flex items-center justify-between">
            <div class="text-sm text-gray-600">Total: <?= (int)$total ?> registros</div>
            <div class="flex items-center gap-2">
                <?php for ($p = 1; $p <= (int)$totalPages; $p++): ?>
                    <?php $qsBase['page'] = $p; ?>
                    <a href="index.php?<?= http_build_query($qsBase) ?>" class="px-3 py-1 rounded <?= ((int)$page === $p) ? 'bg-brand-red text-white' : 'bg-gray-200 text-brand-brown' ?>"><?= $p ?></a>
                <?php endfor; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($canDeleteAuditorias)): ?>
    <div id="modalDelete" class="fixed inset-0 bg-black/50 hidden items-center justify-center z-50">
        <div class="bg-white rounded shadow p-6 w-full max-w-md">
            <h2 class="text-lg font-semibold mb-3">Confirmar exclusão</h2>
            <p class="text-sm text-gray-700 mb-4">Deseja realmente excluir esta auditoria?</p>
            <form method="post" action="index.php?route=auditorias/delete" class="flex items-center justify-end gap-2">
                <input type="hidden" name="csrf" value="<?= Security::csrfToken() ?>" />
                <input type="hidden" name="id" id="deleteId" />
                <button type="button" id="cancelDelete" class="px-3 py-2 rounded bg-gray-200 text-brand-brown">Cancelar</button>
                <button type="submit" class="px-3 py-2 rounded bg-brand-red text-white">Excluir</button>
            </form>
        </div>
    </div>

    </div>

    <?php endif; ?>
    <?php if (!empty($canManage)): ?>
    <div id="modalDuplicate" class="fixed inset-0 bg-black/50 hidden items-center justify-center z-50">
        <div class="bg-white rounded shadow p-6 w-full max-w-md">
            <h2 class="text-lg font-semibold mb-3">Duplicar Auditoria</h2>
            <form method="post" action="index.php?route=auditorias/duplicate" id="duplicateForm" class="space-y-3">
                <input type="hidden" name="csrf" value="<?= Security::csrfToken() ?>" />
                <input type="hidden" name="id" id="dupId" />
                <div>
                    <label class="block text-sm">Novo nome</label>
                    <input class="border rounded p-2 w-full" name="nome_auditoria" id="dupNome" required />
                </div>
                <div>
                    <label class="block text-sm">Nova data</label>
                    <input class="border rounded p-2 w-full" name="data_auditoria" id="dupData" placeholder="YYYY-MM-DD" />
                </div>
                <div class="flex items-center justify-end gap-2">
                    <button type="button" id="cancelDuplicate" class="px-3 py-2 rounded bg-gray-200 text-brand-brown">Cancelar</button>
                    <button type="submit" id="btnDuplicate" class="px-3 py-2 rounded bg-brand-red text-white">Duplicar</button>
                </div>
            </form>
        </div>
    </div>
    
    <?php endif; ?>
</div>
<script>
    (function(){
        const canManage = <?= !empty($canManage) ? 'true' : 'false' ?>;
        const canDeleteAuditorias = <?= !empty($canDeleteAuditorias) ? 'true' : 'false' ?>;
        if (canDeleteAuditorias) {
        const modalDelete = document.getElementById('modalDelete');
        const deleteId = document.getElementById('deleteId');
        document.querySelectorAll('[data-open-delete]').forEach((btn)=>{
            btn.addEventListener('click', ()=>{
                deleteId.value = btn.getAttribute('data-open-delete');
                modalDelete.classList.remove('hidden');
                modalDelete.classList.add('flex');
            });
        });
        document.getElementById('cancelDelete')?.addEventListener('click', ()=>{
            modalDelete.classList.add('hidden');
            modalDelete.classList.remove('flex');
        });
        }
        const filtroForm = document.getElementById('filtroAuditoriasForm');
        const btnFiltrar = document.getElementById('btnFiltrar');
        const skeleton = document.getElementById('auditoriasSkeleton');
        const sortCol = document.getElementById('sortCol');
        const sortDir = document.getElementById('sortDir');
        const filtroNome = document.getElementById('filtroNomeTempoReal');
        const clearFiltersLink = document.getElementById('auditoriasClearFiltersLink');
        const clearSavedButton = document.getElementById('btnRedefinirFiltrosSalvos');
        const storageKey = 'auditorias:index:filters';
        // Campos escalares (texto/data/ordenacao) e filtros de selecao multipla (Item 11).
        const trackedFields = ['inicio', 'fim', 'q', 'sort_col', 'sort_dir'];
        const multiFields = ['clientes', 'departamentos', 'setores', 'status', 'farol'];
        // Nomes escalares antigos (estado salvo / URLs antigas): cliente=3, departamento=2, setor=5.
        const legacyFields = {clientes: 'cliente', departamentos: 'departamento', setores: 'setor', status: 'status', farol: 'farol'};
        let debounce = null;

        // ---------- Seletores de selecao multipla ----------
        const normalizeText = (txt)=>String(txt || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
        const widgets = {};
        document.querySelectorAll('[data-multiselect]').forEach((root)=>{
            const id = root.getAttribute('data-ms-id');
            widgets[id] = {
                id,
                root,
                dependsOn: root.getAttribute('data-ms-depends-on') || '',
                allLabel: root.getAttribute('data-ms-all') || 'Todos',
                toggle: root.querySelector('[data-ms-toggle]'),
                panel: root.querySelector('[data-ms-panel]'),
                summary: root.querySelector('[data-ms-summary]'),
                chips: root.querySelector('[data-ms-chips]'),
                search: root.querySelector('[data-ms-search]'),
                noResults: root.querySelector('[data-ms-noresults]'),
                inputs: Array.from(root.querySelectorAll('[data-ms-input]')),
                committed: '',
            };
        });
        const widgetList = Object.values(widgets);
        const selectedOf = (w)=>w.inputs.filter((el)=>el.checked).map((el)=>el.value);
        const signature = (w)=>selectedOf(w).sort().join(',');
        widgetList.forEach((w)=>{ w.committed = signature(w); });

        function renderWidget(w) {
            const selected = w.inputs.filter((el)=>el.checked);
            if (w.summary) {
                w.summary.textContent = selected.length === 0 ? w.allLabel : (selected.length + ' selecionado(s)');
            }
            if (!w.chips) return;
            w.chips.textContent = '';
            selected.forEach((el)=>{
                const label = el.getAttribute('data-ms-label') || el.value;
                const chip = document.createElement('span');
                chip.className = 'inline-flex items-center gap-1 bg-gray-100 text-brand-brown rounded px-2 py-0.5 text-xs max-w-full';
                chip.setAttribute('data-ms-chip', el.value);
                const text = document.createElement('span');
                text.className = 'truncate';
                text.textContent = label;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'font-bold leading-none px-1';
                remove.setAttribute('data-ms-remove', el.value);
                remove.setAttribute('aria-label', 'Remover ' + label + ' do filtro');
                remove.innerHTML = '&times;';
                chip.appendChild(text);
                chip.appendChild(remove);
                w.chips.appendChild(chip);
            });
        }
        function openWidget(w) {
            widgetList.forEach((other)=>{ if (other !== w) closeWidget(other); });
            w.panel.hidden = false;
            w.toggle.setAttribute('aria-expanded', 'true');
        }
        function closeWidget(w, focusToggle) {
            if (w.panel.hidden) return;
            w.panel.hidden = true;
            w.toggle.setAttribute('aria-expanded', 'false');
            if (w.search) { w.search.value = ''; filterOptions(w); }
            if (focusToggle) w.toggle.focus();
            // Aplica a pesquisa ao fechar o seletor quando houve alteracao.
            if (signature(w) !== w.committed) {
                pruneDependents(w);
                applyFilters();
            }
        }
        // Dependencia Empresa -> Departamento/Setor: ao remover uma empresa,
        // desmarca apenas as opcoes que deixaram de pertencer as empresas
        // restantes (nao apaga selecoes ainda validas).
        function pruneDependents(parent) {
            widgetList.filter((w)=>w.dependsOn === parent.id).forEach((child)=>{
                const parentSel = selectedOf(parent);
                child.inputs.forEach((el)=>{
                    if (!el.checked) return;
                    const owners = (el.getAttribute('data-clientes') || '').split(',').filter(Boolean);
                    const stillValid = parentSel.length > 0
                        ? owners.some((cid)=>parentSel.includes(cid))
                        : child.id !== 'setores';
                    if (!stillValid) el.checked = false;
                });
                renderWidget(child);
            });
        }
        function filterOptions(w) {
            const term = normalizeText(w.search ? w.search.value : '');
            let visible = 0;
            w.panel.querySelectorAll('[data-ms-option]').forEach((row)=>{
                const match = term === '' || normalizeText(row.textContent).includes(term);
                row.hidden = !match;
                if (match) visible++;
            });
            if (w.noResults) w.noResults.hidden = visible > 0 || w.inputs.length === 0;
        }
        function visibleInputs(w) {
            return w.inputs.filter((el)=>!el.closest('[data-ms-option]').hidden);
        }
        function applyFilters() {
            saveState();
            filtroForm.submit();
        }
        widgetList.forEach((w)=>{
            w.toggle.addEventListener('click', (e)=>{
                e.stopPropagation();
                if (w.panel.hidden) { openWidget(w); } else { closeWidget(w); }
            });
            w.toggle.addEventListener('keydown', (e)=>{
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (w.panel.hidden) openWidget(w);
                    (w.search || visibleInputs(w)[0])?.focus();
                }
            });
            w.inputs.forEach((el)=>{
                el.addEventListener('change', ()=>renderWidget(w));
            });
            w.search?.addEventListener('input', ()=>filterOptions(w));
            w.panel.addEventListener('keydown', (e)=>{
                if (e.key === 'Escape') {
                    e.preventDefault();
                    closeWidget(w, true);
                    return;
                }
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    const focusables = (w.search ? [w.search] : []).concat(visibleInputs(w));
                    const idx = focusables.indexOf(document.activeElement);
                    if (idx === -1) return;
                    e.preventDefault();
                    const next = e.key === 'ArrowDown' ? Math.min(idx + 1, focusables.length - 1) : Math.max(idx - 1, 0);
                    focusables[next]?.focus();
                }
            });
            // Fechar ao sair do componente com Tab (aplica a selecao).
            w.root.addEventListener('focusout', (e)=>{
                if (w.panel.hidden) return;
                const to = e.relatedTarget;
                if (to && !w.root.contains(to)) closeWidget(w);
            });
            w.root.querySelector('[data-ms-clear]')?.addEventListener('click', ()=>{
                w.inputs.forEach((el)=>{ el.checked = false; });
                renderWidget(w);
                w.panel.querySelector('[data-ms-input]')?.focus();
            });
            w.chips?.addEventListener('click', (e)=>{
                const btn = e.target.closest('[data-ms-remove]');
                if (!btn) return;
                const value = btn.getAttribute('data-ms-remove');
                w.inputs.forEach((el)=>{ if (el.value === value) el.checked = false; });
                renderWidget(w);
                pruneDependents(w);
                applyFilters();
            });
        });
        document.addEventListener('click', (e)=>{
            widgetList.forEach((w)=>{ if (!w.root.contains(e.target)) closeWidget(w); });
        });

        // ---------- Estado salvo (sessionStorage) ----------
        const readState = ()=>{
            const state = {};
            trackedFields.forEach((field)=>{
                const input = filtroForm.querySelector(`[name="${field}"]`);
                state[field] = input ? input.value : '';
            });
            multiFields.forEach((field)=>{
                state[field] = widgets[field] ? selectedOf(widgets[field]) : [];
            });
            return state;
        };
        // Estado salvo por versoes anteriores guardava cliente/departamento/status/farol como texto.
        const multiValuesFromState = (state, field)=>{
            if (Array.isArray(state[field])) return state[field].map(String).filter(Boolean);
            const legacy = state[legacyFields[field]];
            return (typeof legacy === 'string' && legacy !== '') ? [legacy] : [];
        };
        const hasMeaningfulState = (state)=>{
            if (multiFields.some((field)=>multiValuesFromState(state, field).length > 0)) {
                return true;
            }
            return trackedFields.some((field)=>{
                const value = String(state[field] ?? '');
                if (field === 'sort_col') {
                    return value !== '' && value !== 'data';
                }
                if (field === 'sort_dir') {
                    return value !== '' && value !== 'desc';
                }
                return value !== '';
            });
        };
        const hasExplicitFilters = ()=>{
            const params = new URLSearchParams(window.location.search);
            const keys = trackedFields.slice();
            multiFields.forEach((field)=>{
                keys.push(field, field + '[]', legacyFields[field]);
            });
            return keys.some((key)=>params.getAll(key).some((value)=>String(value ?? '') !== ''));
        };
        const stateToQuery = (state)=>{
            const params = new URLSearchParams();
            params.set('route', 'auditorias/index');
            multiFields.forEach((field)=>{
                multiValuesFromState(state, field).forEach((value)=>params.append(field + '[]', value));
            });
            trackedFields.forEach((field)=>{
                const value = String(state[field] ?? '');
                if (value !== '') params.set(field, value);
            });
            return params.toString();
        };
        const saveState = ()=>{
            try {
                sessionStorage.setItem(storageKey, JSON.stringify(readState()));
            } catch (e) {
            }
        };
        const clearSavedState = ()=>{
            try {
                sessionStorage.removeItem(storageKey);
            } catch (e) {
            }
        };
        try {
            if (!hasExplicitFilters()) {
                const rawState = sessionStorage.getItem(storageKey);
                if (rawState) {
                    const parsed = JSON.parse(rawState);
                    if (parsed && typeof parsed === 'object' && hasMeaningfulState(parsed)) {
                        // Recarrega com os filtros salvos na URL (o servidor remonta
                        // Departamento/Setor conforme as empresas e preserva a paginacao).
                        window.location.replace('index.php?' + stateToQuery(parsed));
                        return;
                    }
                }
            } else {
                saveState();
            }
        } catch (e) {
        }
        document.querySelectorAll('.sort-link').forEach((el)=>{
            el.addEventListener('click', ()=>{
                const col = el.getAttribute('data-col');
                if (sortCol.value === col) {
                    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
                } else {
                    sortCol.value = col;
                    sortDir.value = col === 'nome' || col === 'setor' ? 'asc' : 'desc';
                }
                saveState();
                filtroForm.submit();
            });
        });
        filtroNome?.addEventListener('input', ()=>{
            clearTimeout(debounce);
            debounce = setTimeout(()=>{
                saveState();
                filtroForm.submit();
            }, 450);
        });
        filtroForm.querySelector('[name="inicio"]')?.addEventListener('change', saveState);
        filtroForm.querySelector('[name="fim"]')?.addEventListener('change', saveState);
        clearFiltersLink?.addEventListener('click', clearSavedState);
        clearSavedButton?.addEventListener('click', ()=>{
            clearSavedState();
            window.location.href = 'index.php?route=auditorias/index';
        });
        filtroForm?.addEventListener('submit', ()=>{
            saveState();
            btnFiltrar.disabled = true;
            btnFiltrar.textContent = 'Filtrando...';
            skeleton.classList.remove('hidden');
        });
        // Duplicar
        const modalDup = document.getElementById('modalDuplicate');
        const btnDup = document.getElementById('btnDuplicate');
        const dupId = document.getElementById('dupId');
        const dupNome = document.getElementById('dupNome');
        const dupData = document.getElementById('dupData');
        document.querySelectorAll('[data-duplicate]').forEach((el)=>{
            el.addEventListener('click', ()=>{
                dupId.value = el.getAttribute('data-id');
                const nome = el.getAttribute('data-nome') || '';
                dupNome.value = nome ? (nome + ' (cópia)') : '';
                dupData.value = (new Date()).toISOString().slice(0,10);
                modalDup.classList.remove('hidden');
                modalDup.classList.add('flex');
            });
        });
        document.getElementById('cancelDuplicate')?.addEventListener('click', ()=>{
            modalDup.classList.add('hidden');
            modalDup.classList.remove('flex');
        });
        document.getElementById('duplicateForm')?.addEventListener('submit', ()=>{
            const b = document.getElementById('btnDuplicate');
            if (b) { b.disabled = true; b.textContent = 'Duplicando...'; }
        });
        
    })();
</script>
