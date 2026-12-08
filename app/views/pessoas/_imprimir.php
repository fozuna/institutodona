<?php /** @var string $imprimirTipo */ /** @var int $imprimirId */ ?>
<div class="flex justify-end gap-2 text-sm">
  <a class="px-3 py-2 rounded bg-gray-200 text-brand-brown" target="_blank" rel="noopener" href="index.php?route=pessoas/imprimir&tipo=<?= htmlspecialchars($imprimirTipo) ?>&id=<?= (int)$imprimirId ?>">Imprimir</a>
  <a class="px-3 py-2 rounded bg-brand-red text-white" href="index.php?route=pessoas/imprimir&tipo=<?= htmlspecialchars($imprimirTipo) ?>&id=<?= (int)$imprimirId ?>&formato=pdf">Baixar PDF</a>
</div>
