"""Configurazione centralizzata del worker di pubblicazione.

Le credenziali DB e i valori d'ambiente arrivano dalla `.env` di Laravel (montata
come `.laravel-env`, esattamente come faceva v1) con fallback all'ambiente del
container. Tutti i valori "magici" di v1 (base URL dei provider, cap immagini,
backoff, path storage, timezone) sono raccolti qui invece di essere sparsi e
hardcoded nel codice.
"""

import os

import pytz
from dotenv import load_dotenv

# La `.env` di Laravel e' la fonte di verita' per DB e APP_URL: montandola qui
# evitiamo di duplicare le credenziali. Non solleva se il file non c'e' (in test
# si usano direttamente le variabili d'ambiente).
load_dotenv(dotenv_path=os.getenv("LARAVEL_ENV_PATH", ".laravel-env"))


def _env(key: str, default: str | None = None) -> str | None:
    value = os.getenv(key)
    return value if value not in (None, "") else default


def _bool(key: str, default: bool = False) -> bool:
    raw = os.getenv(key)
    if raw is None:
        return default
    return raw.strip().lower() in ("1", "true", "yes", "on")


# --- Fuso orario -----------------------------------------------------------
LOCAL_TIMEZONE = pytz.timezone(_env("APP_TIMEZONE", "Europe/Rome"))

# --- Database (stesso MariaDB di Laravel, letto direct) --------------------
DB_HOST = _env("DB_HOST", "db")
DB_PORT = int(_env("DB_PORT", "3306"))
DB_DATABASE = _env("DB_DATABASE", "laravel")
DB_USERNAME = _env("DB_USERNAME", "root")
DB_PASSWORD = _env("DB_PASSWORD", "secret")
# Prefisso tabelle Laravel: viene interpolato nei nomi tabella (non e' input
# utente, arriva dalla nostra stessa .env, quindi e' sicuro concatenarlo).
DB_PREFIX = _env("DB_PREFIX", "")

# --- App / storage ---------------------------------------------------------
APP_URL = _env("APP_URL", "http://localhost")
# Radice del disco `public` di Laravel dove vivono le immagini dei post
# (posts/{id}/{file}). Montata nel container del publisher.
STORAGE_PATH = _env("STORAGE_PATH", "/var/www/html/laravel/storage/app/public")
# Stessa chiave di Laravel (config('app.key'), usata AS-IS con il prefisso
# "base64:" incluso — Laravel non la decodifica per le signed URL, vedi
# RoutingServiceProvider::setKeyResolver) — serve a generare link di
# disiscrizione firmati verificabili dalla route Laravel `signed` senza
# dover chiamare Laravel per ogni contatto (publisher/integrations/unsubscribe.py).
APP_KEY = _env("APP_KEY")

# --- Provider esterni (base URL, con default sensati) ----------------------
# gpt-4o / gpt-4o-mini ritirati da OpenAI il 2027-01-14: sostituto ufficiale gpt-6-luna.
OPENAI_MODEL = _env("OPENAI_MODEL", "gpt-6-luna")
# "none" = nessun ragionamento: comportamento equivalente ai GPT-4.x (guida di
# migrazione OpenAI) e permette di tenere `temperature`.
OPENAI_REASONING_EFFORT = _env("OPENAI_REASONING_EFFORT", "none")
OPENAI_BASE_URL = _env("OPENAI_API_URL")  # None => default SDK ufficiale
# Default SDK: 600s x 3 tentativi, troppo per un run al minuto con lock.
# 150s: newsletter/WordPress con molti link (fino a 30 prodotti) = risposta lunga.
OPENAI_TIMEOUT = float(_env("OPENAI_TIMEOUT", "150"))
OPENAI_MAX_RETRIES = int(_env("OPENAI_MAX_RETRIES", "1"))

