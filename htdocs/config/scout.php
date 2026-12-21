<?php

declare(strict_types=1);

use App\Models\Persona;
use App\Models\Playlist;
use App\Models\ResearchManuscript;
use App\Models\Service;
use App\Models\Track;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Search Engine
    |--------------------------------------------------------------------------
    |
    | The platform searches through Typesense. The server's settings
    | live in `config/typesense.php`.
    |
    | Supported: "algolia", "meilisearch", "typesense", "turbopuffer",
    |            "database", "collection", "null"
    |
    */

    'driver' => env('SCOUT_DRIVER', 'typesense'),

    /*
    |--------------------------------------------------------------------------
    | Index Prefix
    |--------------------------------------------------------------------------
    |
    | Namespaces the collections, so the app's indexes never collide with
    | another application's on the same Typesense server. The
    | collections are then `paxianism_tracks`, `paxianism_personas` and
    | `paxianism_playlists`.
    |
    */

    'prefix' => env('SCOUT_PREFIX', 'paxianism_'),

    /*
    |--------------------------------------------------------------------------
    | Queue Data Syncing
    |--------------------------------------------------------------------------
    |
    | The index is written when a model is saved. Queueing the write
    | keeps the request fast, but the index lags behind by the length
    | of the queue -- so the sync runs inline.
    |
    */

    'queue' => env('SCOUT_QUEUE', false),

    /*
    |--------------------------------------------------------------------------
    | Database Transactions
    |--------------------------------------------------------------------------
    |
    | Only sync a model to the index once its database transaction was
    | committed. Otherwise a rolled back transaction would leave a
    | document in the index that no longer exists.
    |
    */

    'after_commit' => env('SCOUT_AFTER_COMMIT', true),

    /*
    |--------------------------------------------------------------------------
    | Chunk Sizes
    |--------------------------------------------------------------------------
    |
    | How many documents are sent to Typesense per request when the
    | catalogue is imported (`php artisan scout:import`).
    |
    */

    'chunk' => [
        'searchable' => 200,
        'unsearchable' => 200,
    ],

    /*
    |--------------------------------------------------------------------------
    | Soft Deletes
    |--------------------------------------------------------------------------
    |
    | Nothing the app soft-deletes is searchable, so the deleted rows
    | stay out of the index.
    |
    */

    'soft_delete' => false,

    /*
    |--------------------------------------------------------------------------
    | Identify User
    |--------------------------------------------------------------------------
    |
    | Tell Typesense which user performed a search (its analytics).
    |
    */

    'identify' => env('SCOUT_IDENTIFY', false),

    /*
    |--------------------------------------------------------------------------
    | Typesense Configuration
    |--------------------------------------------------------------------------
    |
    | The client settings (where the server is, which key) and the
    | schema of every collection.
    |
    | The schema is EXPLICIT: Typesense only creates a collection once,
    | and the field types have to be right the first time. Changing a
    | schema later means deleting the collection and importing it
    | again (`php artisan scout:flush` + `scout:import`).
    |
    */

    'typesense' => [
        'client-settings' => [
            'api_key' => env('TYPESENSE_API_KEY', 'change-me'),
            // The values are read with env() and not with
            // config(): the config files are loaded in
            // alphabetical order, so `config('typesense.*')` would
            // not be resolved yet when this file is read.
            'nodes' => [
                [
                    'host' => env('TYPESENSE_HOST', '127.0.0.1'),
                    'port' => env('TYPESENSE_PORT', '8108'),
                    'path' => env('TYPESENSE_PATH', ''),
                    'protocol' => env('TYPESENSE_PROTOCOL', 'http'),
                ],
            ],
            'nearest_node' => [
                'host' => env('TYPESENSE_HOST', '127.0.0.1'),
                'port' => env('TYPESENSE_PORT', '8108'),
                'path' => env('TYPESENSE_PATH', ''),
                'protocol' => env('TYPESENSE_PROTOCOL', 'http'),
            ],
            'connection_timeout_seconds' => env('TYPESENSE_CONNECTION_TIMEOUT_SECONDS', 2),
            'healthcheck_interval_seconds' => env('TYPESENSE_HEALTHCHECK_INTERVAL_SECONDS', 30),
            'num_retries' => env('TYPESENSE_NUM_RETRIES', 1),
            'retry_interval_seconds' => env('TYPESENSE_RETRY_INTERVAL_SECONDS', 1),
        ],

        'model-settings' => [

            Track::class => [
                'collection-schema' => [
                    'fields' => [
                        ['name' => 'id', 'type' => 'string'],
                        ['name' => 'title', 'type' => 'string'],
                        ['name' => 'description', 'type' => 'string'],
                        ['name' => 'tags', 'type' => 'string[]'],
                        ['name' => 'artists', 'type' => 'string[]'],
                        ['name' => 'persona_name', 'type' => 'string'],
                        ['name' => 'persona_slug', 'type' => 'string'],
                        ['name' => 'genre', 'type' => 'string'],
                        ['name' => 'created_at', 'type' => 'int64'],
                    ],
                    'default_sorting_field' => 'created_at',
                ],
                'search-parameters' => [
                    'query_by' => 'title,description,tags,artists,persona_name',
                    'query_by_weights' => '5,3,4,4,2',
                ],
            ],

            Persona::class => [
                'collection-schema' => [
                    'fields' => [
                        ['name' => 'id', 'type' => 'string'],
                        ['name' => 'name', 'type' => 'string'],
                        ['name' => 'slug', 'type' => 'string'],
                        ['name' => 'bio', 'type' => 'string'],
                        ['name' => 'location', 'type' => 'string'],
                        ['name' => 'type', 'type' => 'string'],
                        ['name' => 'created_at', 'type' => 'int64'],
                    ],
                    'default_sorting_field' => 'created_at',
                ],
                'search-parameters' => [
                    'query_by' => 'name,bio,location',
                    'query_by_weights' => '5,2,2',
                ],
            ],

            Playlist::class => [
                'collection-schema' => [
                    'fields' => [
                        ['name' => 'id', 'type' => 'string'],
                        ['name' => 'title', 'type' => 'string'],
                        ['name' => 'description', 'type' => 'string'],
                        ['name' => 'persona_name', 'type' => 'string'],
                        ['name' => 'is_album', 'type' => 'bool'],
                        ['name' => 'created_at', 'type' => 'int64'],
                    ],
                    'default_sorting_field' => 'created_at',
                ],
                'search-parameters' => [
                    'query_by' => 'title,description,persona_name',
                    'query_by_weights' => '5,3,2',
                ],
            ],

            Service::class => [
                'collection-schema' => [
                    'fields' => [
                        ['name' => 'id', 'type' => 'string'],
                        ['name' => 'title', 'type' => 'string'],
                        ['name' => 'summary', 'type' => 'string'],
                        ['name' => 'location', 'type' => 'string', 'optional' => true],
                        ['name' => 'body_text', 'type' => 'string'],
                        ['name' => 'persona_name', 'type' => 'string'],
                        ['name' => 'persona_slug', 'type' => 'string'],
                        ['name' => 'created_at', 'type' => 'int64'],
                    ],
                    'default_sorting_field' => 'created_at',
                ],
                'search-parameters' => [
                    'query_by' => 'title,summary,body_text,persona_name,location',
                    'query_by_weights' => '5,4,2,2,2',
                ],
            ],

            ResearchManuscript::class => [
                'collection-schema' => [
                    'fields' => [
                        ['name' => 'id', 'type' => 'string'],
                        ['name' => 'title', 'type' => 'string'],
                        ['name' => 'abstract', 'type' => 'string'],
                        ['name' => 'body_text', 'type' => 'string'],
                        ['name' => 'authors', 'type' => 'string[]'],
                        ['name' => 'keywords', 'type' => 'string[]'],
                        ['name' => 'discipline', 'type' => 'string'],
                        ['name' => 'published_at', 'type' => 'int64'],
                    ],
                    'default_sorting_field' => 'published_at',
                ],
                'search-parameters' => [
                    'query_by' => 'title,abstract,body_text,authors,keywords,discipline',
                    'query_by_weights' => '5,4,2,3,3,2',
                ],
            ],

        ],

        'import_action' => env('TYPESENSE_IMPORT_ACTION', 'upsert'),
    ],

];
