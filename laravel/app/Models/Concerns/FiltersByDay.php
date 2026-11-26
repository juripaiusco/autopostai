<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Filtro per periodo delle liste (DateRangePicker in UI, from/to in MCP):
 * giorni Y-m-d inclusi, estremi opzionali, valori non validi ignorati.
 */
trait FiltersByDay
{
    /** Giorno Y-m-d valido (es. 2026-11-26) o null. */
    public static function validDay(?string $day): ?string
    {
        if ($day === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            return null;
        }

        [$y, $m, $d] = array_map('intval', explode('-', $day));

        return checkdate($m, $d, $y) ? $day : null;
    }

    /**
     * Righe con $column nel periodo. Con un estremo valido le righe con
     * $column NULL escono (whereDate su NULL è falso).
     */
    public function scopeBetweenDays(Builder $query, string $column, ?string $from, ?string $to): Builder
    {
        $from = self::validDay($from);
        $to = self::validDay($to);

        return $query
            ->when($from, fn (Builder $q) => $q->whereDate($column, '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate($column, '<=', $to));
    }
}