# --- HTTP verso i provider (integrations/http.py) --------------------------
# (connessione, lettura) in secondi: la lettura e' per singola operazione di
# socket, non il tempo totale, quindi basta anche per upload immagini.
HTTP_TIMEOUT = (float(_env("HTTP_CONNECT_TIMEOUT", "10")), float(_env("HTTP_READ_TIMEOUT", "60")))
META_API_BASE_URL = _env("META_API_BASE_URL", "https://graph.facebook.com/v26.0")
# Token Meta GLOBALE (non per-account): un'unica app Meta gestita dall'admin,
# condivisa alle pagine via Business Manager. Da qui si ricava il page access
# token per ogni meta_page_id. Vive in python/.env (gitignored), come v1.
META_USER_ACCESS_TOKEN = _env("META_USER_ACCESS_TOKEN")
LINKEDIN_BASE_URL = _env("LINKEDIN_BASE_URL", "https://api.linkedin.com/v2")
# API LinkedIn versionate (/rest/): servono per le statistiche dei post. La
# versione (YYYYMM) resta supportata circa un anno: aggiornarla per tempo.
LINKEDIN_REST_URL = _env("LINKEDIN_REST_URL", "https://api.linkedin.com/rest")
LINKEDIN_API_VERSION = _env("LINKEDIN_API_VERSION", "202611")
MAILCHIMP_BASE_URL = _env("MAILCHIMP_BASE_URL", "https://[DATACENTER].api.mailchimp.com/3.0")
BREVO_BASE_URL = _env("BREVO_BASE_URL", "https://api.brevo.com/v3")
# Google Analytics 4 (insights degli articoli WordPress): un solo service account
# FaPer3, che ogni cliente aggiunge come Visualizzatore della propria proprieta'
# (settings.ga4_property_id). Percorso del file JSON della chiave nel container:
# laravel/storage/app/private/ga4-key.json -> /laravel-storage/app/private/ga4-key.json
# (storage sopravvive al deploy, python/ no). Assente = articoli WordPress non letti.
GA4_SERVICE_ACCOUNT_FILE = _env("GA4_SERVICE_ACCOUNT_FILE")
GA4_DATA_API_URL = _env("GA4_DATA_API_URL", "https://analyticsdata.googleapis.com/v1beta")

# --- Tunable (ex magic-number sparsi in v1) --------------------------------
# Tentativi di pubblicazione per canale prima di fermarsi (posts_send): oltre,
# il canale resta in errore finche' l'utente non preme "Riprova" o risalva il
# post. Stesso valore di Post::PUBLISH_MAX_ATTEMPTS lato Laravel.
PUBLISH_MAX_ATTEMPTS = 3
LINKEDIN_MAX_IMAGES = 9
INSTAGRAM_MAX_IMAGES = 10
# Oltre questa finestra dalla pubblicazione, un post smette di essere monitorato
# per nuovi commenti anche se il cap non e' stato raggiunto (safety valve, v1).
TASK_COMPLETE_MAX_WAIT_DAYS = 14
# Backoff esponenziale del polling commenti: 2^tentativi minuti, fino a 1 giorno.
TASK_COMPLETE_MAX_BACKOFF_MINUTES = 24 * 60
# Commenti in attesa di risposta letti da reply_send a ogni giro (ne elabora uno).
REPLY_SEND_BATCH_SIZE = 20
# Newsletter smtp_custom: throttling 20 contatti/5 minuti per account, spalmato
# sul tick da 1 minuto del worker (20/5 = 4 per tick, publisher/tasks/newsletter_send.py).
NEWSLETTER_SMTP_BATCH_SIZE = 4
# Insights dei post (insights_get): letture via via piu' rade con l'eta' del post
# (<48h ogni 6h, <7gg ogni 24h, poi ogni 72h); oltre INSIGHTS_FINAL_AFTER_DAYS
# un'ultima lettura e il canale non si legge piu' (final=1). I post pubblicati
# prima di INSIGHTS_BACKFILL_DAYS non si leggono mai (all'attivazione si recuperano
# solo gli ultimi mesi). Coppie post/canale lette a ogni giro.
INSIGHTS_FINAL_AFTER_DAYS = 30
INSIGHTS_BACKFILL_DAYS = 90
INSIGHTS_BATCH_SIZE = 20
# Follower per account (followers_get): una lettura riuscita al giorno per canale;
# se fallisce si riprova dopo FOLLOWERS_RETRY_MINUTES. Coppie account/canale per giro.
FOLLOWERS_BATCH_SIZE = 20
FOLLOWERS_RETRY_MINUTES = 60

# --- Modalita' -------------------------------------------------------------
# DRY_RUN: esegue tutta l'orchestrazione (query, parsing channels, scrittura DB,
# accodamento notifica) SENZA chiamare i provider esterni ne' il LLM. Ogni canale
# restituisce un id/url simulato. Serve a validare il flusso in dev con chiavi finte.
DRY_RUN = _bool("PUBLISHER_DRY_RUN", False)
DEBUG = _bool("PUBLISHER_DEBUG", False)


def table(name: str) -> str:
    """Nome tabella con prefisso Laravel applicato."""
    return f"{DB_PREFIX}{name}"
