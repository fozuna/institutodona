<?php
/** @var array $periodo */ /** @var array $clientes */ /** @var int $clienteId */ /** @var array $atividades */
use App\Core\DateHelper;
$qs = static fn(string $formato): string => 'index.php?route=cronograma/relatorioProximoMes&mes=' . urlencode($periodo['mes']) . '&cliente_id=' . (int)$clienteId . '&formato=' . $formato;
?>
<div class="p-6">
  <div class="flex flex-wrap justify-between items-center gap-2 mb-4">
    <h1 class="text-2xl font-bold text-brand-black">Atividades de <?= htmlspecialchars($periodo['label']) ?></h1>
    <div class="flex gap-2">
      <a class="px-3 py-2 rounded bg-gray-200 text-brand-brown" href="<?= htmlspecialchars($qs('xlsx')) ?>">Exportar XLSX</a>
      <a class="px-3 py-2 rounded bg-brand-red text-white" href="<?= htmlspecialchars($qs('pdf')) ?>">Baixar PDF</a>
    </div>
  </div>
  <form method="get" class="bg-white shadow rounded p-4 mb-4 flex flex-wrap items-end gap-3">
    <input type="hidden" name="route" value="cronograma/relatorioProximoMes" />
    <div>
      <label class="block text-sm" for="relMes">Mês</label>
      <input type="month" id="relMes" name="mes" value="<?= htmlspecialchars($periodo['mes']) ?>" class="border rounded p-2" />
    </div>
    <div>
      <label class="block text-sm" for="relCliente">Cliente</label>
      <select id="relCliente" name="cliente_id" class="border rounded p-2">
        <option value="0">Todos</option>
        <?php foreach ($clientes as $c): ?>
          <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id'] === $clienteId ? 'selected' : '' ?>><?= htmlspecialchars($c['nome_empresa']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="px-4 py-2 rounded bg-brand-red text-white" type="submit">Filtrar</button>
  </form>
  <div class="bg-white shadow rounded overflow-x-auto">
    <table class="min-w-full text-sm">
      <thead>
        <tr class="text-left border-b">
          <th class="p-3">Data</th><th class="p-3">Cliente</th><th class="p-3">Tópico</th><th class="p-3">Atividade</th>
          <th class="p-3">Unidade</th><th class="p-3">Responsável</th><th class="p-3">Modelo</th><th class="p-3">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($atividades)): ?>
          <tr><td class="p-4 text-gray-600" colspan="8">Nenhuma atividade planejada para este período.</td></tr>
        <?php else: foreach ($atividades as $a): ?>
          <tr class="border-b">
            <td class="p-3 whitespace-nowrap"><?= htmlspecialchars(DateHelper::formatDate((string)$a['data'])) ?></td>
            <td class="p-3"><?= htmlspecialchars((string)$a['cliente_nome']) ?></td>
            <td class="p-3"><?= htmlspecialchars((string)$a['topico']) ?></td>
            <td class="p-3"><?= htmlspecialchars((string)$a['atividade']) ?></td>
            <td class="p-3"><?= htmlspecialchars((string)($a['unidade'] ?? '')) ?></td>
            <td class="p-3"><?= htmlspecialchars((string)($a['responsavel'] ?? '')) ?></td>
            <td class="p-3"><?= htmlspecialchars((string)($a['modelo'] ?? '')) ?></td>
            <td class="p-3"><?= htmlspecialchars((string)$a['status']) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <p class="text-xs text-gray-500 mt-2"><?= count($atividades) ?> atividade(s) em cronogramas ativos.</p>
</div>
