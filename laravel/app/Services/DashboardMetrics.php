<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\EmailSend;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Metriche della dashboard calcolate solo da dati interni (fase 1): post
 * pubblicati, uscite sui canali, commenti ricevuti, risposte AI, aperture
 * newsletter SMTP. Visualizzazioni e copertura arriveranno dagli insights
 * delle piattaforme (fase 2, sotto-piano F).
 *
 * Le aggregazioni per periodo/mese/settimana si fanno in PHP e non in SQL:
 * niente funzioni data specifiche di MariaDB (i test girano su SQLite) e i
 * volumi (un anno o poco più di un account o di un manager) restano piccoli.
 */
class DashboardMetrics
{
    private const SPARK_POINTS = 7;
    /** Granularità della serie «Andamento comunicazione» in base alla durata del periodo. */
    private const DAILY_MAX_DAYS = 31;
    private const WEEKLY_MAX_DAYS = 120;
    private const MONTHS_IT = [1 => 'Gen', 'Feb', 'Mar', 'Apr', 'Mag', 'Giu', 'Lug', 'Ago', 'Set', 'Ott', 'Nov', 'Dic'];
    private const MONTHS_IT_LONG = [1 => 'Gennaio', 'Febbraio', 'Marzo', 'Aprile', 'Maggio', 'Giugno', 'Luglio', 'Agosto', 'Settembre', 'Ottobre', 'Novembre', 'Dicembre'];

    private Carbon $now;

    /** Periodo scelto: giorni inclusi, $start alle 00:00 e $end esclusivo (giorno dopo "to" alle 00:00). */
    private Carbon $start;
    private Carbon $end;

