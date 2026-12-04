<?php

namespace App\Http\Controllers;

use App\Models\Settings;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    /**
     * Segreti del form Account (campo => colonna settings): mai inviati al
     * browser, vedi edit() e applySecrets().
     */
    private const SECRET_FIELDS = [
        'openai.apiKey'               => 'openai_api_key',
        'linkedin.clientSecret'       => 'linkedin_client_secret',
        'wordpress.password'          => 'wordpress_password',
        'newsletter.mailchimp.apiKey' => 'nl_mailchimp_api',
        'newsletter.brevo.apiKey'     => 'nl_brevo_api',
        'newsletter.smtp.password'    => 'nl_smtp_password',
    ];

    /**
     * Lista utenti/account: l'amministratore (parent_id null) vede tutti,
     * chi ha un parent vede solo i propri sotto-utenti. Con uno scope
     * globale attivo (?user=), si naviga l'albero account come se si fosse
     * l'utente scopato, invece che sé stessi.
     */
    public function index(Request $request): Response
    {
        $me = $request->user();
        $this->authorize('viewAny', User::class);
        $isAdmin = $me->isAdmin();
        $activeUserId = $me->resolveScopedUser($request->session()->get('scoped_user_id'))['id'] ?? null;

        // Base comune a lista e conteggi dei tab: gli amministratori
        // (parent_id null) non compaiono mai, così i numeri tornano.
        $scope = fn () => (($isAdmin && !$activeUserId)
            ? User::query()
            : User::where('parent_id', $activeUserId ?? $me->id))
            ->whereNotNull('parent_id');

        $isManagerFilter = fn ($q) => $q->where('child_on', 1);
        $isUserFilter = fn ($q) => $q->where(fn ($q2) => $q2->whereNull('child_on')->orWhere('child_on', '!=', 1));

        $counts = [
            'tutti' => $scope()->count(),
            'utenti' => $isUserFilter($scope())->count(),
            'manager' => $isManagerFilter($scope())->count(),
        ];

        $filter = $request->string('filter')->toString() ?: 'tutti';
        $search = trim($request->string('search')->toString());
        $sortKey = $request->string('sort')->toString() ?: 'name';
        $dir = $request->string('dir')->toString() === 'desc' ? 'desc' : 'asc';

        $sortable = [
            'name' => 'name',
            'post' => 'post_logs_count',
            'reply' => 'reply_logs_count',
            'immagini' => 'images_used_count',
            'tokenUsed' => 'tokens_used_sum',
        ];
        $sortColumn = $sortable[$sortKey] ?? 'name';

        $query = $scope();

        if ($filter === 'utenti') {
            $isUserFilter($query);
        } elseif ($filter === 'manager') {
            $isManagerFilter($query);
        }

        if ($search !== '') {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%"));
        }

        $users = $query
            // Post distinti: uno stesso post può avere più log (anteprime + generazione).
            ->withCount([
                'postLogs as post_logs_count' => fn ($q) => $q->select(DB::raw('count(distinct reference_id)')),
                'replyLogs',
                'imagesUsed',
            ])
            ->withSum(['tokensUsed as tokens_used_sum'], 'tokens_used')
            ->orderBy($sortColumn, $dir)
            ->paginate(15)
            ->onEachSide(1)
            ->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->isAdmin() ? 'amministratore' : ($u->isManager() ? 'manager' : 'utente'),
                'channels' => collect($u->channels ?? [])
                    ->filter(fn ($c) => !empty($c['on']))
                    ->keys()
                    ->values()
                    ->all(),
                'post' => $u->post_logs_count,
                'reply' => $u->reply_logs_count,
                'immagini' => $u->images_used_count,
                'tokenUsed' => (int) ($u->tokens_used_sum ?? 0),
                'tokenTotal' => $u->tokens_limit,
                'imageTotal' => $u->image_model_limit,
            ]);

        return Inertia::render('Account/List', [
            'users' => $users,
            'isAdmin' => $isAdmin,
            'filters' => [
                'filter' => $filter,
                'search' => $search,
                'sort' => $sortKey,
                'dir' => $dir,
            ],
            'counts' => $counts,
        ]);
    }

    public function create(Request $request): Response
    {
        $me = $request->user();
        $this->authorize('create', User::class);

        $managers = User::whereNull('parent_id')->orWhere('child_on', 1)
            ->where('id', '!=', $me->id)
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]);

        return Inertia::render('Account/Form', [
            'mode' => 'create',
            'account' => null,
            'managers' => $managers,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = $request->user();
        $this->authorize('create', User::class);

        $data = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $canSubusers = $request->boolean('canSubusers');

        User::create([
            'name'      => $data['name'],
            'email'     => $data['email'],
            'password'  => bcrypt($data['password']),
            'parent_id' => $me->id,
            'channels'  => $request->input('channels', []),
            'child_on'  => $canSubusers ? 1 : null,
            'child_max' => $canSubusers ? ($request->input('subusersLimit') ?: null) : null,
            'tokens_limit' => $request->input('tokensMonth') ?: null,
            'image_model_limit' => $request->input('imagesDay') ?: null,
        ]);

        return redirect()->route('account');
    }

    public function edit(Request $request, User $user): Response
    {
        $me = $request->user();
        $this->authorize('view', $user);
        $isAdmin = $me->isAdmin();

        $managers = User::whereNull('parent_id')->orWhere('child_on', 1)
            ->where('id', '!=', $user->id)
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]);

        $rawChannels = $user->channels ?? [];
        $channels = [];
        foreach (User::CHANNELS as $key => $meta) {
            $channels[$key] = array_merge([
                'name' => $meta['name'],
                'css_class' => $meta['css_class'],
                'id' => null,
                'on' => null,
                'reply_on' => null,
                'reply_n' => null,
                'options' => [],
            ], $rawChannels[$key] ?? []);
        }

        $s = $user->settings;

        // Elenco pagine LinkedIn amministrate da chi ha appena autorizzato
        // (flash di un solo giro, impostato da LinkedInController::callback()).
        $pendingLinkedinPages = $request->session()->get('linkedin_pages');
        $linkedinPages = ($pendingLinkedinPages && $pendingLinkedinPages['user_id'] === $user->id)
            ? $pendingLinkedinPages['pages']
            : [];

        // Stesso pattern one-shot: la API key contatti si vede in chiaro solo
        // nella risposta immediata alla (ri)generazione (ContactsApiKeyController).
        $plaintextApiKey = $request->session()->get('contacts_api_key_plaintext');

        // Quanti altri account condividono la stessa app LinkedIn (client_id +
        // secret): un refresh del token qui si propaga a tutti loro (voluto).
        $linkedinSharedWithCount = 0;
        if (!empty($s?->linkedin_client_id) && !empty($s?->linkedin_client_secret)) {
            $linkedinSharedWithCount = Settings::where('linkedin_client_id', $s->linkedin_client_id)
                ->where('linkedin_client_secret', $s->linkedin_client_secret)
                ->where('user_id', '!=', $user->id)
                ->count();
        }

        $account = [
            'id'            => $user->id,
            'parent_id'     => $user->parent_id,
            'name'          => $user->name,
            'email'         => $user->email,
            'password'      => '',
            'channels'      => $channels,
            'manager'       => $user->manager_id ?? '',
            'canSubusers'   => (bool) ($user->child_on ?? false),
            'subusersLimit' => $user->child_max ?? '',
            'tokensMonth'   => $user->tokens_limit ?? '',
            'imagesDay'     => $user->image_model_limit ?? '',
            'ai'            => [
                'profile'       => $s->ai_personality ?? '',
                'knows'         => $s->ai_prompt_prefix ?? '',
                'commentStyle'  => $s->ai_comment_prefix ?? '',
            ],
            // Segreti: mai in chiaro verso il browser (finivano nelle props
            // Inertia, visibili a chiunque apra la pagina, manager compresi).
            // Il valore resta '' e arriva solo un hint; vedi applySecrets().
            'openai'        => ['apiKey' => '', 'apiKeyHint' => self::secretHint($s?->openai_api_key), 'connected' => !empty($s?->openai_api_key)],
            'meta'          => ['pageId' => $s->meta_page_id ?? '', 'connected' => !empty($s?->meta_page_id)],
            'linkedin'      => [
                'clientId'      => $s->linkedin_client_id ?? '',
                'clientSecret'  => '',
                'clientSecretHint' => self::secretHint($s?->linkedin_client_secret),
                'pageId'        => $s->linkedin_company_id ?? '',
                'tokenHint'     => self::secretHint($s?->linkedin_token),
                'connected'     => !empty($s?->linkedin_token),
                'tokenExpiresAt' => $s?->linkedin_token_expires_at?->diffForHumans(),
                'sharedWithCount' => $linkedinSharedWithCount,
                'connectUrl'    => route('linkedin.redirect', $user),
                'pageUpdateUrl' => route('linkedin.page.update', $user),
                'availablePages' => $linkedinPages,
            ],
            'wordpress'     => [
                'url'           => $s->wordpress_url ?? '',
                'username'      => $s->wordpress_username ?? '',
                'password'      => '',
                'passwordHint'  => self::secretHint($s?->wordpress_password, 0),
                'categoryId'    => $s->wordpress_cat_id ?? '',
                'connected'     => !empty($s?->wordpress_url) && !empty($s?->wordpress_username),
                'categories'    => $s?->wordpress_options['categories'] ?? [],
                'categoriesUrl' => route('wordpress.categories', $user),
                // Statistiche articoli da Google Analytics 4 (worker insights_get):
                // il cliente aggiunge il service account FaPer3 come Visualizzatore.
                'ga4PropertyId' => $s->ga4_property_id ?? '',
                'ga4ServiceAccount' => config('services.ga4.service_account_email'),
            ],
            'newsletter'    => [
                'mailchimp'     => [
                    'apiKey'        => '',
                    'apiKeyHint'    => self::secretHint($s?->nl_mailchimp_api),
                    'serverPrefix'  => $s->nl_mailchimp_datacenter ?? '',
                    'audienceId'    => $s->nl_mailchimp_list_id ?? '',
                    'senderName'    => $s->nl_mailchimp_from_name ?? '',
                    'sender'        => $s->nl_mailchimp_from_email ?? '',
                    'connected'     => !empty($s?->nl_mailchimp_api),
                    'lists'         => $s?->nl_mailchimp_options['lists'] ?? [],
                ],
                'brevo'     => [
                    'apiKey'    => '',
                    'apiKeyHint' => self::secretHint($s?->nl_brevo_api),
                    'listId'    => $s->nl_brevo_list_id ?? '',
                    'senderName' => $s->nl_brevo_from_name ?? '',
                    'sender'    => $s->nl_brevo_from_email ?? '',
                    'connected' => !empty($s?->nl_brevo_api),
                    'lists'     => $s?->nl_brevo_options['lists'] ?? [],
                ],
                'smtp'      => [
                    'host'          => $s->nl_smtp_host ?? '',
                    'port'          => $s->nl_smtp_port ?? '587',
                    'username'      => $s->nl_smtp_username ?? '',
                    'password'      => '',
                    'passwordHint'  => self::secretHint($s?->nl_smtp_password, 0),
                    'encryption'    => $s->nl_smtp_encryption ?? 'tls',
                    'sender'        => $s->nl_smtp_sender ?? '',
                    'connected'     => !empty($s?->nl_smtp_host),
                ],
                'template'      => [
                    'content'   => $s->nl_template ?? '',
                    'cta'       => $s->nl_template_cta ?? '',
                ],
                'listsUrl'      => route('newsletter.lists', $user),
            ],
            'contactsApi'   => [
                'active'        => $user->hasSmtpCustomActive(),
                'lastFour'      => $s?->contacts_api_key_last_four,
                'createdAt'     => $s?->contacts_api_key_created_at?->diffForHumans(),
                'plaintext'     => $plaintextApiKey,
                'regenerateUrl' => route('contacts.api-key.regenerate', $user),
            ],
            'updatedAt' => $user->updated_at?->diffForHumans() ?? '—',
            'createdBy' => $me->name,
            'usage'     => [
                'tokensUsed' => $user->tokensUsed()->sum('tokens_used'),
                'imagesUsed' => $user->imagesUsed()->count(),
                'subusersActive' => $user->children()->count(),
            ],
        ];

        return Inertia::render('Account/Form', [
            'mode'     => 'edit',
            'account'  => $account,
            'managers' => $managers,
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $me = $request->user();
        $this->authorize('update', $user);

        // Chiave OpenAI e pagina Meta sono uniche a livello DB (una pagina su
        // due account = doppia pubblicazione): senza queste regole il
        // salvataggio finiva in un errore 500 del vincolo unique.
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', "unique:users,email,{$user->id}"],
            'openai.apiKey' => ['nullable', 'string', Rule::unique('settings', 'openai_api_key')->ignore($user->id, 'user_id')],
            'meta.pageId' => ['nullable', 'string', Rule::unique('settings', 'meta_page_id')->ignore($user->id, 'user_id')],
            'newsletter.mailchimp.senderName' => ['nullable', 'string', 'max:255'],
            'newsletter.mailchimp.sender' => ['nullable', 'email', 'max:255'],
            'newsletter.brevo.senderName' => ['nullable', 'string', 'max:255'],
            'newsletter.brevo.sender' => ['nullable', 'email', 'max:255'],
            'wordpress.ga4PropertyId' => ['nullable', 'regex:/^\s*(properties\/)?\d{5,20}\s*$/'],
        ], [
            'wordpress.ga4PropertyId.regex' => 'L\'ID proprietà Google Analytics è il numero in Amministrazione → Dettagli proprietà (es. 386884164).',
            'openai.apiKey.unique' => 'Questa chiave OpenAI è già collegata a un altro account.',
            'meta.pageId.unique' => 'Questa pagina Meta è già collegata a un altro account.',
            'newsletter.mailchimp.sender.email' => 'L\'email mittente MailChimp non è valida.',
            'newsletter.brevo.sender.email' => 'L\'email mittente Brevo non è valida.',
        ]);

        $user->name  = $data['name'];
        $user->email = $data['email'];

        if (!empty($request->input('password'))) {
            $user->password = bcrypt($request->input('password'));
        }

        // "L'account può creare sotto-utenti": prima di questo fix canSubusers/
        // subusersLimit/tokensMonth/imagesDay non venivano mai letti dal
        // controller e restavano non salvati (child_on/child_max/tokens_limit/
        // image_model_limit invariati).
        $canSubusers = $request->boolean('canSubusers');

        // Un manager con sotto-account non può perdere il ruolo: i suoi figli
        // resterebbero appesi a un utente semplice. Vanno spostati prima.
        if (!$user->isAdmin() && !$canSubusers && $user->children()->exists()) {
            throw ValidationException::withMessages([
                'canSubusers' => 'L\'account ha dei sotto-account: spostali o eliminali prima di togliere il ruolo manager.',
            ]);
        }

        $user->child_on = $canSubusers ? 1 : null;
        $user->child_max = $canSubusers ? ($request->input('subusersLimit') ?: null) : null;
        $user->tokens_limit = $request->input('tokensMonth') ?: null;
        $user->image_model_limit = $request->input('imagesDay') ?: null;

        // "Manager assegnato": stesso bug, mai letto dal controller. Solo
        // l'admin può riassegnare (un manager può editare solo i propri figli,
        // non spostarli altrove), e solo verso un manager/admin valido — mai
        // a vuoto, altrimenti parent_id=null renderebbe l'account admin
        // (isAdmin() lo deduce da parent_id===null).
        // Un amministratore (anche sé stesso) non si riassegna mai: ricevere un
        // parent_id lo declasserebbe, perdendo i permessi di admin.
        if ($me->isAdmin() && !$user->isAdmin() && !$canSubusers) {
            $managerId = $request->input('manager');
            if ($managerId !== null && $managerId !== '') {
                $newParent = User::where(fn ($q) => $q->whereNull('parent_id')->orWhere('child_on', 1))
                    ->where('id', '!=', $user->id)
                    ->find($managerId);
                abort_if(!$newParent, 422, 'Manager non valido.');
                $user->parent_id = $newParent->id;
            }
        }

        $incoming = $request->input('channels', []);
        $channels = $user->channels ?? [];
        foreach (User::CHANNELS as $key => $meta) {
            $channels[$key] = array_merge(
                $channels[$key] ?? ['name' => $meta['name'], 'css_class' => $meta['css_class'], 'id' => null, 'options' => []],
                [
                    'on'       => $incoming[$key]['on'] ?? null,
                    'reply_on' => $incoming[$key]['reply_on'] ?? null,
                    'reply_n'  => $incoming[$key]['reply_n'] ?? null,
                    'options'  => $incoming[$key]['options'] ?? ($channels[$key]['options'] ?? []),
                ]
            );
        }
        $user->channels = $channels;

        $user->save();

        $ai = $request->input('ai', []);
        $meta = $request->input('meta', []);
        $linkedin = $request->input('linkedin', []);
        $wordpress = $request->input('wordpress', []);
        $newsletter = $request->input('newsletter', []);
        $mailchimp = $newsletter['mailchimp'] ?? [];
        $brevo = $newsletter['brevo'] ?? [];
        $smtp = $newsletter['smtp'] ?? [];
        $template = $newsletter['template'] ?? [];

        Settings::updateOrCreate(
            ['user_id' => $user->id],
            $this->applySecrets($request, [
                'ai_personality' => $ai['profile'] ?? null,
                'ai_prompt_prefix' => $ai['knows'] ?? null,
                'ai_comment_prefix' => $ai['commentStyle'] ?? null,

                'meta_page_id' => $meta['pageId'] ?? null,

                'linkedin_client_id' => $linkedin['clientId'] ?? null,
                'linkedin_company_id' => $linkedin['pageId'] ?? null,

                'wordpress_url' => $wordpress['url'] ?? null,
                'wordpress_username' => $wordpress['username'] ?? null,
                'wordpress_cat_id' => $wordpress['categoryId'] ?? null,
                'ga4_property_id' => self::ga4PropertyId($wordpress['ga4PropertyId'] ?? null),

                'nl_mailchimp_datacenter' => $mailchimp['serverPrefix'] ?? null,
                'nl_mailchimp_list_id' => $mailchimp['audienceId'] ?? null,
                'nl_mailchimp_from_name' => $mailchimp['senderName'] ?? null,
                'nl_mailchimp_from_email' => $mailchimp['sender'] ?? null,

                'nl_brevo_list_id' => $brevo['listId'] ?? null,
                'nl_brevo_from_name' => $brevo['senderName'] ?? null,
                'nl_brevo_from_email' => $brevo['sender'] ?? null,

                'nl_smtp_host' => $smtp['host'] ?? null,
                'nl_smtp_port' => $smtp['port'] ?? null,
                'nl_smtp_username' => $smtp['username'] ?? null,
                'nl_smtp_encryption' => $smtp['encryption'] ?? null,
                'nl_smtp_sender' => $smtp['sender'] ?? null,

                'nl_template' => $template['content'] ?? null,
                'nl_template_cta' => $template['cta'] ?? null,
            ])
        );

        return back();
    }

    /**
     * Il form non riceve mai i segreti salvati, quindi un campo vuoto significa
     * "non toccare", non "cancella". Per rimuovere un segreto (es. passare da
     * Mailchimp a SMTP: il provider si sceglie da quale chiave è valorizzata)
     * il form manda esplicitamente `<campo>Clear: true`.
     */
    private function applySecrets(Request $request, array $attributes): array
    {
        foreach (self::SECRET_FIELDS as $field => $column) {
            if ($request->boolean("{$field}Clear")) {
                $attributes[$column] = null;
            } elseif ($request->filled($field)) {
                $attributes[$column] = $request->input($field);
            }
        }

        return $attributes;
    }

    /**
     * "••••1234" per un segreto salvato, null se assente. Con $visible = 0
     * solo i pallini (password).
     */
    /**
     * ID proprietà GA4 normalizzato: solo le cifre ("properties/123" incollato
     * dall'Admin API diventa "123"), null se vuoto.
     */
    private static function ga4PropertyId(?string $value): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        return $digits === '' ? null : $digits;
    }

    private static function secretHint(?string $value, int $visible = 4): ?string
    {
        if (empty($value)) {
            return null;
        }

        return $visible > 0 && mb_strlen($value) > $visible * 2
            ? '••••' . mb_substr($value, -$visible)
            : '••••••••';
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        // La cancellazione è in cascata (sotto-account, post, contatti,
        // impostazioni): niente auto-eliminazione, niente admin, niente
        // account con sotto-account (verrebbero cancellati anche loro).
        $reason = match (true) {
            $user->is($request->user()) => 'Non puoi eliminare il tuo account.',
            $user->isAdmin() => 'Un amministratore non può essere eliminato.',
            $user->children()->exists() => 'L\'account ha dei sotto-account: spostali o eliminali prima.',
            default => null,
        };
        if ($reason) {
            throw ValidationException::withMessages(['account' => $reason]);
        }

        $user->delete();

        return back();
    }
}
