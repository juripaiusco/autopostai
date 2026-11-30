<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Contact;
use App\Models\FollowerSnapshot;
use App\Models\Post;
use App\Models\PostInsight;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Metriche della dashboard: dati interni (post pubblicati, uscite sui canali,
 * commenti ricevuti, risposte AI, aperture newsletter SMTP) e insights delle
 * piattaforme letti dal worker (fase 2, sotto-piano F): visualizzazioni e
 * persone raggiunte per post, follower giornalieri per account.
 *
 * Gli insights sono valori lifetime del post e contano nel periodo della sua
 * data di pubblicazione. "Persone raggiunte" è la somma per post: chi ha visto
 * due post conta due volte (non sono utenti unici reali).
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

    /** Canale del filtro dashboard (chiave di User::CHANNELS); null = tutti. */
    private ?string $channel;

    /**
     * $from/$to: giorni Y-m-d del filtro dashboard (inclusi). Assenti o non
     * validi → anno corrente (1 gen – 31 dic); invertiti → scambiati.
     * $channel: restringe tutte le metriche a un canale; non valido → tutti.
     */
    public function __construct(private User $me, private ?int $scopedUserId = null, ?string $from = null, ?string $to = null, ?string $channel = null)
    {
        $this->now = now();
        $this->channel = self::validChannel($channel);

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

    /** Chiave di User::CHANNELS o null (tutti). */
    public static function validChannel(?string $channel): ?string
    {
        return $channel !== null && array_key_exists($channel, User::CHANNELS) ? $channel : null;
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

        $postRows = $this->posts()
            ->where('published_at', '>=', $from)
            ->get(['id', 'published_at', 'channels']);

        // Una riga per ogni uscita post×canale (il canale ha un id remoto).
        $outputs = $postRows
            ->flatMap(fn (Post $p) => collect($p->channels ?? [])
                ->filter(fn ($c) => is_array($c) && !empty($c['on']) && !empty($c['id']))
                ->keys()
                ->map(fn ($channel) => ['post_id' => $p->id, 'channel' => $channel, 'at' => $p->published_at]))
            ->when($this->channel, fn ($c) => $c->where('channel', $this->channel));

        $comments = Comment::query()
            ->whereIn('post_id', $this->posts()->select('id'))
            ->where(fn ($q) => $q->where('message_created_time', '>=', $from)->orWhere('reply_created_time', '>=', $from))
            ->when($this->channel, fn ($q) => $q->where('channel', $this->channel))
            ->get(['channel', 'message_created_time', 'reply_id', 'reply_created_time']);

        $received = $comments
            ->filter(fn ($c) => $c->message_created_time)
            ->map(fn ($c) => ['channel' => $c->channel, 'at' => $c->message_created_time]);
        $replies = $comments
            ->filter(fn ($c) => $c->reply_id && $c->reply_created_time)
            ->map(fn ($c) => ['channel' => $c->channel, 'at' => $c->reply_created_time]);
        $postsOut = $outputs->unique('post_id');
        // Insights dei social + newsletter SMTP mappata sugli stessi KPI, così i
        // canali si confrontano tra loro (totali, serie, per canale).
        $insights = $this->insights($outputs)->concat($this->newsletterEvents($postRows))
            ->when($this->channel, fn ($c) => $c->where('channel', $this->channel))
            ->values();
        $followers = $this->followers();

        $start = $this->start;

        return [
            'period' => $this->period(),
            'channel' => $this->channel,
            'stats' => [
                'posts' => $this->stat($postsOut),
                'outputs' => $this->stat($outputs),
                'comments' => $this->stat($received),
                'replies' => $this->stat($replies),
                'views' => $this->stat($insights, 'views'),
                'reach' => $this->stat($insights, 'reach'),
                'reactions' => $this->stat($insights, 'reactions'),
                // Follower: istantanea (non un conteggio di eventi), quindi niente trend %
                // né mini-grafico; delta = variazione nel periodo.
                'followers' => $this->followersStat($followers),
            ],
            'granularity' => $this->granularity(),
            'series' => $this->series($postsOut, $received, $insights),
            // Con il filtro canale la ripartizione si riduce a quel canale.
            'channels' => collect($this->channel ? [$this->channel] : array_keys(User::CHANNELS))->map(fn ($id) => [
                'id' => $id,
                'posts' => $this->between($outputs->where('channel', $id), $start)->count(),
                'comments' => $this->between($received->where('channel', $id), $start)->count(),
                'replies' => $this->between($replies->where('channel', $id), $start)->count(),
                ...$this->channelInsights($this->between($insights->where('channel', $id), $start)),
                'followers' => $followers[$id]['value'] ?? null,
                'followers_delta' => $followers[$id]['delta'] ?? null,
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
    private function stat(Collection $events, ?string $field = null): array
    {
        $current = $this->total($this->between($events, $this->start), $field);
        $previous = $this->total($this->between($events, $this->start->copy()->subDays($this->days()), $this->start), $field);

        $slice = ($this->end->getTimestamp() - $this->start->getTimestamp()) / self::SPARK_POINTS;
        $spark = [];
        for ($i = 0; $i < self::SPARK_POINTS; $i++) {
            $from = $this->start->copy()->addSeconds((int) round($slice * $i));
            $to = $this->start->copy()->addSeconds((int) round($slice * ($i + 1)));
            $spark[] = $this->total($this->between($events, $from, $to), $field) ?? 0;
        }

        return [
            'value' => $current,
            'trend' => $previous > 0 && $current !== null ? (int) round(($current - $previous) / $previous * 100) : null,
            'spark' => $spark,
        ];
    }

    /**
     * Senza $field: numero di eventi. Con $field: somma del campo sugli eventi
     * che ce l'hanno, null se nessuno ce l'ha (dato non ancora letto ≠ 0).
     */
    private function total(Collection $events, ?string $field): ?int
    {
        if ($field === null) {
            return $events->count();
        }
        $values = $events->pluck($field)->filter(fn ($v) => $v !== null);

        return $values->isEmpty() ? null : (int) $values->sum();
    }

    /**
     * Insights dei post usciti: un evento per post×canale letto dal worker,
     * datato alla pubblicazione del post.
     */
    private function insights(Collection $outputs): Collection
    {
        $publishedAt = $outputs->mapWithKeys(fn ($o) => ["{$o['post_id']}:{$o['channel']}" => $o['at']]);
        if ($publishedAt->isEmpty()) {
            return collect();
        }

        return PostInsight::query()
            ->whereIn('post_id', $outputs->pluck('post_id')->unique()->values())
            ->get(['post_id', 'channel', 'views', 'reach', 'reactions'])
            ->filter(fn (PostInsight $i) => $publishedAt->has("{$i->post_id}:{$i->channel}"))
            ->map(fn (PostInsight $i) => [
                'channel' => $i->channel,
                'at' => $publishedAt["{$i->post_id}:{$i->channel}"],
                'views' => $i->views,
                'reach' => $i->reach,
                'reactions' => $i->reactions,
            ])
            ->values();
    }

    /**
     * Newsletter SMTP con gli stessi KPI dei social, dai conteggi già nel post
     * (Post::newsletterProgress(), come la pagina post): visualizzazioni = email
     * aperte, persone raggiunte = email consegnate (inviate − rimbalzate).
     * Reazioni: non esistono per le email. Mailchimp/Brevo: nessun dato.
     */
    private function newsletterEvents(Collection $posts): Collection
    {
        return $posts
            ->map(fn (Post $p) => [$p, $p->newsletterProgress()])
            ->filter(fn ($pair) => $pair[1] !== null && !$pair[1]['campaign'] && $pair[1]['sent'] > 0)
            ->map(fn ($pair) => [
                'channel' => 'newsletter',
                'at' => $pair[0]->published_at,
                'views' => $pair[1]['opened'],
                'reach' => max(0, $pair[1]['sent'] - $pair[1]['bounced']),
                'reactions' => null,
            ])
            ->values();
    }

    /** views, reach, views/post (sui post con il dato) di un canale nel periodo; null = N/D. */
    private function channelInsights(Collection $events): array
    {
        $views = $this->total($events, 'views');
        $withViews = $events->whereNotNull('views')->count();

        return [
            'views' => $views,
            'reach' => $this->total($events, 'reach'),
            'reactions' => $this->total($events, 'reactions'),
            'views_per_post' => $views !== null && $withViews > 0 ? (int) round($views / $withViews) : null,
        ];
    }

    /**
     * Follower per canale, sommati sugli account visibili: valore = ultimo
     * dato fino alla fine del periodo; delta = differenza con l'ultimo dato
     * prima dell'inizio (o il primo del periodo, se prima non c'è nulla).
     * Righe con followers null (letture fallite) ignorate.
     */
    private function followers(): array
    {
        $snapshots = FollowerSnapshot::query()
            ->whereIn('user_id', $this->visibleUserIds())
            ->whereNotNull('followers')
            ->where('date', '<', $this->end->toDateString())
            ->orderBy('date')
            ->get(['user_id', 'channel', 'date', 'followers']);

        $start = $this->start->toDateString();
        // Account newsletter Mailchimp/Brevo: iscritti della lista (snapshot del worker).
        // Gli altri (SMTP) usano i contatti FaPer3: vedi newsletterFollowers().
        $listUsers = $snapshots->where('channel', 'newsletter')->pluck('user_id')->unique()->values()->all();

        // toBase(): senza snapshot resterebbe una Eloquent\Collection, il cui only()
        // filtra per chiave primaria dei modelli (crash sugli array del filtro canale).
        $byChannel = $snapshots->toBase()->groupBy('channel')->map(function (Collection $rows) use ($start) {
            $value = 0;
            $delta = 0;
            $current = false;
            foreach ($rows->groupBy('user_id') as $userRows) {
                $last = $userRows->last();
                if ($last->date->toDateString() < $start) {
                    continue; // nessun dato nel periodo per questo account
                }
                $current = true;
                $before = $userRows->filter(fn ($r) => $r->date->toDateString() < $start)->last()
                    ?? $userRows->first(fn ($r) => $r->date->toDateString() >= $start);
                $value += $last->followers;
                $delta += $last->followers - $before->followers;
            }

            return $current ? ['value' => $value, 'delta' => $delta] : null;
        })->filter();

        $parts = array_filter([$byChannel->get('newsletter'), $this->newsletterFollowers($listUsers)]);

        return $byChannel->put('newsletter', $parts ? [
            'value' => array_sum(array_column($parts, 'value')),
            'delta' => array_sum(array_column($parts, 'delta')),
        ] : null)->filter()
            ->when($this->channel, fn ($c) => $c->only([$this->channel]))
            ->all();
    }

    /**
     * «Follower» della newsletter SMTP = contatti attivi (gli stessi a cui il
     * worker invia, publisher ContactRepository: status active, non eliminati).
     * Esclusi gli account con iscritti della lista Mailchimp/Brevo ($listUsers).
     * Non c'è storico: il valore è quello di oggi. Delta = attivi creati nel
     * periodo − disiscritti nel periodo. null se nessun contatto.
     */
    private function newsletterFollowers(array $listUsers = []): ?array
    {
        $contacts = fn () => Contact::query()->visibleTo($this->me, $this->scopedUserId)
            ->when($listUsers, fn ($q) => $q->whereNotIn('user_id', $listUsers));

        $active = $contacts()->where('status', 'active')->count();
        if ($active === 0 && !$contacts()->exists()) {
            return null;
        }

        $joined = $contacts()->where('status', 'active')
            ->where('created_at', '>=', $this->start)->where('created_at', '<', $this->end)->count();
        $left = $contacts()->whereNotNull('unsubscribed_at')
            ->where('unsubscribed_at', '>=', $this->start)->where('unsubscribed_at', '<', $this->end)->count();

        return ['value' => $active, 'delta' => $joined - $left];
    }

    /** Totale follower su tutti i canali (social + contatti newsletter); null se nessun dato. */
    private function followersStat(array $followers): array
    {
        $rows = collect($followers);

        return [
            'value' => $rows->isEmpty() ? null : (int) $rows->sum('value'),
            'delta' => $rows->isEmpty() ? null : (int) $rows->sum('delta'),
            'trend' => null,
            'spark' => null,
        ];
    }

    /** Account visibili con le stesse regole di Post::scopeVisibleTo. */
    private function visibleUserIds(): Builder|Collection
    {
        return match (true) {
            $this->scopedUserId !== null => collect([$this->scopedUserId]),
            $this->me->isAdmin() => User::query()->select('id'),
            $this->me->isManager() => $this->me->children()->pluck('id'),
            default => collect([$this->me->id]),
        };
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
     * Ogni punto: label (asse), title (tooltip), posts, comments, views, reactions.
     */
    private function series(Collection $posts, Collection $comments, Collection $insights): array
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
                'views' => $this->total($this->between($insights, $from, $to), 'views') ?? 0,
                'reactions' => $this->total($this->between($insights, $from, $to), 'reactions') ?? 0,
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
}
