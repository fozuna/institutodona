<?php
/** @var array $periodo */ /** @var array $atividades */ /** @var array $branding */ /** @var string $clienteNome */ /** @var string $emitidoPor */ /** @var string $geradoEm */
use App\Core\DateHelper;
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$logo = (string)($branding['logo_uri'] ?? '');
?>
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><title>Atividades de <?= $e($periodo['label']) ?></title>
<style>
@page{size:A4 landscape;margin:12mm}
body{font-family:DejaVu Sans,Arial,sans-serif;font-size:10px;color:#1f2937}
h1{font-size:16px;margin:0}.top{border-bottom:2px solid #b91c1c;padding-bottom:6px;margin-bottom:8px}.muted{color:#6b7280}
table{width:100%;border-collapse:collapse}th,td{border:1px solid #d1d5db;padding:3px 5px;text-align:left;vertical-align:top}th{background:#f3f4f6}
.foot{margin-top:10px;font-size:9px;color:#6b7280}
</style></head><body>
<div class="top">
  <?php if ($logo !== ''): ?><img src="<?= $e($logo) ?>" style="height:32px;float:right" alt=""><?php endif; ?>
  <h1>Atividades de <?= $e($periodo['label']) ?></h1>
  <div class="muted">Cliente: <?= $e($clienteNome !== '' ? $clienteNome : 'Todos os clientes do seu escopo') ?> · Período: <?= $e(DateHelper::formatDate($periodo['inicio'])) ?> a <?= $e(DateHelper::formatDate($periodo['fim'])) ?></div>
</div>
<table>
  <tr><th>Data</th><th>Cliente</th><th>Tópico</th><th>Atividade</th><th>Unidade</th><th>Responsável</th><th>Modelo</th><th>Status</th></tr>
  <?php if (empty($atividades)): ?>
    <tr><td colspan="8">Nenhuma atividade planejada para este período.</td></tr>
  <?php else: foreach ($atividades as $a): ?>
    <tr>
      <td><?= $e(DateHelper::formatDate((string)$a['data'])) ?></td><td><?= $e($a['cliente_nome']) ?></td><td><?= $e($a['topico']) ?></td>
      <td><?= $e($a['atividade']) ?></td><td><?= $e($a['unidade'] ?? '') ?></td><td><?= $e($a['responsavel'] ?? '') ?></td>
      <td><?= $e($a['modelo'] ?? '') ?></td><td><?= $e($a['status']) ?></td>
    </tr>
  <?php endforeach; endif; ?>
</table>
<div class="foot"><?= count($atividades) ?> atividade(s) · Emitido por <?= $e($emitidoPor) ?> em <?= $e($geradoEm) ?></div>
</body></html>
