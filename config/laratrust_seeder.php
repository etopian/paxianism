<?php

declare(strict_types=1);

return [

    /**
     * Control if the seeder should create a user per role while seeding the data.
     */
    'create_users' => false,

    /**
     * Control if all the laratrust tables should be truncated before running the seeder.
     *
     * The application's own seeder (`Database\Seeders\LaratrustSeeder`)
     * does NOT truncate: it is idempotent, so re-running it refreshes
     * the roles and permissions without throwing away the ones that
     * were handed out to the users. This flag is only read by the
     * generic seeder stub the package ships.
     */
    'truncate_tables' => false,

    /**
     * The roles the application knows about.
     *
     * NOTE: the application's seeder reads the `App\Enums\UserRole`
     * and `App\Enums\UserPermission` enums instead of this array --
     * the enums are the single source of truth. This block is kept
     * in sync for the benefit of the generic package seeder.
     */
    'roles_structure' => [
        'super_admin' => [
            'admin' => 'c,r,u,d',
        ],
        'admin' => [
            'users' => 'c,r,u,d',
            'content' => 'r,u,d',
        ],
        'artist' => [],
        'listener' => [],
    ],

    'permissions_map' => [
        'c' => 'create',
        'r' => 'read',
        'u' => 'update',
        'd' => 'delete',
    ],
];
