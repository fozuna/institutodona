<?php
namespace App\Core;

/**
 * Monta a ficha imprimivel (HTML/PDF) de um registro do pilar de Pessoas.
 * Camada pura: recebe os dados ja carregados (e escopados pelo Model) e devolve
 * uma estrutura padronizada + HTML. Nao acessa banco nem sessao.
 */
final class PessoasFichaImpressao
{
    public const TIPOS = ['gap', 'feedback', 'acao', 'pdi', 'necessidade', 'avaliacao'];

    private static function d(?string $v): string
    {
        return $v !== null && $v !== '' ? DateHelper::formatDate($v) : '—';
    }

    private static function t(mixed $v): string
    {
        $s = trim((string)($v ?? ''));
        return $s !== '' ? $s : '—';
    }

    /**
     * @return array{titulo:string,tipo_label:string,cliente:string,colaborador:string,campos:array,secoes:array}
     */
    public static function montar(string $tipo, array $r, array $extra = []): array
    {
        $ficha = [
            'tipo_label' => '',
            'titulo' => self::t($r['titulo'] ?? ''),
            'cliente' => self::t($r['empresa_nome'] ?? ''),
            'colaborador' => self::t($r['colaborador_nome'] ?? ''),
            'campos' => [],
            'secoes' => [],
        ];
        switch ($tipo) {
            case 'gap':
                $ficha['tipo_label'] = 'GAP';
                $ficha['campos'] = [
                    ['Status', PessoasGestaoConfig::gapStatusLabels()[$r['status'] ?? ''] ?? self::t($r['status'] ?? '')],
                    ['Prioridade', PessoasGestaoConfig::gapPrioridadeLabels()[$r['prioridade'] ?? ''] ?? self::t($r['prioridade'] ?? '')],
                    ['Origem', self::t($r['origem'] ?? '')],
                    ['Ciclo de avaliação', self::t($r['ciclo_nome'] ?? '')],
                    ['Registrado em', self::d($r['created_at'] ?? null)],
                    ['Resolvido em', self::d($r['resolvido_em'] ?? null)],
                ];
                $ficha['secoes'][] = ['Descrição', self::t($r['descricao'] ?? '')];
                if (!empty($r['pergunta_snapshot'])) {
                    $ficha['secoes'][] = ['Critério avaliado', self::t($r['grupo_nome_snapshot'] ?? '') . ' — ' . self::t($r['pergunta_snapshot']) . ' (nota ' . self::t($r['nota'] ?? '') . ')'];
                }
                break;
            case 'feedback':
                $ficha['tipo_label'] = 'Feedback';
                $ficha['campos'] = [
                    ['Tipo', PessoasGestaoConfig::feedbackTipoLabels()[$r['tipo'] ?? ''] ?? self::t($r['tipo'] ?? '')],
                    ['Data do feedback', self::d($r['data_feedback'] ?? null)],
                    ['Registrado por', self::t($r['registrado_por_nome'] ?? '')],
                    ['GAP relacionado', self::t($r['gap_titulo'] ?? '')],
                    ['Ciclo de avaliação', self::t($r['ciclo_nome'] ?? '')],
                ];
                $ficha['secoes'] = [
                    ['Descrição', self::t($r['descricao'] ?? '')],
                    ['Situação', self::t($r['situacao'] ?? '')],
                    ['Comportamento', self::t($r['comportamento'] ?? '')],
                    ['Impacto', self::t($r['impacto'] ?? '')],
                    ['Orientação', self::t($r['orientacao'] ?? '')],
                    ['Próximo passo', self::t($r['proximo_passo'] ?? '')],
                ];
                break;
            case 'acao':
                $ficha['tipo_label'] = 'Ação de Melhoria';
                $ficha['campos'] = [
                    ['Status', PessoasGestaoConfig::acaoStatusLabels()[$r['status'] ?? ''] ?? self::t($r['status'] ?? '')],
                    ['Responsável', self::t($r['responsavel_nome'] ?? '')],
                    ['Início', self::d($r['data_inicio'] ?? null)],
                    ['Prazo', self::d($r['prazo'] ?? null)],
                    ['Concluída em', self::d($r['concluido_em'] ?? null)],
                    ['GAP de origem', self::t($extra['gap_titulo'] ?? '')],
                ];
                $ficha['secoes'] = [
                    ['Descrição', self::t($r['descricao'] ?? '')],
                    ['Conclusão', self::t($r['conclusao'] ?? '')],
                ];
                break;
            case 'pdi':
                $ficha['tipo_label'] = 'PDI';
                $ficha['campos'] = [
                    ['Status', PessoasGestaoConfig::pdiStatusLabels()[$r['status'] ?? ''] ?? self::t($r['status'] ?? '')],
                    ['Início', self::d($r['data_inicio'] ?? null)],
                    ['Fim previsto', self::d($r['data_fim_prevista'] ?? null)],
                    ['Concluído em', self::d($r['concluido_em'] ?? null)],
                ];
                $ficha['secoes'][] = ['Descrição', self::t($r['descricao'] ?? '')];
                $linhas = [];
                $labels = PessoasGestaoConfig::objetivoStatusLabels();
                foreach (($extra['objetivos'] ?? []) as $o) {
                    $linhas[] = [self::t($o['titulo'] ?? ''), $labels[$o['status'] ?? ''] ?? self::t($o['status'] ?? ''), self::d($o['prazo'] ?? null), self::t($o['criterio_sucesso'] ?? '')];
                }
                if ($linhas) {
                    $ficha['tabela'] = ['Objetivos', ['Objetivo', 'Status', 'Prazo', 'Critério de sucesso'], $linhas];
                }
                if (!empty($r['observacoes_conclusao'])) {
                    $ficha['secoes'][] = ['Observações de conclusão', self::t($r['observacoes_conclusao'])];
                }
                break;
            case 'necessidade':
                $ficha['tipo_label'] = 'Necessidade de Treinamento';
                $ficha['campos'] = [
                    ['Status', PessoasGestaoConfig::necessidadeStatusLabels()[$r['status'] ?? ''] ?? self::t($r['status'] ?? '')],
                    ['Prioridade', PessoasGestaoConfig::gapPrioridadeLabels()[$r['prioridade'] ?? ''] ?? self::t($r['prioridade'] ?? '')],
                    ['Ação de Melhoria', self::t($r['acao_titulo'] ?? '')],
                    ['Treinamento', self::t($r['treinamento_nome'] ?? '')],
                    ['Registrada em', self::d($r['created_at'] ?? null)],
                    ['Atendida em', self::d($r['atendida_em'] ?? null)],
                ];
                $ficha['secoes'][] = ['Descrição', self::t($r['descricao'] ?? '')];
                break;
            case 'avaliacao':
                $ficha['tipo_label'] = 'Avaliação de Desempenho';
                $ficha['titulo'] = self::t($r['ciclo_nome'] ?? '') . ' — ' . self::t($r['colaborador_nome'] ?? '');
                $ficha['campos'] = [
                    ['Modelo', self::t($r['modelo_nome'] ?? '')],
                    ['Status', self::t($r['status'] ?? '')],
                    ['Resultado', self::t($r['resultado'] ?? '')],
                    ['Avaliador', self::t($r['avaliador_nome'] ?? '')],
                    ['Departamento / Setor / Função', self::t($r['departamento'] ?? '') . ' / ' . self::t($r['setor'] ?? '') . ' / ' . self::t($r['funcao'] ?? '')],
                    ['Finalizada em', self::d($r['finalizado_em'] ?? null)],
                ];
                $linhas = [];
                foreach (($extra['respostas'] ?? []) as $x) {
                    $linhas[] = [self::t($x['grupo_nome_snapshot'] ?? ''), self::t($x['pergunta_snapshot'] ?? ''), self::t($x['resposta'] ?? '')];
                }
                if ($linhas) {
                    $ficha['tabela'] = ['Respostas', ['Grupo', 'Pergunta', 'Nota'], $linhas];
                }
                break;
        }
        return $ficha;
    }

