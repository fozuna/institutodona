<?php
/**
 * Item 15: contraste (WCAG AA) do tema. Verifica estaticamente os pares
 * texto/fundo definidos em theme.css contra o minimo de 4,5:1. A medicao real
 * em navegador (viewport mobile, tema claro e escuro) foi feita na entrega; este
 * teste impede regressao dos pares corrigidos.
 */
function ok(string $m): void { echo "OK: $m\n"; }
function failFast(string $m): void { echo "FAIL: $m\n"; exit(1); }
function lum(string $hex): float {
    $hex = ltrim($hex, '#'); $c = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    foreach ($c as &$v) { $v /= 255; $v = $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4); }
    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}
function ratio(string $a, string $b): float { $x = lum($a); $y = lum($b); return (max($x, $y) + 0.05) / (min($x, $y) + 0.05); }

$css = (string)file_get_contents(__DIR__ . '/../../public_html/assets/css/theme.css');

// Pares (regra CSS => [cor do texto, fundos onde aparece])
$pares = [
    '.dark .text-gray-400' => ['#b4bcc8', ['#111827', '#1f2937', '#374151']],
    '.dark .text-gray-500' => ['#aab2bf', ['#111827', '#1f2937', '#374151']],
    '.dark .text-gray-600' => ['#cbd5e1', ['#111827', '#1f2937', '#0f172a']],
    '.dark .text-gray-700' => ['#d1d5db', ['#111827', '#1f2937']],
    '.dark .text-gray-800, .dark .text-gray-900' => ['#e5e7eb', ['#111827', '#1f2937']],
    '.dark .text-red-700' => ['#fca5a5', ['#111827', '#1f2937']],
    '.dark .text-green-700' => ['#86efac', ['#111827', '#1f2937']],
    '.dark .text-amber-700' => ['#fcd34d', ['#111827', '#1f2937']],
    '.dark .text-brand-brown' => ['#cbd5e1', ['#111827', '#0f172a', '#1f2937']],
    '.dark .text-brand-red' => ['#ff7a59', ['#111827', '#1f2937']],
    '.dark .text-brand-orange' => ['#fb923c', ['#111827', '#1f2937']],
    'html .text-gray-400' => ['#6b7280', ['#ffffff']],
    'html .text-gray-500' => ['#5b6472', ['#ffffff', '#f3f4f6']],
    'html .text-brand-pink' => ['#be3a54', ['#ffffff']],
    '.bg-brand-pink.text-white' => ['#111827', ['#f77f89']],
];
foreach ($pares as $regra => [$fg, $bgs]) {
    if (strpos($css, $regra) === false) { failFast("theme.css sem a regra '$regra'"); }
    if (stripos($css, $fg) === false) { failFast("Regra '$regra' nao usa a cor $fg"); }
    foreach ($bgs as $bg) {
        if (ratio($fg, $bg) < 4.5) { failFast(sprintf("Contraste insuficiente em '%s': %s sobre %s = %.2f:1", $regra, $fg, $bg, ratio($fg, $bg))); }
    }
}
ok('Pares de texto/fundo corrigidos atingem >= 4,5:1 (claro e escuro)');

// Laranja da marca: texto branco sobre fundo laranja
if (!preg_match('/--brand-orange:\s*(#[0-9a-f]{6})/i', $css, $m)) { failFast('--brand-orange ausente'); }
if (ratio('#ffffff', $m[1]) < 4.5) { failFast('Texto branco sobre --brand-orange abaixo de 4,5:1'); }
ok('Texto branco sobre o laranja da marca >= 4,5:1');

// Barra superior acompanha o tema escuro (hamburger usa currentColor)
if (!preg_match('/\.dark \.app-topbar\s*\{[^}]*background/', $css)) { failFast('Barra superior sem fundo escuro no tema escuro'); }
ok('Barra superior possui fundo escuro no tema escuro');

// Dashboard: pill ativo e agenda
$dash = (string)file_get_contents(__DIR__ . '/../views/dashboard/kanban.php');
if (!preg_match('/\.dash-pill\.is-active,\.dash-pill:hover\{[^}]*color:(#[0-9a-f]{6})/i', $dash, $m) || ratio($m[1], '#dbeafe') < 4.5) { failFast('Pill ativo do Dashboard abaixo de 4,5:1'); }
ok('Dashboard: pill ativo >= 4,5:1');
$ag = (string)file_get_contents(__DIR__ . '/../views/agenda/index.php');
if (!preg_match('/\.agenda-empty\s*\{\s*color:\s*(#[0-9a-f]{6})/i', $ag, $m) || ratio($m[1], '#ffffff') < 4.5) { failFast('Agenda "Nenhum evento" abaixo de 4,5:1'); }
ok('Agenda: texto "Nenhum evento" >= 4,5:1');
echo "\nTODOS OS TESTES PASSARAM\n";
