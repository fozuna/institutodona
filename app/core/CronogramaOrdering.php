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
}