    public static function html(array $ficha, string $emitidoPor, string $geradoEm, array $branding = [], bool $comBotaoImprimir = false): string
    {
        $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $logo = (string)($branding['logo_uri'] ?? '');
        $h = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>' . $e($ficha['tipo_label'] . ' — ' . $ficha['titulo']) . '</title>'
            . '<style>@page{size:A4 portrait;margin:14mm 12mm}body{font-family:DejaVu Sans,Arial,sans-serif;font-size:11px;color:#1f2937}'
            . 'h1{font-size:17px;margin:0 0 2px}h2{font-size:12px;margin:14px 0 4px;border-bottom:1px solid #d1d5db;padding-bottom:2px}'
            . '.top{border-bottom:2px solid #b91c1c;padding-bottom:6px;margin-bottom:10px}.muted{color:#6b7280}'
            . 'table{width:100%;border-collapse:collapse}td,th{border:1px solid #d1d5db;padding:4px 6px;vertical-align:top;text-align:left}'
            . 'th{background:#f3f4f6}.k{width:30%;background:#f9fafb;font-weight:bold}.txt{white-space:pre-wrap}'
            . '.foot{margin-top:16px;font-size:9px;color:#6b7280;border-top:1px solid #d1d5db;padding-top:4px}'
            . '.noprint{margin-bottom:10px}@media print{.noprint{display:none}}</style></head><body>';
        if ($comBotaoImprimir) {
            $h .= '<div class="noprint"><button onclick="window.print()">Imprimir</button></div>';
        }
        $h .= '<div class="top">';
        if ($logo !== '') {
            $h .= '<img src="' . $e($logo) . '" style="height:34px;float:right" alt="">';
        }
        $h .= '<div class="muted">' . $e($ficha['tipo_label']) . '</div><h1>' . $e($ficha['titulo']) . '</h1>'
            . '<div>Cliente: <b>' . $e($ficha['cliente']) . '</b> &nbsp;|&nbsp; Colaborador: <b>' . $e($ficha['colaborador']) . '</b></div></div>';
        $h .= '<table>';
        foreach ($ficha['campos'] as [$k, $v]) {
            $h .= '<tr><td class="k">' . $e($k) . '</td><td>' . $e($v) . '</td></tr>';
        }
        $h .= '</table>';
        foreach ($ficha['secoes'] as [$tit, $txt]) {
            $h .= '<h2>' . $e($tit) . '</h2><div class="txt">' . $e($txt) . '</div>';
        }
        if (!empty($ficha['tabela'])) {
            [$tit, $cols, $linhas] = $ficha['tabela'];
            $h .= '<h2>' . $e($tit) . '</h2><table><tr>';
            foreach ($cols as $c) {
                $h .= '<th>' . $e($c) . '</th>';
            }
            $h .= '</tr>';
            foreach ($linhas as $l) {
                $h .= '<tr>';
                foreach ($l as $c) {
                    $h .= '<td>' . $e($c) . '</td>';
                }
                $h .= '</tr>';
            }
            $h .= '</table>';
        }
        $h .= '<div class="foot">Emitido por ' . $e($emitidoPor) . ' em ' . $e($geradoEm) . '</div></body></html>';
        return $h;
    }
}
