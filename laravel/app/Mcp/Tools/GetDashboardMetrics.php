<?php

namespace App\Mcp\Tools;

use App\Models\User;
use App\Services\DashboardMetrics;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_dashboard_metrics')]
#[Title('KPI dashboard')]
#[Description('Gli stessi indicatori della dashboard: post pubblicati, uscite sui canali, commenti e risposte AI, visualizzazioni, persone raggiunte e reazioni (insights delle piattaforme, null = non ancora lette; persone raggiunte = somma per post, non utenti unici; la newsletter conta come canale, sia SMTP sia campagne Mailchimp/Brevo: visualizzazioni = email aperte, raggiunti = email consegnate; WordPress da Google Analytics 4: visualizzazioni = pagine viste dell’articolo, raggiunti = lettori unici), follower totali con variazione (social + iscritti della lista Mailchimp/Brevo o contatti newsletter attivi) nel periodo scelto (from/to, default anno corrente) con trend sul periodo precedente di pari durata e andamento in 7 tratti, serie pubblicazioni/commenti/visualizzazioni/reazioni sul periodo, (series, granularity day/week/month in base alla durata), ripartizione per canale con gli stessi KPI per tutti (pubblicazioni, visualizzazioni, raggiunti, reazioni, views per post, follower e variazione, commenti, risposte AI). Con channel tutti gli indicatori (follower compresi) si restringono a quel canale e la ripartizione contiene solo lui.')]
#[IsReadOnly]
class GetDashboardMetrics extends Tool
{
    public function handle(Request $request): ResponseFactory
    {
        $data = $request->validate([
            'account_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'channel' => ['nullable', Rule::in(array_keys(User::CHANNELS))],
        ]);

        // toArray() include 'period' (from, to, days) effettivo.
        return Response::structured(
            (new DashboardMetrics($this->me(), $this->scopedAccountId($request), $data['from'] ?? null, $data['to'] ?? null, $data['channel'] ?? null))->toArray(),
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'account_id' => $this->accountIdSchema($schema),
            'from' => $schema->string()->description('Inizio periodo (YYYY-MM-DD, incluso). Va dato insieme a to; default 1 gennaio dell\'anno corrente.'),
            'to' => $schema->string()->description('Fine periodo (YYYY-MM-DD, inclusa).'),
            'channel' => $schema->string()->enum(array_keys(User::CHANNELS))->description('Solo questo canale; omesso = tutti i canali.'),
        ];
    }
}
