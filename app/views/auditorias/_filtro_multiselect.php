<?php
/**
 * Item 11: seletor de selecao multipla reutilizado pelos filtros do cabecalho
 * de Auditorias (Empresa, Departamento, Setor, Status, Farol).
 *
 * Sem biblioteca externa: botao + painel de checkboxes nativos (os proprios
 * <input name="x[]"> sao enviados no GET), chips com remocao individual,
 * "Limpar" e busca interna quando ha muitas opcoes. O comportamento (abrir,
 * fechar, chips, teclado, envio) fica no script da view index.php, marcado por
 * [data-multiselect].
 *
 * @var array{
 *   id:string, name:string, label:string, all:string, col?:string,
 *   options:array<int,array{value:string,label:string,sub?:string,clientes?:string}>,
 *   selected:array<int,string>, emptyHint?:string, dependsOn?:string
 * } $ms
 */
$msId = 'ms-' . preg_replace('/[^a-z0-9_-]/i', '', (string)$ms['id']);
$msSelected = array_map('strval', $ms['selected'] ?? []);
$msOptions = $ms['options'] ?? [];
$msSearchable = count($msOptions) > 8;
$msLabelByValue = [];
foreach ($msOptions as $opt) {
    $msLabelByValue[(string)$opt['value']] = (string)$opt['label'];
}
?>
<div class="<?= htmlspecialchars($ms['col'] ?? 'md:col-span-2') ?> relative" data-multiselect
     data-ms-id="<?= htmlspecialchars((string)$ms['id']) ?>"
     data-ms-all="<?= htmlspecialchars((string)$ms['all']) ?>"
     <?php if (!empty($ms['dependsOn'])): ?>data-ms-depends-on="<?= htmlspecialchars((string)$ms['dependsOn']) ?>"<?php endif; ?>>
    <span class="block text-sm" id="<?= $msId ?>-label"><?= htmlspecialchars((string)$ms['label']) ?></span>
    <button type="button" id="<?= $msId ?>-btn" data-ms-toggle
            class="border rounded p-2 w-full text-left bg-white flex items-center justify-between gap-2"
            aria-haspopup="true" aria-expanded="false" aria-controls="<?= $msId ?>-panel"
            aria-labelledby="<?= $msId ?>-label <?= $msId ?>-btn">
        <span data-ms-summary class="truncate text-sm"><?= count($msSelected) === 0 ? htmlspecialchars((string)$ms['all']) : (count($msSelected) . ' selecionado(s)') ?></span>
        <span data-feather="chevron-down" class="h-4 w-4 shrink-0 text-gray-500" aria-hidden="true"></span>
    </button>
    <div data-ms-chips class="flex flex-wrap gap-1 mt-1 max-h-16 overflow-y-auto" aria-live="polite">
        <?php foreach ($msSelected as $val): ?>
            <?php if (!isset($msLabelByValue[$val])) { continue; } ?>
            <span class="inline-flex items-center gap-1 bg-gray-100 text-brand-brown rounded px-2 py-0.5 text-xs max-w-full" data-ms-chip="<?= htmlspecialchars($val) ?>">
                <span class="truncate"><?= htmlspecialchars($msLabelByValue[$val]) ?></span>
                <button type="button" class="font-bold leading-none px-1" data-ms-remove="<?= htmlspecialchars($val) ?>"
                        aria-label="Remover <?= htmlspecialchars($msLabelByValue[$val]) ?> do filtro <?= htmlspecialchars((string)$ms['label']) ?>">&times;</button>
            </span>
        <?php endforeach; ?>
    </div>
    <div id="<?= $msId ?>-panel" data-ms-panel hidden role="group" aria-labelledby="<?= $msId ?>-label"
         class="absolute z-20 mt-1 left-0 w-full md:min-w-[15rem] max-h-72 overflow-auto bg-white border rounded shadow-lg p-2 space-y-1">
        <div class="flex items-center gap-2">
            <?php if ($msSearchable): ?>
                <input type="search" data-ms-search class="border rounded p-1 text-sm w-full" placeholder="Buscar..."
                       aria-label="Buscar em <?= htmlspecialchars((string)$ms['label']) ?>" autocomplete="off" />
            <?php endif; ?>
            <button type="button" data-ms-clear class="text-xs underline text-brand-brown whitespace-nowrap ml-auto"
                    aria-label="Limpar filtro <?= htmlspecialchars((string)$ms['label']) ?>">Limpar</button>
        </div>
        <?php if (empty($msOptions)): ?>
            <div class="text-xs text-gray-500 p-1"><?= htmlspecialchars((string)($ms['emptyHint'] ?? 'Nenhuma opção disponível.')) ?></div>
        <?php endif; ?>
        <?php foreach ($msOptions as $opt): ?>
            <label class="flex items-center gap-2 text-sm p-1 rounded hover:bg-gray-50 cursor-pointer" data-ms-option>
                <input type="checkbox" name="<?= htmlspecialchars((string)$ms['name']) ?>" value="<?= htmlspecialchars((string)$opt['value']) ?>"
                       data-ms-input data-ms-label="<?= htmlspecialchars((string)$opt['label']) ?>"
                       <?php if (isset($opt['clientes'])): ?>data-clientes="<?= htmlspecialchars((string)$opt['clientes']) ?>"<?php endif; ?>
                       <?= in_array((string)$opt['value'], $msSelected, true) ? 'checked' : '' ?> />
                <span><?= htmlspecialchars((string)$opt['label']) ?><?php if (!empty($opt['sub'])): ?> <span class="text-xs text-gray-500">· <?= htmlspecialchars((string)$opt['sub']) ?></span><?php endif; ?></span>
            </label>
        <?php endforeach; ?>
        <div data-ms-noresults hidden class="text-xs text-gray-500 p-1">Nenhum resultado.</div>
    </div>
</div>
