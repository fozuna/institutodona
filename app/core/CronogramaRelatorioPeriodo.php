<?php
namespace App\Core;

use DateTimeImmutable;

/** Periodo mensal do relatorio de atividades do Cronograma (padrao: proximo mes). */
final class CronogramaRelatorioPeriodo
{
    private const MESES = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    /**
     * @param ?string $mes formato YYYY-MM; vazio ou invalido => proximo mes em relacao a $hoje
     * @return array{mes:string,inicio:string,fim:string,label:string}
     */
    public static function resolver(?string $mes, ?DateTimeImmutable $hoje = null): array
    {
        $hoje = $hoje ?? new DateTimeImmutable('today');
        $mes = trim((string)$mes);
        $base = null;
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $mes, $m) === 1) {
            $base = new DateTimeImmutable($m[1] . '-' . $m[2] . '-01');
        }
        if ($base === null) {
            $base = $hoje->modify('first day of next month');
        }
        $primeiro = $base->modify('first day of this month');
        $ultimo = $base->modify('last day of this month');
        return [
            'mes' => $primeiro->format('Y-m'),
            'inicio' => $primeiro->format('Y-m-d'),
            'fim' => $ultimo->format('Y-m-d'),
            'label' => self::MESES[(int)$primeiro->format('n')] . ' de ' . $primeiro->format('Y'),
        ];
    }
}