    /**
     * $from/$to: giorni Y-m-d del filtro dashboard (inclusi). Assenti o non
     * validi → anno corrente (1 gen – 31 dic); invertiti → scambiati.
     */
    public function __construct(private User $me, private ?int $scopedUserId = null, ?string $from = null, ?string $to = null)
    {
        $this->now = now();

        $from = Post::validDay($from);
        $to = Post::validDay($to);
        if ($from === null || $to === null) {
            $from = $this->now->copy()->startOfYear()->toDateString();
            $to = $this->now->copy()->endOfYear()->toDateString();
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $this->start = Carbon::parse($from)->startOfDay();
        $this->end = Carbon::parse($to)->addDay()->startOfDay();
    }

    /** Periodo effettivo, per UI e MCP. */
    public function period(): array
    {
        return [
            'from' => $this->start->toDateString(),
            'to' => $this->end->copy()->subDay()->toDateString(),
            'days' => $this->days(),
        ];
    }

    private function days(): int
    {
        return (int) $this->start->diffInDays($this->end);
    }

    public function toArray(): array
    {
        // Eventi da caricare: dal periodo precedente a quello scelto (trend).
        $from = $this->start->copy()->subDays($this->days());

        // Una riga per ogni uscita post×canale (il canale ha un id remoto).
        $outputs = $this->posts()
            ->where('published_at', '>=', $from)
            ->get(['id', 'published_at', 'channels'])
            ->flatMap(fn (Post $p) => collect($p->channels ?? [])
                ->filter(fn ($c) => is_array($c) && !empty($c['on']) && !empty($c['id']))
                ->keys()
                ->map(fn ($channel) => ['post_id' => $p->id, 'channel' => $channel, 'at' => $p->published_at]));

        $comments = Comment::query()
            ->whereIn('post_id', $this->posts()->select('id'))
            ->where(fn ($q) => $q->where('message_created_time', '>=', $from)->orWhere('reply_created_time', '>=', $from))
            ->get(['channel', 'message_created_time', 'reply_id', 'reply_created_time']);

        $received = $comments
            ->filter(fn ($c) => $c->message_created_time)
            ->map(fn ($c) => ['channel' => $c->channel, 'at' => $c->message_created_time]);
        $replies = $comments
            ->filter(fn ($c) => $c->reply_id && $c->reply_created_time)
            ->map(fn ($c) => ['channel' => $c->channel, 'at' => $c->reply_created_time]);
        $postsOut = $outputs->unique('post_id');

        $start = $this->start;

        return [
            'period' => $this->period(),
            'stats' => [
                'posts' => $this->stat($postsOut),
                'outputs' => $this->stat($outputs),
                'comments' => $this->stat($received),
                'replies' => $this->stat($replies),
            ],
            'granularity' => $this->granularity(),
            'series' => $this->series($postsOut, $received),
            'channels' => collect(array_keys(User::CHANNELS))->map(fn ($id) => [
                'id' => $id,
                'posts' => $this->between($outputs->where('channel', $id), $start)->count(),
                'comments' => $this->between($received->where('channel', $id), $start)->count(),
                'replies' => $this->between($replies->where('channel', $id), $start)->count(),
                'opens' => $id === 'newsletter' ? $this->newsletterOpens($start) : null,
            ])->all(),
        ];
    }

    private function posts(): Builder
    {
        return Post::query()->visibleTo($this->me, $this->scopedUserId);
    }

    private function between(Collection $events, Carbon $from, ?Carbon $to = null): Collection
    {
        $to ??= $this->end;

        return $events->filter(fn ($e) => $e['at'] >= $from && $e['at'] < $to);
    }

    /**
     * Valore nel periodo, variazione % sul periodo precedente di pari durata
     * (null se è vuoto: una percentuale su zero non dice nulla) e andamento
     * del periodo diviso in 7 tratti uguali per il mini-grafico.
     */
    private function stat(Collection $events): array
    {
        $current = $this->between($events, $this->start)->count();
        $previous = $this->between($events, $this->start->copy()->subDays($this->days()), $this->start)->count();

        $slice = ($this->end->getTimestamp() - $this->start->getTimestamp()) / self::SPARK_POINTS;
        $spark = [];
        for ($i = 0; $i < self::SPARK_POINTS; $i++) {
            $from = $this->start->copy()->addSeconds((int) round($slice * $i));
            $to = $this->start->copy()->addSeconds((int) round($slice * ($i + 1)));
            $spark[] = $this->between($events, $from, $to)->count();
        }

        return [
            'value' => $current,
            'trend' => $previous > 0 ? (int) round(($current - $previous) / $previous * 100) : null,
            'spark' => $spark,
        ];
    }

    /** day (≤ 31 giorni) · week (≤ 120) · month. */
    private function granularity(): string
    {
        return match (true) {
            $this->days() <= self::DAILY_MAX_DAYS => 'day',
            $this->days() <= self::WEEKLY_MAX_DAYS => 'week',
            default => 'month',
        };
    }

    /**
     * Serie «Andamento comunicazione» sul periodo scelto: un punto per giorno,
     * per blocco di 7 giorni dall'inizio periodo (ultimo anche parziale) o per
     * mese di calendario tagliato ai bordi del periodo.
     * Ogni punto: label (asse), title (tooltip), posts, comments.
     */
    private function series(Collection $posts, Collection $comments): array
    {
        $granularity = $this->granularity();
        $multiYear = $this->start->year !== $this->end->copy()->subDay()->year;
        $points = [];

        $cursor = $granularity === 'month' ? $this->start->copy()->startOfMonth() : $this->start->copy();
        while ($cursor < $this->end) {
            $next = match ($granularity) {
                'day' => $cursor->copy()->addDay(),
                'week' => $cursor->copy()->addDays(7),
                'month' => $cursor->copy()->addMonth(),
            };
            $from = $cursor->max($this->start);
            $to = $next->min($this->end);
            $last = $to->copy()->subDay();

            [$label, $title] = match ($granularity) {
                'day' => [$this->dayLabel($from), $this->dayLabel($from, true)],
                'week' => [$this->dayLabel($from), $from->isSameDay($last)
                    ? $this->dayLabel($from, true)
                    : $from->day.($from->month === $last->month ? '' : ' '.strtolower(self::MONTHS_IT[$from->month])).'–'.$this->dayLabel($last, true)],
                'month' => [self::MONTHS_IT[$from->month].($multiYear ? ' '.$from->format('y') : ''), self::MONTHS_IT_LONG[$from->month].' '.$from->year],
            };

            $points[] = [
                'label' => $label,
                'title' => $title,
                'posts' => $this->between($posts, $from, $to)->count(),
                'comments' => $this->between($comments, $from, $to)->count(),
            ];
            $cursor = $next;
        }

        return $points;
    }

    /** «3 nov» o, con anno, «3 nov 2026». */
    private function dayLabel(Carbon $day, bool $withYear = false): string
    {
        return $day->day.' '.strtolower(self::MONTHS_IT[$day->month]).($withYear ? ' '.$day->year : '');
    }

    /** Aperture tracciate dal pixel: solo newsletter SMTP custom. */
    private function newsletterOpens(Carbon $from): int
    {
        return EmailSend::query()
            ->whereIn('post_id', $this->posts()->select('id'))
            ->where('opened_at', '>=', $from)
            ->where('opened_at', '<', $this->end)
            ->count();
    }
}
