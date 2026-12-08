<?php
namespace App\Core;

/**
 * Regra única de sequência das atividades do Cronograma.
 *
 * Sequência planejada = data da ocorrência (eventos sem data por último),
 * depois a numeração presente no nome da atividade em ordem NATURAL
 * ("Etapa 2" antes de "Etapa 10"), depois o id (desempate determinístico).
 * Nenhum campo novo é necessário: a numeração das etapas já vive no nome.
 */
final class CronogramaOrdering
{
    private static ?\Collator $collator = null;
    private static bool $collatorResolved = false;

    /** Comparação de texto sem diferenciar maiúsculas e com números em ordem natural. */
    public static function compareText($left, $right): int
    {
        $left = (string)$left;
        $right = (string)$right;
        if (!self::$collatorResolved) {
            self::$collatorResolved = true;
            if (class_exists('Collator')) {
                $collator = new \Collator('pt_BR');
                $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
                self::$collator = $collator;
            }
        }
        if (self::$collator !== null) {
            $result = self::$collator->compare($left, $right);
            return $result === false ? 0 : (int)$result;
        }
        $result = strnatcasecmp($left, $right);
        return $result <=> 0;
    }

    /** Compara duas ocorrências pela sequência planejada (data, atividade natural, id). */
    public static function compareEvents(array $a, array $b): int
    {
        $dataA = (string)($a['data'] ?? '');
        $dataB = (string)($b['data'] ?? '');
        if (($dataA === '') !== ($dataB === '')) {
            return $dataA === '' ? 1 : -1;
        }
        $result = strcmp($dataA, $dataB);
        if ($result === 0) {
            $result = self::compareText($a['atividade'] ?? '', $b['atividade'] ?? '');
        }
        if ($result === 0) {
            $result = ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
        }
        return $result <=> 0;
    }

    /** Ordena ocorrências pela sequência planejada (determinística). */
    public static function sortEvents(array $events): array
    {
        usort($events, [self::class, 'compareEvents']);
        return $events;
    }

    /**
     * Numeracao inicial do nome da atividade ("1.", "2 -", "1.2 Plano" => [1], [2], [1,2]),
     * ou null quando a atividade nao e numerada.
     */
    public static function leadingNumber($text): ?array
    {
        if (!preg_match('/^\s*(\d+(?:\.\d+)*)(?=[\s.\-:)\x{2013}]|$)/u', (string)$text, $m)) {
            return null;
        }
        return array_map('intval', explode('.', $m[1]));
    }

    private static function compareNumberPaths(array $a, array $b): int
    {
        $len = max(count($a), count($b));
        for ($i = 0; $i < $len; $i++) {
            $cmp = ($a[$i] ?? -1) <=> ($b[$i] ?? -1);
            if ($cmp !== 0) {
                return $cmp;
            }
        }
        return 0;
    }

    /**
     * Sequencia padrao da GRADE (series de atividades), usada em todas as
     * visualizacoes quando o usuario nao escolhe uma coluna:
     *  1. Topicos na ordem do cadastro (menor id de serie do topico);
     *  2. Dentro do topico, atividades numeradas ("1.", "2.", "10.") em ordem
     *     numerica, antes das nao numeradas;
     *  3. Demais atividades (e desempate) na ordem do cadastro (id da serie).
     */
    public static function sortSeriesBySequence(array $grid, int $direction = 1): array
    {
        $topicRank = [];
        foreach ($grid as $row) {
            $key = mb_strtolower(trim((string)($row['topico'] ?? '')));
            $id = (int)($row['serie_id'] ?? 0);
            if (!isset($topicRank[$key]) || $id < $topicRank[$key]) {
                $topicRank[$key] = $id;
            }
        }
        usort($grid, static function (array $a, array $b) use ($topicRank, $direction): int {
            $ka = mb_strtolower(trim((string)($a['topico'] ?? '')));
            $kb = mb_strtolower(trim((string)($b['topico'] ?? '')));
            $result = $topicRank[$ka] <=> $topicRank[$kb];
            if ($result === 0 && $ka !== $kb) {
                $result = strcmp($ka, $kb);
            }
            if ($result === 0) {
                $na = self::leadingNumber($a['atividade'] ?? '');
                $nb = self::leadingNumber($b['atividade'] ?? '');
                if ($na !== null && $nb !== null) {
                    $result = self::compareNumberPaths($na, $nb);
                } elseif (($na === null) !== ($nb === null)) {
                    $result = $na === null ? 1 : -1;
                }
            }
            if ($result === 0) {
                $result = ((int)($a['serie_id'] ?? 0)) <=> ((int)($b['serie_id'] ?? 0));
            }
            return $result * $direction;
        });
        return $grid;
    }
}
